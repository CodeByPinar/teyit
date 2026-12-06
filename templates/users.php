<?php
use Teyit\Auth;
$src = ['local' => 'Yerel', 'ldap' => 'Dizin'];
$roleHint = [
    'admin'    => 'Her şey, kullanıcılar ve ayarlar dahil.',
    'editor'   => 'Kişi ve erişim listelerini yükler, kampanya açar ve kapatır.',
    'viewer'   => 'Her şeyi görür, değiştiremez. İç denetçi ya da dış denetçi için.',
    'reviewer' => 'Yalnızca kendisine atanan erişimleri görür ve karar verir. Kampanya açılırken yöneticilere kendiliğinden açılır.',
];
?>
<div class="page-head"><div><h1>Kullanıcılar</h1>
<p class="muted">Kimse kendi erişimini gözden geçiremez; bu kural veritabanında da denetlenir.</p></div></div>

<section class="card">
  <dl class="kv small"><?php foreach (ROLES as $k => $l): ?><dt><?= e($l) ?></dt><dd><?= e($roleHint[$k] ?? '') ?></dd><?php endforeach; ?></dl>
</section>

<section class="card">
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Kişi</th><th>Giriş</th><th>Rol</th><th>Durum</th><th>Son giriş</th><th>Parola</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($users as $u): $fid = 'u' . (int) $u['id']; $local = $u['auth_source'] === 'local'; ?>
      <tr>
        <td><?= e($u['name']) ?><div class="muted small"><?= e($u['email']) ?></div></td>
        <td class="small"><?= e($src[$u['auth_source']] ?? $u['auth_source']) ?><?= (int) $u['totp_enabled'] ? ' · <span class="badge t-ok">2FA</span>' : '' ?></td>
        <td><select name="role" form="<?= $fid ?>" aria-label="Rol"><?php foreach (ROLES as $k => $l): ?><option value="<?= $k ?>"<?= $u['role'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></td>
        <td><select name="is_active" form="<?= $fid ?>" aria-label="Durum"><option value="1"<?= (int) $u['is_active'] ? ' selected' : '' ?>>Etkin</option><option value="0"<?= (int) $u['is_active'] ? '' : ' selected' ?>>Pasif</option></select></td>
        <td class="nowrap small"><?= $u['last_login_at'] ? e(fmt_date($u['last_login_at'], true)) : '<span class="muted">hiç girmedi</span>' ?><?= (int) $u['open_invite'] ? '<div class="muted">bağlantı gönderildi</div>' : '' ?></td>
        <td><?php if ($local): ?><input type="password" name="password" form="<?= $fid ?>" placeholder="boş = değişmez" minlength="12" autocomplete="new-password" aria-label="Yeni parola"><?php else: ?><span class="muted small">dizinde</span><?php endif; ?></td>
        <td class="nowrap"><form id="<?= $fid ?>" method="post" action="/users/<?= (int) $u['id'] ?>"><?= csrf_field() ?><button class="btn btn-sm">Kaydet</button></form>
          <?php if ((int) $u['totp_enabled'] && (int) $u['id'] !== Auth::id()): ?><form method="post" action="/users/<?= (int) $u['id'] ?>/2fa-reset"><?= csrf_field() ?><button class="btn btn-sm btn-ghost" data-confirm="<?= e($u['name']) ?> için iki aşamalı doğrulama sıfırlansın mı? Telefonunu kaybeden kullanıcı için kullanın." title="Telefonunu kaybeden kullanıcı için">2FA sıfırla</button></form><?php endif; ?>
          <?php if ($local && (int) $u['is_active']): ?><form method="post" action="/users/<?= (int) $u['id'] ?>/invite"><?= csrf_field() ?><button class="btn btn-sm btn-ghost" title="Parola belirleme bağlantısı gönder">Bağlantı gönder</button></form><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>

<section class="card">
  <h2>Yeni kullanıcı</h2>
  <form method="post" action="/users" class="row">
    <?= csrf_field() ?>
    <label>Ad <input name="name" required maxlength="120"></label>
    <label>E-posta <input type="email" name="email" required></label>
    <label>Rol <select name="role"><?php foreach (ROLES as $k => $l): ?><option value="<?= $k ?>"<?= $k === 'editor' ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
    <label>Parola <input type="password" name="password" minlength="12" autocomplete="new-password" placeholder="boş: bağlantı gönderilir"></label>
    <div class="row-end"><button class="btn btn-primary">Ekle</button></div>
  </form>
  <p class="muted small">Parola boş bırakılırsa kişiye kendi parolasını belirleyeceği bir bağlantı e-postayla gider (e-posta kapalıysa bağlantı size gösterilir). Dizin (LDAP) açıksa kurum hesabıyla giren kişi ilk girişte kendiliğinden eklenir.</p>
</section>
