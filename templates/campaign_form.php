<?php
use Teyit\Teyit;
$v = $c ?? $defaults;
$selected = $c ? array_map('intval', array_column($c['apps'], 'id')) : array_map('intval', array_column(array_filter($apps, static fn ($a) => (int) $a['access_n'] > 0), 'id'));
$mode = $v['reviewer_mode'] ?? 'manager';
$scope = $v['scope'] ?? 'all';
$modeHint = [
    'manager' => 'Her kişinin erişimini kendi yöneticisi gözden geçirir. Yöneticiyi en iyi bilen odur. Yöneticisi olmayan ya da sahipsiz hesaplar sistem sahibine gider.',
    'owner'   => 'Her sistemin erişimlerini o sistemin sahibi gözden geçirir. Az sayıda kritik sistem için uygundur.',
];
$scopeHint = [
    'all'        => 'Seçilen sistemlerdeki tüm hesaplar ve yetkiler.',
    'privileged' => 'Yalnızca "ayrıcalıklı" işaretli yetkiler (yönetici, geniş yetki). Ara dönemde daha sık yapılan kısa kontrol için.',
];
?>
<p class="crumbs"><a href="/campaigns">Kampanyalar</a> / <?= $c ? e($c['code']) . ' / Düzenle' : 'Yeni' ?></p>
<div class="page-head"><div><h1><?= $c ? 'Kampanyayı düzenle' : 'Yeni kampanya' ?></h1>
  <p class="muted">Önce taslak olarak kaydedilir. Açmadan önce kimin neyi gözden geçireceğini görürsünüz.</p></div></div>

<?php if (!$apps): ?>
  <section class="card"><p>Önce en az bir sistem ekleyip erişim listesini yükleyin. <a href="/apps/new">Sistem ekle</a></p></section>
<?php else: ?>
<form method="post" action="<?= $c ? '/campaigns/' . e($c['code']) : '/campaigns' ?>" data-stepper data-extra-steps="Kontrol ve açılış" class="stepper-form">
  <?= csrf_field() ?>
  <fieldset class="step" data-title="Sistemler">
    <legend>1. Hangi sistemler gözden geçirilecek?</legend>
    <p class="step-help">Erişim listesi yüklenmiş sistemler seçili geldi.</p>
    <div class="checks">
      <?php foreach ($apps as $a): ?>
        <label class="check"><input type="checkbox" name="apps[]" value="<?= (int) $a['id'] ?>" data-group-label="Sistemler"<?= in_array((int) $a['id'], $selected, true) ? ' checked' : '' ?>>
          <span><b><?= e($a['name']) ?></b> <span class="muted small"><?= (int) $a['account_n'] ?> hesap, <?= (int) $a['access_n'] ?> erişim<?= $a['last_import_at'] ? ', liste ' . e(fmt_date($a['last_import_at'])) : ', <span class="warn-text">liste yüklenmedi</span>' ?></span></span></label>
      <?php endforeach; ?>
    </div>
    <div class="choice-cards" role="radiogroup" aria-label="Kapsam">
      <?php foreach (Teyit::SCOPES as $k => $l): ?>
        <label><input type="radio" name="scope" value="<?= $k ?>" data-group-label="Kapsam"<?= $scope === $k ? ' checked' : '' ?>><b><?= e($l) ?></b><small><?= e($scopeHint[$k]) ?></small></label>
      <?php endforeach; ?>
    </div>
  </fieldset>

  <fieldset class="step" data-title="Gözden geçiren">
    <legend>2. Kararı kim verecek?</legend>
    <div class="choice-cards" role="radiogroup" aria-label="Gözden geçiren">
      <?php foreach (Teyit::REVIEWER_MODES as $k => $l): ?>
        <label><input type="radio" name="reviewer_mode" value="<?= $k ?>" data-group-label="Gözden geçiren"<?= $mode === $k ? ' checked' : '' ?>><b><?= e($l) ?></b><small><?= e($modeHint[$k]) ?></small></label>
      <?php endforeach; ?>
    </div>
    <div class="help-box"><p>Kimse kendi erişimini gözden geçiremez. Sistem sahibinin kendi erişimi, sahibin yöneticisine gider.</p></div>
  </fieldset>

  <fieldset class="step" data-title="Ad ve süre">
    <legend>3. Ad ve son gün</legend>
    <label>Kampanya adı <input name="name" maxlength="160" required value="<?= e($v['name'] ?? '') ?>"></label>
    <label>Son gün <input type="date" name="due_on" required value="<?= e($v['due_on'] ?? '') ?>" min="<?= date('Y-m-d') ?>"></label>
    <p class="step-help">Gözden geçirenlere son günden <?= e(setting('reminder_days', '7,3,1')) ?> gün önce hatırlatma gider (e-posta açıksa).</p>
    <label>Not <textarea name="note" rows="2" maxlength="1000" placeholder="Ör. ISO 27001 A.5.18 yıllık erişim gözden geçirmesi"><?= e($v['note'] ?? '') ?></textarea></label>
  </fieldset>

  <div class="btn-row"><button class="btn btn-primary" data-step-submit>Taslağı kaydet →</button></div>
</form>
<?php endif; ?>
