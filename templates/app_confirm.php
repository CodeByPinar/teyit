<?php $id = (int) $a['id']; ?>
<p class="crumbs"><a href="/apps">Sistemler</a> / <a href="/apps/<?= $id ?>"><?= e($a['name']) ?></a> / Erişim listesi yükle</p>
<div class="page-head"><div><h1>Erişim listesi: <?= e($a['name']) ?></h1>
  <p class="muted">Dosya okundu ama henüz kaydedilmedi. Aşağıdaki özeti kontrol edip onaylayın.</p></div></div>

<section class="step">
  <h2>Kaydedilirse ne olacak?</h2>
  <p class="step-help"><b><?= e($p['name']) ?></b> · <?= (int) $r['rows'] ?> satır · <?= (int) $r['accounts'] ?> hesap</p>
  <div class="preview-stats">
    <div><b><?= (int) $r['added'] ?></b><span>yeni erişim</span></div>
    <div><b class="<?= $r['removed'] ? 'penalty' : '' ?>"><?= (int) $r['removed'] ?></b><span>erişim listede yok, kaldırıldı sayılacak</span></div>
    <div><b class="<?= $r['verified'] ? 'ok-text' : '' ?>"><?= (int) $r['verified'] ?></b><span>kaldırma kararı doğrulanacak</span></div>
    <div><b class="<?= $r['unmatched'] ? 'penalty' : '' ?>"><?= (int) $r['unmatched'] ?></b><span>hesap kimseyle eşleşmedi</span></div>
    <div><b><?= count($r['new_entitlements']) ?></b><span>yeni yetki adı</span></div>
  </div>

  <?php if ($r['pending_revocations'] - $r['verified'] > 0): ?>
    <p class="small muted">Kaldırılmasına karar verilmiş <?= $r['pending_revocations'] - $r['verified'] ?> erişim bu listede hâlâ görünüyor; doğrulanmadı.</p>
  <?php endif; ?>
  <?php if ($r['removed'] && $r['removed'] > max(10, $r['accounts'])): ?>
    <div class="help-box"><p><b>Dikkat: <?= (int) $r['removed'] ?> erişim kaldırıldı sayılacak.</b> Dosya sistemin tüm hesaplarını içermiyorsa vazgeçin.</p></div>
  <?php endif; ?>

  <?php if ($r['new_entitlements']): ?>
  <details open><summary>Yeni yetkiler (<?= count($r['new_entitlements']) ?>)</summary>
    <p class="small muted">Kaydettikten sonra sistem sayfasında yönetici yetkilerini "ayrıcalıklı" işaretleyin.</p>
    <ul class="plain small"><?php foreach ($r['new_entitlements'] as $n): ?><li><?= e($n) ?></li><?php endforeach; ?></ul></details>
  <?php endif; ?>
  <?php if ($r['added_list']): ?>
  <details><summary>Eklenecek erişimler (ilk <?= count($r['added_list']) ?>)</summary><ul class="plain small code"><?php foreach ($r['added_list'] as $n): ?><li><?= e($n) ?></li><?php endforeach; ?></ul></details>
  <?php endif; ?>
  <?php if ($r['removed_list']): ?>
  <details><summary>Kaldırılacak hesaplar (ilk <?= count($r['removed_list']) ?>)</summary><ul class="plain small code"><?php foreach (array_unique($r['removed_list']) as $n): ?><li><?= e($n) ?></li><?php endforeach; ?></ul></details>
  <?php endif; ?>
</section>

<div class="stepper-actions">
  <form method="post" action="/apps/<?= $id ?>/import/<?= e($token) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><button class="btn btn-ghost">Vazgeç</button></form>
  <span></span>
  <form method="post" action="/apps/<?= $id ?>/import/<?= e($token) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="import"><button class="btn btn-primary">Onayla ve kaydet</button></form>
</div>
