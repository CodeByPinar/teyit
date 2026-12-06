<?php
declare(strict_types=1);

use Teyit\Access;
use Teyit\Auth;
use Teyit\Csv;
use Teyit\Db;
use Teyit\HttpError;
use Teyit\People;
use Teyit\Teyit;
use Teyit\View;

$I = '(?<id>\d+)';
$T = '(?<token>[a-f0-9]{32})';

$app = static fn (string $id): array => Access::app((int) $id) ?? throw new HttpError(404, 'Sistem bulunamadı.');

return [
    ['GET', '/apps', static function () {
        Auth::require('view');
        return View::render('apps', ['title' => 'Sistemler', 'rows' => Access::apps()]);
    }],

    ['GET', '/apps/new', static function () {
        Auth::require('edit');
        return View::render('app_form', ['title' => 'Yeni sistem', 'a' => null]);
    }],

    ['POST', '/apps', static function () {
        Auth::require('edit');
        guard(static function () {
            $id = Access::saveApp(null, $_POST);
            flash('ok', 'Sistem eklendi. Şimdi erişim listesini yükleyin.');
            return "/apps/$id/import";
        }, '/apps/new');
    }],

    ['GET', "/apps/$I", static function (string $id) use ($app) {
        Auth::require('view');
        $a = $app($id);
        $f = ['app_id' => (int) $id, 'q' => query('q'), 'flag' => query('flag')];
        return View::render('app', [
            'title' => $a['name'], 'a' => $a, 'f' => $f,
            'ents' => Access::entitlements((int) $id),
            'access' => Access::current($f),
            'imports' => Access::imports((int) $id, 8),
            'people' => Db::all("SELECT id, name, username FROM people WHERE status = 'active' ORDER BY name"),
            'pending' => (int) Db::value("SELECT COUNT(*) FROM review_items WHERE app_id = ? AND remediation IN ('open','done_manual')", [(int) $id]),
        ]);
    }],

    ['GET', "/apps/$I/edit", static function (string $id) use ($app) {
        Auth::require('edit');
        return View::render('app_form', ['title' => 'Sistemi düzenle', 'a' => $app($id)]);
    }],

    ['POST', "/apps/$I", static function (string $id) use ($app) {
        Auth::require('edit');
        $app($id);
        guard(static function () use ($id) {
            Access::saveApp((int) $id, $_POST);
            flash('ok', 'Kaydedildi.');
            return "/apps/$id";
        }, "/apps/$id/edit");
    }],

    ['POST', "/apps/$I/entitlements/(?<eid>\\d+)", static function (string $id, string $eid) {
        Auth::require('edit');
        guard(static function () use ($id, $eid) {
            if ((int) Db::value('SELECT app_id FROM entitlements WHERE id = ?', [(int) $eid]) !== (int) $id) {
                throw new HttpError(404);
            }
            Access::setPrivileged((int) $eid, post('is_privileged') === '1', str_or_null(post('description'), 500));
            flash('ok', 'Yetki güncellendi.');
        }, "/apps/$id#yetkiler");
    }],

    ['POST', "/apps/$I/link", static function (string $id) {
        Auth::require('edit');
        guard(static function () use ($id) {
            $n = Access::linkAccount((int) $id, post('account'), id_or_null(post('person_id')));
            flash('ok', $n ? 'Hesap kişiye bağlandı.' : 'Hesap bulunamadı.');
        }, "/apps/$id?flag=orphan");
    }],

    ['GET', "/apps/$I/access.csv", static function (string $id) use ($app) {
        Auth::require('view');
        $a = $app($id);
        Csv::send(preg_replace('/[^A-Za-z0-9-]+/', '-', $a['name']) . '-erisimler-' . date('Ymd') . '.csv',
            ['Hesap', 'Yetki', 'Ayrıcalıklı', 'Kişi', 'Birim', 'Kişi durumu', 'Hesap durumu', 'Son giriş', 'İlk görülme'],
            array_map(static fn ($r) => [$r['account_name'], $r['entitlement'], $r['is_privileged'] ? 'evet' : '', $r['person_name'] ?? 'SAHİPSİZ', $r['department'],
                $r['person_status'] ? Teyit::PERSON_STATUSES[$r['person_status']] : '', $r['account_status'] === 'active' ? 'açık' : 'kapalı',
                $r['last_login_at'], $r['first_seen_at']], Access::current(['app_id' => (int) $id])));
    }],

    ['GET', "/apps/$I/import", static function (string $id) use ($app) {
        Auth::require('edit');
        return View::render('app_import', ['title' => 'Erişim listesi yükle', 'a' => $app($id), 'imports' => Access::imports((int) $id, 8)]);
    }],

    ['POST', "/apps/$I/import", static function (string $id) use ($app) {
        Auth::require('edit');
        $app($id);
        guard(static function () use ($id) {
            [$tmp, $name, $sha] = upload_csv('file');
            Access::sync((int) $id, Access::fromCsv(Csv::parse($tmp)), 'csv', $name, $sha, true);
            return "/apps/$id/import/" . stash_upload($tmp, ['kind' => 'access', 'app' => (int) $id, 'name' => $name, 'sha' => $sha]);
        }, "/apps/$id/import");
    }],

    ['GET', "/apps/$I/import/$T", static function (string $id, string $token) use ($app) {
        Auth::require('edit');
        $a = $app($id);
        $p = pending_upload($token);
        if ($p === null || $p['kind'] !== 'access' || $p['app'] !== (int) $id) {
            flash('error', 'Bu yükleme artık yok. Dosyayı yeniden seçin.');
            redirect("/apps/$id/import");
        }
        $r = Access::sync((int) $id, Access::fromCsv(Csv::parse($p['path'])), 'csv', $p['name'], $p['sha'], true);
        return View::render('app_confirm', ['title' => 'Erişim listesini kontrol et', 'a' => $a, 'r' => $r, 'p' => $p, 'token' => $token]);
    }],

    ['POST', "/apps/$I/import/$T", static function (string $id, string $token) use ($app) {
        Auth::require('edit');
        $app($id);
        $p = pending_upload($token);
        if (post('action') === 'cancel' || $p === null || $p['kind'] !== 'access' || $p['app'] !== (int) $id) {
            drop_upload($token);
            flash($p ? 'ok' : 'error', $p ? 'Yükleme iptal edildi; hiçbir şey kaydedilmedi.' : 'Bu yükleme artık yok.');
            redirect("/apps/$id/import");
        }
        guard(static function () use ($id, $p, $token) {
            $r = Access::sync((int) $id, Access::fromCsv(Csv::parse($p['path'])), 'csv', $p['name'], $p['sha']);
            keep_import_file($r['code'], $p['path']);
            drop_upload($token);
            flash('ok', "{$r['code']} kaydedildi: {$r['accounts']} hesap, {$r['added']} yeni erişim, {$r['removed']} kaldırılan."
                . ($r['verified'] ? " {$r['verified']} kaldırma kararı doğrulandı." : '') . ($r['unmatched'] ? " {$r['unmatched']} hesap kimseyle eşleşmedi." : ''));
            return "/apps/$id";
        }, "/apps/$id/import/$token");
    }],

    // Tüm sistemlerdeki güncel erişimler; panel kartları buraya süzgeçle bağlanır.
    ['GET', '/access', static function () {
        Auth::require('view');
        $f = ['q' => query('q'), 'flag' => query('flag')];
        if (id_or_null(query('app'))) {
            $f['app_id'] = (int) query('app');
        }
        return View::render('access', ['title' => 'Erişimler', 'rows' => Access::current($f), 'f' => $f, 'apps' => Access::apps(true)]);
    }],

    ['GET', '/access.csv', static function () {
        Auth::require('view');
        $f = ['q' => query('q'), 'flag' => query('flag')];
        Csv::send('erisimler-' . date('Ymd') . '.csv', ['Sistem', 'Hesap', 'Yetki', 'Ayrıcalıklı', 'Kişi', 'Birim', 'Kişi durumu', 'Hesap durumu', 'Son giriş'],
            array_map(static fn ($r) => [$r['app_name'], $r['account_name'], $r['entitlement'], $r['is_privileged'] ? 'evet' : '', $r['person_name'] ?? 'SAHİPSİZ',
                $r['department'], $r['person_status'] ? Teyit::PERSON_STATUSES[$r['person_status']] : '', $r['account_status'] === 'active' ? 'açık' : 'kapalı',
                $r['last_login_at']], Access::current($f)));
    }],
];
