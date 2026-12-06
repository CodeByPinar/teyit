<?php
use Teyit\Auth;
use Teyit\Teyit;
$canEdit = Auth::can('edit');
$id = (int) $a['id'];
$orphans = array_values(array_unique(array_column(array_filter($access, static fn ($r) => $r['person_id'] === null), 'account_name')));
$tabs = ['' => 'Tümü', 'orphan' => 'Sahipsiz', 'leaver' => 'Ayrılan kişi', 'privileged' => 'Ayrıcalıklı', 'dormant' => 'Kullanılmıyor'];
?>
<p class="crumbs"><a href="/apps">Sistemler</a> / <?= e($a['name']) ?></p>
<div class="page-head">
  <div>
    <h1><?= e($a['name']) ?><?= $a['is_active'] ? '' : ' <span class="badge t-muted">pasif</span>' ?></h1>
    <p class="muted">Sahibi: <?= $a['owner_name'] ? e($a['owner_name']) : '<span class="warn-text">yok</span>' ?> · önem <?= e(Teyit::CRITICALITY[$a['criticality']]) ?> · kaynak <?= e(Teyit::SOURCES[$a['source']]) ?>
      · son liste <?= $a['last_import_at'] ? e(fmt_date($a['last_import_at'], true)) : 'yüklenmedi' ?><?= $a['description'] ? '<br>' . e($a['description']) : '' ?></p>
  </div>
  <div class="actions">
    <a class="btn" href="/apps/<?= $id ?>/access.csv">CSV</a>
    <?php if ($canEdit): ?>
      <a class="btn" href="/apps/<?= $id ?>/edit">Düzenle</a>
      <?php if ($a['source'] === 'csv'): ?><a class="btn btn-primary" href="/apps/<?= $id ?>/import"><?= icon('upload') ?> Erişim listesi yükle</a><?php endif; ?>
    <?php endif; ?>
  </div>
</div>

<?php if ($pending): ?>
  <div class="flash flash-error" role="status"><?= icon('alert') ?><span>Bu sistemde kaldırılmasına karar verilmiş <?= $pending ?> erişim var. Kaldırdıktan sonra yeni erişim listesini yükleyin; listede görünmeyenler kendiliğinden doğrulanır. <a href="/remediation?app=<?= $id ?>">Listeyi gör</a></span></div>
<?php endif; ?>

<nav class="tabs">
  <?php foreach ($tabs as $k => $l): ?><a href="/apps/<?= $id ?><?= $k ? '?flag=' . $k : '' ?>"<?= $f['flag'] === $k ? ' class="on"' : '' ?>><?= e($l) ?></a><?php endforeach; ?>
  <a href="#yetkiler">Yetkiler (<?= count($ents) ?>)</a>
</nav>

<form class="filters" method="get" action="/apps/<?= $id ?>">
  <?php if ($f['flag'] !== ''): ?><input type="hidden" name="flag" value="<?= e($f['flag']) ?>"><?php endif; ?>
  <input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Hesap, kişi, yetki">
  <button class="btn">Süz</button>
</form>

<?php if ($f['flag'] === 'orphan' && $orphans && $canEdit): ?>
<form method="post" action="/apps/<?= $id ?>/link" class="bulk-bar">
  <?= csrf_field() ?>
  <span class="muted small">Sahipsiz bir hesabı kişiye bağla:</span>
  <select name="account" required><option value="">Hesap</option><?php foreach ($orphans as $o): ?><option value="<?= e($o) ?>"><?= e($o) ?></option><?php endforeach; ?></select>
  <select name="person_id" required><option value="">Kişi</option><?php foreach ($people as $p): ?><option value="<?= (int) $p['id'] ?>"><?= e($p['name']) ?><?= $p['username'] ? ' (' . e($p['username']) . ')' : '' ?></option><?php endforeach; ?></select>
  <button class="btn">Bağla</button>
  <span class="muted small">Ortak kullanılan ya da servis hesaplarını bağlamayın; kampanyada sistem sahibi gözden geçirir.</span>
</form>
<?php endif; ?>

<?php if (!$access): ?>
  <section class="card empty"><p class="muted"><?= $a['last_import_at'] ? 'Bu süzgeçle erişim yok.' : 'Erişim listesi henüz yüklenmedi.' ?></p></section>
<?php else: ?>
<p class="muted small list-summary"><?= count($access) ?> erişim · <?= count(array_unique(array_column($access, 'account_name'))) ?> hesap</p>
<div class="table-wrap"><table class="list">
  <thead><tr><th>Hesap</th><th>Kişi</th><th>Yetki</th><th>Son giriş</th><th>İlk görülme</th></tr></thead>
  <tbody>
  <?php foreach ($access as $r): $leaver = $r['person_status'] !== null && $r['person_status'] !== 'active' && $r['account_status'] === 'active'; ?>
    <tr class="<?= $leaver ? 'row-crit' : '' ?>">
      <td class="code"><?= e($r['account_name']) ?><?= $r['account_status'] !== 'active' ? ' <span class="muted small">(kapalı)</span>' : '' ?></td>
      <td><?php if ($r['person_id']): ?><a href="/people/<?= (int) $r['person_id'] ?>"><?= e($r['person_name']) ?></a> <?= $r['person_status'] !== 'active' ? status_badge('person', $r['person_status']) : '' ?><div class="muted small"><?= e($r['department'] ?? '') ?></div>
        <?php else: ?><span class="flag flag-orphan">Sahipsiz</span><?php endif; ?></td>
      <td><?= e($r['entitlement']) ?><?= $r['is_privileged'] ? ' <span class="flag flag-privileged">Ayrıcalıklı</span>' : '' ?></td>
      <td class="small nowrap"><?= last_login_cell($r['last_login_at'], $r['dormant_days'] === null ? null : (int) $r['dormant_days']) ?></td>
      <td class="small nowrap"><?= e(fmt_date($r['first_seen_at'])) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>

<section class="card" id="yetkiler">
  <h2>Yetkiler</h2>
  <p class="muted small">Yönetici ya da geniş yetkileri "ayrıcalıklı" işaretleyin. Bu yetkiler kampanyada ayrıca işaretlenir ve gerekçesiz korunamaz; "yalnızca ayrıcalıklı" kampanyalar bunları kapsar.</p>
  <?php if (!$ents): ?><p class="muted">Henüz yetki yok; erişim listesi yüklenince oluşur.</p><?php else: ?>
  <div class="table-wrap"><table class="list compact">
    <thead><tr><th>Yetki</th><th class="num">Kişi</th><th>Açıklama</th><th>Ayrıcalıklı</th></tr></thead>
    <tbody>
    <?php foreach ($ents as $en): ?>
      <tr>
        <td><?= e($en['name']) ?></td><td class="num"><?= (int) $en['holder_n'] ?></td>
        <?php if ($canEdit): ?>
          <td colspan="2"><form method="post" action="/apps/<?= $id ?>/entitlements/<?= (int) $en['id'] ?>" class="inline-form">
            <?= csrf_field() ?>
            <input name="description" maxlength="500" value="<?= e($en['description'] ?? '') ?>" placeholder="Ne işe yarar?" aria-label="Açıklama">
            <label class="check small"><input type="checkbox" name="is_privileged" value="1"<?= $en['is_privileged'] ? ' checked' : '' ?>> ayrıcalıklı</label>
            <button class="btn btn-sm">Kaydet</button>
          </form></td>
        <?php else: ?>
          <td class="small"><?= e($en['description'] ?? '') ?></td><td><?= $en['is_privileged'] ? '<span class="flag flag-privileged">Ayrıcalıklı</span>' : '' ?></td>
        <?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>

<?php if ($imports): ?>
<section class="card">
  <h2>Yüklemeler</h2>
  <table class="list compact">
    <thead><tr><th>Kod</th><th>Kaynak</th><th class="num">Satır</th><th class="num">Yeni</th><th class="num">Kaldırılan</th><th class="num">Doğrulanan kaldırma</th><th class="num">Sahipsiz</th><th>Kim, ne zaman</th></tr></thead>
    <tbody>
    <?php foreach ($imports as $i): ?>
      <tr><td class="code small"><?= e($i['code']) ?><div class="muted"><?= e($i['file_name'] ?? '') ?></div></td><td class="small"><?= e(Teyit::SOURCES[$i['source']]) ?></td>
        <td class="num"><?= (int) $i['row_count'] ?></td><td class="num"><?= (int) $i['added'] ?></td><td class="num"><?= (int) $i['removed'] ?></td>
        <td class="num <?= $i['verified'] ? 'ok-text' : '' ?>"><?= (int) $i['verified'] ?></td><td class="num"><?= (int) $i['unmatched'] ?></td>
        <td class="small"><?= e($i['user_name'] ?? 'otomatik') ?> · <?= e(fmt_date($i['created_at'], true)) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php endif; ?>
