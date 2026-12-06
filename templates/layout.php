<?php
use Teyit\Auth;
use Teyit\Db;
$me = Auth::user();
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
// Gruplu kenar çubuğu: [başlık => [href => [etiket, yetki, rozet-anahtarı, ikon]]]
$ownsApp = $me && !Auth::can('view') && Db::value('SELECT 1 FROM apps WHERE owner_user_id = ? LIMIT 1', [$me['id']]);
$groups = [
    'Genel' => [
        '/'        => ['Panel', 'view', null, 'home'],
        '/reviews' => ['Gözden geçirmelerim', 'review', 'mine', 'check'],
    ],
    'Gözden geçirme' => [
        '/campaigns'   => ['Kampanyalar', 'view', null, 'list'],
        '/remediation' => ['Kaldırılacaklar', $ownsApp ? 'review' : 'view', 'rem', 'userx'],
        '/sod'         => ['Görev ayrılığı', 'view', null, 'split'],
    ],
    'Veri' => [
        '/people'       => ['Kişiler', 'view', 'leavers', 'users'],
        '/apps'         => ['Sistemler', 'view', null, 'server'],
        '/access'       => ['Erişimler', 'view', null, 'key'],
        '/integrations' => ['Bağlantılar', 'edit', null, 'link'],
    ],
    'Yönetim' => [
        '/users'    => ['Kullanıcılar', 'admin', null, 'shield'],
        '/settings' => ['Ayarlar', 'admin', null, 'sliders'],
        '/audit'    => ['Denetim izi', 'admin', null, 'history'],
    ],
];
$badges = [];
if ($me) {
    // Kenar çubuğu sayaçları: tek sorgu.
    $b = Db::one(
        "SELECT (SELECT COUNT(*) FROM review_items i JOIN campaigns c ON c.id = i.campaign_id
                  WHERE i.reviewer_user_id = ? AND i.decision = 'pending' AND c.status = 'active') AS mine,
                (SELECT COUNT(*) FROM review_items WHERE remediation = 'open') AS rem,
                (SELECT COUNT(DISTINCT p.id) FROM people p JOIN accounts a ON a.person_id = p.id AND a.removed_at IS NULL AND a.account_status = 'active'
                  WHERE p.status <> 'active') AS leavers", [$me['id']]
    );
    $badges = array_map('intval', $b ?? []);
}
$inviteLinks = $_SESSION['invite_links'] ?? [];
unset($_SESSION['invite_links']);
// En uzun eşleşen bağlantı etkin sayılır.
$best = '';
foreach ($groups as $items) {
    foreach (array_keys($items) as $href) {
        $hit = $href === '/' ? $path === '/' : ($path === $href || str_starts_with($path, $href . '/') || str_starts_with($path, $href . '.'));
        if ($hit && strlen($href) > strlen($best)) {
            $best = $href;
        }
    }
}
?><!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light dark">
<title><?= e($title ?? 'Teyit') ?> · Teyit</title>
<script src="/static/theme.js"></script>
<link rel="stylesheet" href="/static/app.css">
<link rel="icon" href="/static/favicon.svg" type="image/svg+xml">
<script src="/static/app.js" defer></script>
</head>
<body>
<a class="skip" href="#icerik">İçeriğe geç</a>
<div class="shell<?= $me ? '' : ' no-side' ?>">
<?php if ($me): ?>
  <aside class="side" id="yan-menu">
    <a class="brand" href="/">
      <span class="brand-mark">T</span>
      <span class="brand-text"><b>Teyit</b><small><?= e(setting('org_name')) ?></small></span>
    </a>
    <nav class="side-nav" aria-label="Ana menü">
      <?php foreach ($groups as $g => $items):
        $visible = array_filter($items, static fn ($i) => Auth::can($i[1]));
        if (!$visible) continue; ?>
        <div class="side-group">
          <p class="side-title"><?= e($g) ?></p>
          <?php foreach ($visible as $href => [$label, $_, $badge, $ic]): $n = $badge ? ($badges[$badge] ?? 0) : 0; ?>
            <a href="<?= e($href) ?>"<?= $best === $href ? ' class="on" aria-current="page"' : '' ?>>
              <?= icon($ic) ?>
              <span class="lbl"><?= e($label) ?></span>
              <?php if ($n): ?><span class="side-badge<?= $badge === 'leavers' ? ' soft' : '' ?>"><?= $n ?></span><?php endif; ?>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
    </nav>
    <p class="side-foot">Erişim gözden geçirme · v<?= e(TEYIT_VERSION) ?></p>
  </aside>
  <button class="scrim" type="button" data-menu aria-label="Menüyü kapat" tabindex="-1"></button>
<?php endif; ?>
  <div class="main">
    <?php if ($me): ?>
    <header class="top">
      <button class="icon-btn menu-btn" type="button" data-menu aria-controls="yan-menu" aria-label="Menü"><?= icon('menu') ?></button>
      <?php if (Auth::can('view')): ?>
      <form class="top-search" method="get" action="/people" role="search">
        <?= icon('search') ?>
        <input type="search" name="q" placeholder="Kişi ara: ad, kullanıcı adı, e-posta, sicil…" aria-label="Kişi ara" value="<?= e($path === '/people' ? query('q') : '') ?>">
      </form>
      <?php else: ?><span class="top-search"></span><?php endif; ?>
      <div class="top-right">
        <button class="icon-btn theme-btn" type="button" data-theme-toggle aria-label="Açık / koyu tema" title="Açık / koyu tema"><?= icon('moon', 'only-light') ?><?= icon('sun', 'only-dark') ?></button>
        <a class="who" href="/me/security" title="Hesap ve güvenlik">
          <span class="avatar"><?= e(initials($me['name'])) ?></span>
          <span class="who-text"><b><?= e($me['name']) ?></b><small><?= e(ROLES[$me['role']]) ?><?= (int) ($me['totp_enabled'] ?? 0) ? ' · 2FA' : '' ?></small></span>
        </a>
        <form method="post" action="/logout"><?= csrf_field() ?><button class="icon-btn" aria-label="Çıkış" title="Çıkış"><?= icon('logout') ?></button></form>
      </div>
    </header>
    <?php endif; ?>
    <main class="wrap" id="icerik">
      <?php foreach (take_flashes() as $f): ?>
        <div class="flash flash-<?= e($f['type']) ?>" role="status"><?= icon($f['type'] === 'ok' ? 'check' : 'alert') ?><span><?= e($f['message']) ?></span></div>
      <?php endforeach; ?>
      <?php if ($inviteLinks): ?>
        <section class="card card-warn token-once">
          <h2>Parola belirleme bağlantıları</h2>
          <p class="small">E-posta gönderimi kapalı olduğu için yeni gözden geçirenlere bu bağlantıları kendiniz iletin. Her bağlantı 7 gün geçerli ve tek kullanımlık. <b>Bu liste bir daha gösterilmez.</b> Kaybolursa Kullanıcılar sayfasından yeni bağlantı üretebilirsiniz.</p>
          <table class="list compact"><tbody>
            <?php foreach ($inviteLinks as $l): ?><tr><td><?= e($l['name']) ?><div class="muted small"><?= e($l['email']) ?></div></td><td><code class="secret"><?= e($l['url']) ?></code></td></tr><?php endforeach; ?>
          </tbody></table>
        </section>
      <?php endif; ?>
      <?= $content ?>
    </main>
    <footer class="foot muted">Teyit <?= e(TEYIT_VERSION) ?> · erişim gözden geçirme · <?= e(setting('org_name')) ?></footer>
  </div>
</div>
</body>
</html>
