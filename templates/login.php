<div class="auth">
  <aside class="auth-hero">
    <div class="brand-line"><span class="brand-mark">T</span> Teyit</div>
    <div>
      <h2>Erişim gözden geçirme</h2>
      <p>Kimin hangi sisteme erişimi olduğunu düzenli olarak yöneticilerine sorar, kararları ve kaldırmaları kayıt altına alır.</p>
    </div>
    <ul class="auth-points">
      <li><?= icon('users') ?><span><b>Yönetici onayı</b>Her kişinin erişimini kendi yöneticisi görür: kalsın ya da kaldırılsın.</span></li>
      <li><?= icon('userx') ?><span><b>Ayrılanlar ve sahipsiz hesaplar</b>Ayrılan kişinin duran erişimi ve kimseyle eşleşmeyen hesaplar işaretlenir.</span></li>
      <li><?= icon('check') ?><span><b>Doğrulanmış kaldırma</b>Kaldırılan erişim, sistemin sonraki listesinde görünmezse doğrulanır. Denetçiye rapor hazır.</span></li>
    </ul>
    <p class="auth-foot"><?= e(setting('org_name')) ?> · Teyit <?= e(TEYIT_VERSION) ?></p>
  </aside>
  <div class="login-card">
    <div class="login-head">
      <div>
        <h1>Giriş yap</h1>
        <p class="muted"><?= $ldap ? 'Kurum (Windows) hesabınızla girin.' : 'Teyit hesabınızla devam edin.' ?></p>
      </div>
    </div>
    <form method="post" action="/login" class="stack">
      <?= csrf_field() ?>
      <label><?= $ldap ? 'Kullanıcı adı ya da e-posta' : 'E-posta' ?> <input <?= $ldap ? '' : 'type="email" ' ?>name="email" required autocomplete="username" autofocus placeholder="<?= $ldap ? 'ad.soyad' : 'ad.soyad@kurum.com.tr' ?>"></label>
      <label>Parola <input type="password" name="password" required autocomplete="current-password"></label>
      <button class="btn btn-primary">Giriş yap</button>
    </form>
  </div>
</div>
