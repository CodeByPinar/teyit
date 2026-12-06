<?php
use Teyit\Teyit;
?>
<p class="crumbs"><a href="/people">Kişiler</a> / Personel listesi yükle</p>
<div class="page-head"><div><h1>Personel listesi yükle</h1>
  <p class="muted">Dosya okundu ama henüz kaydedilmedi. Aşağıdaki özeti kontrol edip onaylayın.</p></div></div>

<?= stepper_nav(['Dosya', 'Kapsam', 'Kontrol ve onay'], 2) ?>

<section class="step">
  <h2>3. Kaydedilirse ne olacak?</h2>
  <p class="step-help"><b><?= e($p['name']) ?></b> · <?= (int) $r['rows'] ?> kişi · <?= $p['full'] ? 'tam liste: listede olmayanlar "ayrıldı" olacak' : 'yalnızca değişenler: listede olmayanlara dokunulmayacak' ?></p>
  <div class="preview-stats">
    <div><b><?= (int) $r['added'] ?></b><span>yeni kişi eklenecek</span></div>
    <div><b><?= (int) $r['changed'] ?></b><span>kişinin bilgisi güncellenecek</span></div>
    <div><b class="<?= $r['gone'] ? 'penalty' : '' ?>"><?= (int) $r['gone'] ?></b><span>kişi listede yok, "ayrıldı" olacak</span></div>
    <div><b class="<?= $r['leavers_with_access'] ? 'penalty' : '' ?>"><?= (int) $r['leavers_with_access'] ?></b><span>ayrılan kişinin erişimi duruyor</span></div>
    <div><b class="<?= $r['manager_missing'] ? 'penalty' : '' ?>"><?= (int) $r['manager_missing'] ?></b><span>yöneticisi bulunamayan kişi</span></div>
  </div>

  <?php if ($r['gone'] > 20 && $p['full']): ?>
    <div class="help-box"><p><b>Dikkat: <?= (int) $r['gone'] ?> kişi "ayrıldı" olacak.</b> Dosya tüm çalışanları içermiyorsa geri dönüp "yalnızca değişenler" seçin.</p></div>
  <?php endif; ?>
  <?php if ($r['manager_missing']): ?>
    <p class="small muted">Yönetici sütunundaki değer listede bir kişiyle eşleşmezse yönetici boş kalır. Bu kişilerin erişimleri kampanyada sistem sahibine gider.</p>
  <?php endif; ?>

  <?php if ($r['status_changes']): ?>
  <details open>
    <summary>Durumu değişecek kişiler (<?= count($r['status_changes']) ?>)</summary>
    <ul class="plain small">
      <?php foreach (array_slice($r['status_changes'], 0, 100) as $sc): ?><li><?= e($sc['name']) ?>: <?= e(Teyit::PERSON_STATUSES[$sc['from']] ?? $sc['from']) ?> → <b><?= e(Teyit::PERSON_STATUSES[$sc['to']] ?? $sc['to']) ?></b></li><?php endforeach; ?>
    </ul>
  </details>
  <?php endif; ?>

  <details>
    <summary>Dosyanın ilk satırları</summary>
    <table class="list compact">
      <thead><tr><th>Ad soyad</th><th>Kullanıcı adı</th><th>E-posta</th><th>Birim</th><th>Yönetici</th><th>Durum</th></tr></thead>
      <tbody>
      <?php foreach ($sample as $s): ?>
        <tr><td><?= e($s['name'] ?? '') ?></td><td class="code small"><?= e($s['username'] ?? '') ?></td><td class="small"><?= e($s['email'] ?? '') ?></td>
          <td class="small"><?= e($s['department'] ?? '') ?></td><td class="small"><?= e($s['manager'] ?? '') ?></td><td class="small"><?= e(Teyit::PERSON_STATUSES[Teyit::personStatus($s['status'] ?? '')]) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </details>
</section>

<div class="stepper-actions">
  <form method="post" action="/people/import/<?= e($token) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><button class="btn btn-ghost">Vazgeç</button></form>
  <span class="stepper-count muted small">3 / 3</span>
  <form method="post" action="/people/import/<?= e($token) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="import"><button class="btn btn-primary">Onayla ve kaydet</button></form>
</div>
