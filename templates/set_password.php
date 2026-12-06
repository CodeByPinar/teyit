<div class="login-card">
  <?php if (!$u): ?>
    <div class="login-head"><div><h1>Bağlantı geçersiz</h1></div></div>
    <p>Bu bağlantının süresi dolmuş ya da daha önce kullanılmış. Teyit yöneticinizden yeni bağlantı isteyin.</p>
    <p><a href="/login">Giriş sayfası</a></p>
  <?php else: ?>
    <div class="login-head"><div>
      <h1>Parolanızı belirleyin</h1>
      <p class="muted"><?= e($u['name']) ?> · <?= e($u['email']) ?></p>
    </div></div>
    <p class="small">Teyit, <?= e(setting('org_name')) ?> içinde sistem erişimlerinin gözden geçirildiği uygulamadır. Size atanan erişimlere "kalsın" ya da "kaldırılsın" demeniz isteniyor.</p>
    <form method="post" action="/set-password/<?= e($token) ?>" class="stack">
      <?= csrf_field() ?>
      <label>Yeni parola <input type="password" name="password" required minlength="12" autocomplete="new-password" autofocus></label>
      <label>Yeni parola (tekrar) <input type="password" name="confirm" required minlength="12" autocomplete="new-password"></label>
      <p class="step-help">En az 12 karakter. Bir cümle ya da birkaç kelime kullanabilirsiniz.</p>
      <button class="btn btn-primary">Parolayı kaydet</button>
    </form>
  <?php endif; ?>
</div>
