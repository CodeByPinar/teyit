<?php
use Teyit\Auth;
use Teyit\Teyit;
$stale = (int) setting('stale_import_days', '90');
?>
<div class="page-head">
  <div>
    <h1>Sistemler</h1>
    <p class="muted">Erişimleri gözden geçirilecek uygulamalar. Her sistemin bir sahibi olmalı: sahibi olmayan hesaplar ve kaldırma kararları ona gider.</p>
  </div>
  <?php if (Auth::can('edit')): ?><div class="actions"><a class="btn btn-primary" href="/apps/new">Sistem ekle</a></div><?php endif; ?>
</div>

<?php if (!$rows): ?>
  <section class="card empty"><p class="muted">Henüz sistem yok.<?= Auth::can('edit') ? ' <a href="/apps/new">İlk sistemi ekleyin</a>; ör. "Muhasebe (Logo)", "E-posta", "VPN".' : '' ?></p></section>
<?php else: ?>
<div class="table-wrap"><table class="list">
  <thead><tr><th>Sistem</th><th>Sahibi</th><th>Kaynak</th><th class="num">Hesap</th><th class="num">Sahipsiz</th><th class="num">Ayrıcalıklı</th><th>Son liste</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $a): $age = $a['last_import_at'] ? -(int) days_until($a['last_import_at']) : null; ?>
    <tr class="<?= $a['is_active'] ? '' : 'row-done' ?>">
      <td><a href="/apps/<?= (int) $a['id'] ?>"><?= e($a['name']) ?></a><?= $a['is_active'] ? '' : ' <span class="badge t-muted">pasif</span>' ?>
        <div class="muted small">önem: <?= e(Teyit::CRITICALITY[$a['criticality']]) ?><?= $a['description'] ? ' · ' . e(mb_strimwidth($a['description'], 0, 60, '…')) : '' ?></div></td>
      <td class="small"><?= $a['owner_name'] ? e($a['owner_name']) : '<span class="warn-text">sahibi yok</span>' ?></td>
      <td class="small"><?= e(Teyit::SOURCES[$a['source']]) ?></td>
      <td class="num"><?= (int) $a['account_n'] ?></td>
      <td class="num <?= $a['orphan_n'] ? 'warn-text' : '' ?>"><?= (int) $a['orphan_n'] ?></td>
      <td class="num"><?= (int) $a['priv_n'] ?></td>
      <td class="small nowrap <?= $age === null || $age > $stale ? 'warn-text' : '' ?>"><?= $a['last_import_at'] ? e(fmt_date($a['last_import_at'])) : 'yüklenmedi' ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>
