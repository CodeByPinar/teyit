<?php
declare(strict_types=1);

use Teyit\Access;
use Teyit\Auth;
use Teyit\Campaigns;
use Teyit\Db;
use Teyit\View;

return [
    // Gözden geçirenin kendi listesi (her rol görebilir; yalnızca kendisine atananlar).
    ['GET', '/reviews', static function () {
        $u = Auth::require('review');
        $show = query('show') === 'all' ? 'all' : 'pending';
        return View::render('reviews', [
            'title' => 'Gözden geçirmelerim', 'show' => $show,
            'groups' => Campaigns::myQueue((int) $u['id'], $show),
            'counts' => Db::one("SELECT COUNT(*) AS total, SUM(i.decision = 'pending') AS pending, MIN(c.due_on) AS due
                                   FROM review_items i JOIN campaigns c ON c.id = i.campaign_id
                                  WHERE i.reviewer_user_id = ? AND c.status = 'active'", [$u['id']]),
        ]);
    }],

    ['POST', '/reviews/decide', static function () {
        $u = Auth::require('review');
        $back = post('back') === 'all' ? '/reviews?show=all' : '/reviews';
        guard(static function () use ($u) {
            // Tek kalem düğmesi (decision_<id>) ya da toplu seçim (items[] + decision).
            $ids = id_list($_POST['items'] ?? []);
            $decision = post('decision');
            foreach ($_POST as $k => $v) {
                if (preg_match('/^one_(\d+)$/', (string) $k, $m) && is_string($v)) {
                    $ids = [(int) $m[1]];
                    $decision = $v;
                }
            }
            $comment = post('comment');
            foreach ($ids as $id) {
                if (count($ids) === 1 && post("comment_$id") !== '') {
                    $comment = post("comment_$id");
                }
            }
            $n = Campaigns::decide($ids, $decision, $comment, $u);
            flash('ok', $decision === 'pending' ? "$n kalemin kararı geri alındı." : "$n kalem: " . \Teyit\Teyit::DECISIONS[$decision] . '.');
        }, $back);
    }],

    // Kaldırılacak erişimler: erişim sorumlusu hepsini, sistem sahibi kendi sistemlerini görür.
    ['GET', '/remediation', static function () {
        $u = Auth::require('review');
        $all = Auth::can('view');
        $own = (int) Db::value('SELECT COUNT(*) FROM apps WHERE owner_user_id = ?', [$u['id']]);
        if (!$all && !$own) {
            throw new \Teyit\HttpError(403);
        }
        $f = ['app' => query('app'), 'state' => query('state')];
        return View::render('remediation', ['title' => 'Kaldırılacak erişimler', 'f' => $f,
            'rows' => Campaigns::remediation($f, $all ? null : (int) $u['id']), 'apps' => Access::apps(true), 'all' => $all]);
    }],

    ['POST', '/remediation/(?<id>\d+)', static function (string $id) {
        $u = Auth::require('review');
        guard(static function () use ($id, $u) {
            Campaigns::markRemoved((int) $id, post('note'), $u);
            flash('ok', 'Kaldırma bildirildi. Sistemin sonraki erişim listesi yüklenince doğrulanır.');
        }, '/remediation');
    }],
];
