<?php
use Teyit\Auth;
use Teyit\Teyit;
$isAdmin = Auth::can('admin');
$mailLabel = ['off' => 'kapalı', 'smtp' => 'SMTP', 'log' => 'yalnızca kayıt (deneme)'];
$runLabel = ['ldap' => 'Dizin', 'glpi' => 'GLPI'];
?>
<div class="page-head">
  <div>
    <h1>Bağlantılar</h1>
    <p class="muted">Kişi ve erişim listelerinin kendiliğinden gelmesi ve e-posta. Ayarlar sunucudaki <code>config.php</code> dosyasındadır; parola ve anahtarlar veritabanına yazılmaz. Açık olan eşitlemeler her sabah çalışır.</p>
  </div>
</div>

<div class="grid-2">
  <section class="card">
    <div class="section-head"><h2>Active Directory / LDAP</h2><?= $ldap['enabled'] ? '<span class="badge t-ok">açık</span>' : '<span class="badge t-muted">kapalı</span>' ?></div>
    <?php if (!$ldap['extension']): ?><p class="warn-text small">PHP ldap eklentisi kurulu değil (php8.3-ldap).</p><?php endif; ?>
    <dl class="kv small">
      <dt>Sunucu</dt><dd class="code"><?= e($ldap['uri'] ?: '—') ?></dd>
      <dt>Arama kökü</dt><dd class="code"><?= e($ldap['base_dn'] ?: '—') ?></dd>
      <dt>Giriş</dt><dd><?= $ldap['enabled'] ? 'Kurum parolasıyla giriş açık · ' . (int) $ldap['users'] . ' dizin kullanıcısı' : 'Kapalı' ?></dd>
      <dt>Eşitleme</dt><dd><?= $ldap['sync'] ? 'Kişiler ve gruplar her gün eşitlenir; gruplar "Active Directory" sistemi olarak gözden geçirilir.' : 'Kapalı' ?></dd>
      <?php if ($ldap['role_map']): ?><dt>Rol grupları</dt><dd><?php foreach ($ldap['role_map'] as $dn => $role): ?><div><b><?= e(ROLES[$role] ?? $role) ?></b>: <span class="code"><?= e($dn) ?></span></div><?php endforeach; ?></dd><?php endif; ?>
    </dl>
    <div class="btn-row">
      <?php if ($isAdmin && $ldap['enabled']): ?><form method="post" action="/integrations/ldap/test"><?= csrf_field() ?><button class="btn">Bağlantıyı dene</button></form><?php endif; ?>
      <?php if ($ldap['sync']): ?><form method="post" action="/integrations/ldap/sync"><?= csrf_field() ?><button class="btn btn-primary">Şimdi eşitle</button></form><?php endif; ?>
    </div>
  </section>

  <section class="card">
    <div class="section-head"><h2>GLPI</h2><?= $glpi ? '<span class="badge t-ok">açık</span>' : '<span class="badge t-muted">kapalı</span>' ?></div>
    <p class="small">GLPI'daki kullanıcılar ve profilleri (ör. "Super-Admin (Root entity)") "GLPI" sistemi olarak gözden geçirilir. REST API ile okunur; yalnızca okuma yapılır.</p>
    <?php if (!$glpi): ?>
      <p class="small muted">Açmak için GLPI'da <i>Kurulum → Genel → API</i> altında REST API'yi etkinleştirin, bir API istemcisi (uygulama belirteci) ekleyin, yalnızca okuma yetkili bir kullanıcının <i>kişisel API belirtecini</i> alın ve <code>config.php</code> içindeki <code>glpi</code> bölümüne yazın.</p>
    <?php else: ?>
      <div class="btn-row"><form method="post" action="/integrations/glpi/sync"><?= csrf_field() ?><button class="btn btn-primary">Şimdi eşitle</button></form></div>
    <?php endif; ?>
  </section>
</div>

<div class="grid-2">
  <section class="card">
    <div class="section-head"><h2>E-posta</h2><span class="badge <?= $mail === 'off' ? 't-muted' : 't-ok' ?>"><?= e($mailLabel[$mail] ?? $mail) ?></span></div>
    <p class="small">Kampanya açılışı, hatırlatmalar (son günden <?= e(setting('reminder_days', '7,3,1')) ?> gün önce), kaldırma bildirimleri ve yeni gözden geçirenlere parola belirleme bağlantısı. Parola hiçbir zaman e-postayla gönderilmez.</p>
    <?php if ($isAdmin && $mail !== 'off'): ?><form method="post" action="/integrations/mail/test"><?= csrf_field() ?><button class="btn">Kendime deneme e-postası gönder</button></form><?php endif; ?>
    <?php if ($mails): ?>
      <h3>Son e-postalar</h3>
      <table class="list compact"><tbody>
        <?php foreach ($mails as $m): ?><tr><td class="small"><?= e(fmt_date($m['created_at'], true)) ?></td><td class="small"><?= e($m['recipient']) ?><div class="muted"><?= e($m['subject']) ?></div></td>
          <td><span class="badge <?= $m['status'] === 'sent' ? 't-ok' : ($m['status'] === 'failed' ? 't-crit' : 't-muted') ?>"><?= e(['sent' => 'gitti', 'failed' => 'gitmedi', 'skipped' => 'atlandı'][$m['status']]) ?></span><?= $m['error'] ? '<div class="muted small">' . e($m['error']) . '</div>' : '' ?></td></tr><?php endforeach; ?>
      </tbody></table>
    <?php endif; ?>
  </section>

  <section class="card">
    <h2>Eşitleme geçmişi</h2>
    <?php if (!$runs): ?><p class="muted small">Henüz eşitleme yapılmadı.</p><?php else: ?>
    <table class="list compact"><tbody>
      <?php foreach ($runs as $r): ?><tr><td class="small nowrap"><?= e(fmt_date($r['created_at'], true)) ?><div class="muted"><?= e($r['user_name'] ?? 'zamanlanmış') ?></div></td>
        <td><span class="badge <?= $r['status'] === 'ok' ? 't-ok' : 't-crit' ?>"><?= e($runLabel[$r['source']] ?? $r['source']) ?></span></td><td class="small"><?= e($r['summary']) ?></td></tr><?php endforeach; ?>
    </tbody></table>
    <?php endif; ?>
  </section>
</div>
