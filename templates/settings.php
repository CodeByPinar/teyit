<div class="page-head"><div><h1>Ayarlar</h1>
  <p class="muted">Bağlantı ayarları (dizin, GLPI, e-posta) sunucudaki config.php dosyasındadır; bkz. <a href="/integrations">Bağlantılar</a>.</p></div></div>

<form method="post" action="/settings" class="stack">
  <?= csrf_field() ?>
  <section class="card stack">
    <h2>Kurum</h2>
    <label>Kurum adı <input name="org_name" value="<?= e(setting('org_name')) ?>" maxlength="200" required></label>
  </section>

  <section class="card stack">
    <h2>Kurallar</h2>
    <div class="row">
      <?php foreach ($fields as $k => [$label, $min, $max]): ?>
        <label><?= e($label) ?> <input type="number" name="<?= e($k) ?>" min="<?= $min ?>" max="<?= $max ?>" value="<?= e(setting($k)) ?>" required></label>
      <?php endforeach; ?>
    </div>
    <p class="muted small">Kullanılmıyor: son girişi bu süreden eski hesaplar işaretlenir (sistem bazında değiştirilebilir). Erişim listesi eski: bu süreden uzun güncellenmeyen sistemler panelde uyarı verir.</p>
    <label>Hatırlatma günleri <input name="reminder_days" value="<?= e(setting('reminder_days', '7,3,1')) ?>" maxlength="40" pattern="[0-9, ]*"></label>
    <p class="muted small">Son günden kaç gün önce hatırlatma e-postası gitsin? Virgülle ayırın (ör. 7,3,1). Son gün de hatırlatılır; süre geçince her üç günde bir yeniden gider. Boş bırakılırsa yalnızca son gün hatırlatılır.</p>
  </section>

  <section class="card stack">
    <h2>Güvenlik</h2>
    <label class="check"><input type="checkbox" name="require_2fa" value="1"<?= setting('require_2fa', '0') === '1' ? ' checked' : '' ?>>
      Yönetici ve erişim sorumluları için iki aşamalı doğrulama zorunlu</label>
    <p class="muted small">Gözden geçirenler ve denetçiler için isteğe bağlıdır. Dizin (LDAP) ile girenlerde de geçerlidir.</p>
  </section>

  <div><button class="btn btn-primary">Kaydet</button></div>
</form>
