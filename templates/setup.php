<?php
$cur = setting('org_name');
$mailLabel = ['off' => 'kapalı', 'smtp' => 'SMTP ile açık', 'log' => 'yalnızca kayıt (deneme)'];
?>
<div class="page-head"><div><h1>Hoş geldiniz</h1>
  <p class="muted">Teyit'i kurumunuza göre ayarlamak için dört kısa adım. Hepsi sonradan Ayarlar sayfasından değiştirilebilir.</p></div></div>

<form method="post" action="/setup" data-stepper data-extra-steps="Personel listesi">
  <?= csrf_field() ?>
  <fieldset class="step" data-title="Kurum">
    <legend>1. Kurumunuzun adı</legend>
    <label>Kurum adı <input name="org_name" value="<?= e($cur === 'Kurum adı' ? '' : $cur) ?>" maxlength="200" required placeholder="Ör. Örnek Belediyesi"></label>
    <p class="step-help">Raporların başında, e-postalarda ve giriş ekranında görünür.</p>
  </fieldset>

  <fieldset class="step" data-title="Kampanya">
    <legend>2. Gözden geçirme ne kadar sürsün?</legend>
    <?php [$label, $min, $max] = $fields['campaign_days']; ?>
    <label><?= e($label) ?> <input type="number" name="campaign_days" min="<?= $min ?>" max="<?= $max ?>" value="<?= e(setting('campaign_days', '14')) ?>" required data-label="Kampanya süresi"></label>
    <label>Hatırlatma günleri <input name="reminder_days" value="<?= e(setting('reminder_days', '7,3,1')) ?>" maxlength="40" data-label="Hatırlatma günleri"></label>
    <p class="step-help">Son günden kaç gün önce gözden geçirenlere hatırlatma gitsin (virgülle). E-posta şu an <?= e($mailLabel[$mail] ?? $mail) ?>.</p>
    <div class="help-box"><p>ISO 27001 (A.5.18) ve KVKK teknik tedbirleri erişim yetkilerinin düzenli gözden geçirilmesini ister. Yaygın uygulama: kritik sistemlerde üç ayda bir, diğerlerinde yılda bir.</p></div>
  </fieldset>

  <fieldset class="step" data-title="Eşikler">
    <legend>3. Ne zaman uyarılsın?</legend>
    <?php foreach (['dormant_days' => 'Kullanılmama eşiği', 'stale_import_days' => 'Liste eskime eşiği'] as $k => $short): [$label, $min, $max] = $fields[$k]; ?>
      <label><?= e($label) ?> <input type="number" name="<?= $k ?>" min="<?= $min ?>" max="<?= $max ?>" value="<?= e(setting($k)) ?>" required data-label="<?= e($short) ?>"></label>
    <?php endforeach; ?>
    <p class="step-help">Son girişi <?= (int) setting('dormant_days', '90') ?> günden eski hesaplar "kullanılmıyor" diye işaretlenir. Erişim listesi bu süreden uzun güncellenmeyen sistemler panelde uyarı verir.</p>
  </fieldset>

  <fieldset class="step" data-title="Güvenlik">
    <legend>4. Giriş güvenliği</legend>
    <label class="check"><input type="checkbox" name="require_2fa" value="1" data-label="İki aşamalı doğrulama" data-on="Zorunlu" data-off="İsteğe bağlı"<?= setting('require_2fa') === '1' ? ' checked' : '' ?>>
      Yönetici ve erişim sorumluları telefon uygulamasıyla ikinci bir kod girsin (önerilir)</label>
    <p class="step-help">Dizin (LDAP) ile giriş: <?= $ldap['enabled'] ? 'açık' : 'kapalı' ?>. GLPI bağlantısı: <?= $glpi ? 'açık' : 'kapalı' ?>. Bunlar sunucudaki config.php dosyasından açılır.</p>
  </fieldset>

  <fieldset class="step step-review" data-title="Özet">
    <legend>Kontrol edin</legend>
    <dl data-review></dl>
    <p class="step-help">Kaydettikten sonra <?= $ldap['sync'] ? 'dizin eşitlemesi sayfasına' : 'personel listesi yükleme sayfasına' ?> geçersiniz.</p>
  </fieldset>

  <div class="btn-row"><button class="btn btn-primary" data-step-submit>Kaydet ve devam et</button></div>
</form>
