<?php
$tabs = ['' => 'Tümü', 'leaver' => 'Ayrılan kişi', 'orphan' => 'Sahipsiz', 'privileged' => 'Ayrıcalıklı', 'dormant' => 'Kullanılmıyor'];
$qs = static function (array $over) use ($f): string {
    $q = ['q' => $f['q'], 'flag' => $f['flag'], 'app' => $f['app_id'] ?? ''];
    $q = array_filter(array_merge($q, $over), static fn ($v) => $v !== '' && $v !== null);
    return $q ? '?' . http_build_query($q) : '';
};
?>
<div class="page-head">
  <div>
    <h1>Erişimler</h1>
    <p class="muted">Tüm sistemlerde şu an duran erişimler, son yüklenen listelere göre.</p>
  </div>
  <div class="actions"><a class="btn" href="/access.csv<?= e($qs([])) ?>">CSV</a></div>
</div>

<nav class="tabs">
  <?php foreach ($tabs as $k => $l): ?><a href="/access<?= e($qs(['flag' => $k])) ?>"<?= $f['flag'] === $k ? ' class="on"' : '' ?>><?= e($l) ?></a><?php endforeach; ?>
</nav>

<form class="filters" method="get" action="/access">
  <?php if ($f['flag'] !== ''): ?><input type="hidden" name="flag" value="<?= e($f['flag']) ?>"><?php endif; ?>
  <input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Hesap, kişi, yetki">
  <select name="app"><?= options(array_column($apps, 'name', 'id'), isset($f['app_id']) ? (string) $f['app_id'] : '', 'Tüm sistemler') ?></select>
  <button class="btn">Süz</button>
  <?php if ($qs([]) !== ''): ?><a class="btn btn-ghost" href="/access">Temizle</a><?php endif; ?>
</form>

<?php if (!$rows): ?>
  <section class="card empty"><p class="muted">Bu süzgeçle erişim yok.</p></section>
<?php else: ?>
<p class="muted small list-summary"><?= count($rows) ?> erişim<?= count($rows) >= 5000 ? ' (ilk 5000)' : '' ?></p>
<div class="table-wrap"><table class="list">
  <thead><tr><th>Sistem</th><th>Hesap</th><th>Kişi</th><th>Yetki</th><th>Son giriş</th></tr></thead>
  <tbody>
  <?php foreach (array_slice($rows, 0, 1000) as $r): $leaver = $r['person_status'] !== null && $r['person_status'] !== 'active' && $r['account_status'] === 'active'; ?>
    <tr class="<?= $leaver ? 'row-crit' : '' ?>">
      <td><a href="/apps/<?= (int) $r['app_id'] ?>"><?= e($r['app_name']) ?></a></td>
      <td class="code small"><?= e($r['account_name']) ?><?= $r['account_status'] !== 'active' ? ' <span class="muted">(kapalı)</span>' : '' ?></td>
      <td><?php if ($r['person_id']): ?><a href="/people/<?= (int) $r['person_id'] ?>"><?= e($r['person_name']) ?></a> <?= $r['person_status'] !== 'active' ? status_badge('person', $r['person_status']) : '' ?><div class="muted small"><?= e($r['department'] ?? '') ?></div><?php else: ?><span class="flag flag-orphan">Sahipsiz</span><?php endif; ?></td>
      <td><?= e($r['entitlement']) ?><?= $r['is_privileged'] ? ' <span class="flag flag-privileged">Ayrıcalıklı</span>' : '' ?></td>
      <td class="small nowrap"><?= last_login_cell($r['last_login_at'], $r['dormant_days'] === null ? null : (int) $r['dormant_days']) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php if (count($rows) > 1000): ?><p class="muted small">İlk 1000 erişim gösteriliyor. Tamamı için CSV alın.</p><?php endif; ?>
<?php endif; ?>
