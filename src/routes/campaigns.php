<?php
declare(strict_types=1);

use Teyit\Access;
use Teyit\Auth;
use Teyit\Campaigns;
use Teyit\Csv;
use Teyit\Db;
use Teyit\HttpError;
use Teyit\Notify;
use Teyit\Teyit;
use Teyit\View;

$C = '(?<code>KMP-\d{4}-\d{4})';
$camp = static fn (string $code): array => Campaigns::byCode($code) ?? throw new HttpError(404, 'Kampanya bulunamadı.');

return [
    ['GET', '/campaigns', static function () {
        Auth::require('view');
        return View::render('campaigns', ['title' => 'Kampanyalar', 'rows' => Campaigns::list()]);
    }],

    ['GET', '/campaigns/new', static function () {
        Auth::require('edit');
        $q = (int) ceil((int) date('n') / 3);
        return View::render('campaign_form', ['title' => 'Yeni kampanya', 'c' => null, 'apps' => Access::apps(true),
            'defaults' => ['name' => date('Y') . " $q. çeyrek erişim gözden geçirmesi", 'due_on' => date('Y-m-d', strtotime('+' . (int) setting('campaign_days', '14') . ' days'))]]);
    }],

    ['POST', '/campaigns', static function () {
        Auth::require('edit');
        guard(static function () {
            $id = Campaigns::save(null, $_POST, id_list($_POST['apps'] ?? []));
            flash('ok', 'Taslak kaydedildi. Açmadan önce kimin neyi gözden geçireceğini kontrol edin.');
            return '/campaigns/' . Campaigns::get($id)['code'];
        }, '/campaigns/new');
    }],

    ['GET', "/campaigns/$C", static function (string $code) use ($camp) {
        Auth::require('view');
        $c = $camp($code);
        if ($c['status'] === 'draft') {
            return View::render('campaign_draft', ['title' => $c['name'], 'c' => $c, 'plan' => Campaigns::plan((int) $c['id']),
                'mail' => \Teyit\Mailer::transport() !== 'off']);
        }
        $f = ['reviewer' => query('reviewer'), 'decision' => query('decision'), 'flag' => query('flag'), 'app' => query('app'), 'q' => query('q'), 'remediation' => query('remediation')];
        return View::render('campaign', [
            'title' => $c['name'], 'c' => $c, 'f' => $f,
            's' => Campaigns::stats((int) $c['id']),
            'reviewers' => Campaigns::byReviewer((int) $c['id']),
            'items' => Campaigns::items((int) $c['id'], $f),
            'mails' => Db::all('SELECT kind, status, COUNT(*) AS n, MAX(created_at) AS last FROM mail_log WHERE campaign_id = ? GROUP BY kind, status', [$c['id']]),
        ]);
    }],

    ['GET', "/campaigns/$C/edit", static function (string $code) use ($camp) {
        Auth::require('edit');
        $c = $camp($code);
        if ($c['status'] !== 'draft') {
            flash('error', 'Yalnızca taslak kampanya düzenlenebilir.');
            redirect("/campaigns/$code");
        }
        return View::render('campaign_form', ['title' => 'Kampanyayı düzenle', 'c' => $c, 'apps' => Access::apps(true), 'defaults' => []]);
    }],

    ['POST', "/campaigns/$C", static function (string $code) use ($camp) {
        Auth::require('edit');
        $c = $camp($code);
        guard(static function () use ($c) {
            Campaigns::save((int) $c['id'], $_POST, id_list($_POST['apps'] ?? []));
            flash('ok', 'Taslak güncellendi.');
            return "/campaigns/{$c['code']}";
        }, "/campaigns/$code/edit");
    }],

    ['POST', "/campaigns/$C/delete", static function (string $code) use ($camp) {
        Auth::require('edit');
        $c = $camp($code);
        guard(static function () use ($c) {
            Campaigns::deleteDraft((int) $c['id']);
            flash('ok', 'Taslak silindi.');
            return '/campaigns';
        }, "/campaigns/$code");
    }],

    ['POST', "/campaigns/$C/open", static function (string $code) use ($camp) {
        Auth::require('edit');
        $c = $camp($code);
        guard(static function () use ($c) {
            $r = Campaigns::open((int) $c['id'], post('create_accounts') === '1');
            $m = Notify::campaignOpened((int) $c['id'], $r['created']);
            $msg = "Kampanya açıldı: {$r['items']} erişim gözden geçirilecek.";
            if ($r['created']) {
                $msg .= ' ' . count($r['created']) . ' yöneticiye gözden geçiren hesabı açıldı.';
            }
            $msg .= $m['sent'] ? " {$m['sent']} kişiye e-posta gitti." : ' E-posta gönderimi kapalı; gözden geçirenlere kendiniz haber verin.';
            if ($m['failed']) {
                $msg .= " {$m['failed']} e-posta gönderilemedi (Bağlantılar sayfasından ayarı kontrol edin).";
            }
            if ($r['unassigned']) {
                $msg .= " {$r['unassigned']} kalemin gözden geçireni yok; aşağıdan atayın.";
            }
            flash('ok', $msg);
            // E-posta yoksa yeni hesapların bağlantıları bir kez gösterilir.
            if (!$m['sent'] && $r['created']) {
                $_SESSION['invite_links'] = array_values(array_filter(array_map(static fn ($u) => $u['invite'] ? ['name' => $u['name'], 'email' => $u['email'],
                    'url' => Notify::url('/set-password/' . $u['invite'])] : null, $r['created'])));
            }
            return "/campaigns/{$c['code']}";
        }, "/campaigns/$code");
    }],

    ['POST', "/campaigns/$C/close", static function (string $code) use ($camp) {
        Auth::require('edit');
        $c = $camp($code);
        guard(static function () use ($c) {
            $s = Campaigns::close((int) $c['id']);
            $m = Notify::removals((int) $c['id']);
            flash('ok', "Kampanya kapandı. {$s['revoke_n']} erişim için kaldırma kararı var" . ($m['sent'] ? ", sistem sahiplerine {$m['sent']} e-posta gitti" : '') . '.'
                . ($s['pending'] ? " {$s['pending']} kaleme karar verilmedi; raporda ayrıca listelenir." : ''));
            return "/campaigns/{$c['code']}";
        }, "/campaigns/$code");
    }],

    ['POST', "/campaigns/$C/extend", static function (string $code) use ($camp) {
        Auth::require('edit');
        $c = $camp($code);
        guard(static function () use ($c) {
            Campaigns::extend((int) $c['id'], post('due_on'));
            flash('ok', 'Son gün uzatıldı.');
        }, "/campaigns/$code");
    }],

    ['POST', "/campaigns/$C/remind", static function (string $code) use ($camp) {
        Auth::require('edit');
        $c = $camp($code);
        guard(static function () use ($c) {
            if ($c['status'] !== 'active') {
                throw new \DomainException('Kampanya açık değil.');
            }
            $m = Notify::campaignOpened((int) $c['id']);
            flash('ok', $m['sent'] ? "Bekleyen kalemi olan {$m['sent']} kişiye hatırlatma gitti." : 'E-posta gönderimi kapalı ya da başarısız; hiçbir ileti gitmedi.');
        }, "/campaigns/$code");
    }],

    ['POST', "/campaigns/$C/reassign", static function (string $code) use ($camp) {
        Auth::require('edit');
        $c = $camp($code);
        guard(static function () use ($c) {
            $ids = id_list($_POST['items'] ?? []);
            $uid = id_or_null(post('user_id')) ?? throw new \DomainException('Gözden geçireni seçin.');
            if ($ids !== [] && (int) Db::value('SELECT COUNT(*) FROM review_items WHERE campaign_id = ? AND id IN (' . implode(',', $ids) . ')', [$c['id']]) !== count($ids)) {
                throw new HttpError(404);
            }
            $n = Campaigns::reassign($ids, $uid);
            flash('ok', "$n kalem yeniden atandı.");
        }, '/campaigns/' . $code . '?' . http_build_query(array_filter(['reviewer' => post('back_reviewer')])));
    }],

    ['GET', "/campaigns/$C/report", static function (string $code) use ($camp) {
        Auth::require('view');
        $c = $camp($code);
        return View::render('campaign_report', [
            'title' => $c['code'] . ' raporu', 'c' => $c, 'back' => '/campaigns/' . $c['code'],
            's' => Campaigns::stats((int) $c['id']),
            'reviewers' => Campaigns::byReviewer((int) $c['id']),
            'revoked' => Campaigns::items((int) $c['id'], ['decision' => 'revoke']),
            'risky_kept' => array_values(array_filter(Campaigns::items((int) $c['id'], ['decision' => 'keep', 'flag' => 'risky']))),
            'pending' => Campaigns::items((int) $c['id'], ['decision' => 'pending']),
            'by_app' => Db::all("SELECT app_name, COUNT(*) AS n, SUM(decision = 'keep') AS keep_n, SUM(decision = 'revoke') AS revoke_n,
                                        SUM(decision = 'pending') AS pending_n, SUM(remediation = 'verified') AS verified_n
                                   FROM review_items WHERE campaign_id = ? GROUP BY app_name ORDER BY app_name", [$c['id']]),
        ], 'layout_print');
    }],

    ['GET', "/campaigns/$C/items.csv", static function (string $code) use ($camp) {
        Auth::require('view');
        $c = $camp($code);
        \Teyit\Audit::log('campaign.export', 'campaign', $c['code']);
        Csv::send($c['code'] . '-kalemler.csv',
            ['Sistem', 'Hesap', 'Yetki', 'Kişi', 'E-posta', 'Birim', 'Kişi durumu', 'Son giriş', 'İşaretler', 'Gözden geçiren', 'Karar', 'Gerekçe', 'Karar veren', 'Karar zamanı', 'Kaldırma', 'Kaldırma notu'],
            array_map(static fn ($r) => [$r['app_name'], $r['account_name'], $r['entitlement_name'], $r['person_name'] ?? 'SAHİPSİZ', $r['person_email'], $r['department'],
                $r['person_status'] ? Teyit::PERSON_STATUSES[$r['person_status']] : '', $r['last_login_at'],
                implode(', ', array_map(static fn ($f) => Teyit::FLAGS[$f][0], set_list($r['flags']))) . ($r['flag_note'] ? ' (' . $r['flag_note'] . ')' : ''),
                $r['reviewer_name'], Teyit::DECISIONS[$r['decision']], $r['comment'], $r['decided_by_name'], $r['decided_at'],
                Teyit::REMEDIATION[$r['remediation']], $r['remediation_note']], Campaigns::items((int) $c['id'])));
    }],
];
