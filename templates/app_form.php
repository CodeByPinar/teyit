<?php
use Teyit\Teyit;
$v = $a ?? ['name' => '', 'description' => '', 'owner_user_id' => null, 'criticality' => 'medium', 'source' => 'csv', 'dormant_days' => null, 'is_active' => 1];
?>
<p class="crumbs"><a href="/apps">Sistemler</a> / <?= $a ? '<a href="/apps/' . (int) $a['id'] . '">' . e($a['name']) . '</a> / Düzenle' : 'Yeni' ?></p>
<div class="page-head"><div><h1><?= $a ? 'Sistemi düzenle' : 'Sistem ekle' ?></h1></div></div>

<form method="post" action="<?= $a ? '/apps/' . (int) $a['id'] : '/apps' ?>" class="card stack">
  <?= csrf_field() ?>
  <label>Sistemin adı <input name="name" maxlength="120" required value="<?= e($v['name']) ?>" placeholder="Ör. Muhasebe (Logo Tiger)"></label>
  <label>Açıklama <input name="description" maxlength="500" value="<?= e($v['description'] ?? '') ?>" placeholder="Ne için kullanılıyor, kimler kullanıyor"></label>
  <div class="row">
    <label>Sistem sahibi <select name="owner_user_id"><?= user_options($v['owner_user_id'] === null ? null : (int) $v['owner_user_id'], true, 'Seçin') ?></select></label>
    <label>İş için önemi <select name="criticality"><?= options(Teyit::CRITICALITY, $v['criticality']) ?></select></label>
  </div>
  <p class="step-help">Sahip, erişimleri kaldıracak ya da kaldırtacak kişidir. Yöneticisi bilinmeyen kişilerin ve sahipsiz hesapların erişimini de o gözden geçirir. Listede yoksa önce <a href="/users">kullanıcı olarak ekleyin</a>.</p>
  <div class="row">
    <label>Erişim listesi nereden gelecek? <select name="source"><?= options(Teyit::SOURCES, $v['source']) ?></select></label>
    <label>Kullanılmıyor sayılma süresi (gün) <input type="number" name="dormant_days" min="7" max="730" value="<?= e((string) ($v['dormant_days'] ?? '')) ?>" placeholder="Boş: genel ayar (<?= (int) setting('dormant_days', '90') ?>)"></label>
  </div>
  <?php if ($a): ?>
    <label class="check"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1"<?= $v['is_active'] ? ' checked' : '' ?>> Etkin (pasif sistemler yeni kampanyalarda seçilemez)</label>
  <?php endif; ?>
  <div class="btn-row"><button class="btn btn-primary"><?= $a ? 'Kaydet' : 'Ekle ve erişim listesini yükle →' ?></button><a class="btn btn-ghost" href="<?= $a ? '/apps/' . (int) $a['id'] : '/apps' ?>">Vazgeç</a></div>
</form>
