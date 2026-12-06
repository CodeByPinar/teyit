<?php
use Teyit\Auth;
use Teyit\Teyit;
$qs = static function (array $over) use ($f): string {
    $q = array_filter(array_merge($f, $over), static fn ($v) => $v !== '' && $v !== null);
    return $q ? '?' . http_build_query($q) : '';
};
?>
<div class="page-head">
  <div>
    <h1>Kişiler</h1>
    <p class="muted">Personel listesi: kim çalışıyor, kim ayrıldı, yöneticisi kim. Sistemlerdeki hesaplar bu listeyle eşleştirilir; ayrılan kişinin erişimi ve kimseyle eşleşmeyen hesaplar buradan anlaşılır.<?= $last ? ' Son yükleme ' . e(fmt_date($last['created_at'])) . ' (' . e($last['code']) . ').' : '' ?></p>
  </div>
  <div class="actions">
    <a class="btn" href="/people.csv">CSV</a>
    <?php if (Auth::can('edit')): ?><a class="btn btn-primary" href="/people/import"><?= icon('upload') ?> Personel listesi yükle</a><?php endif; ?>
  </div>
</div>

<nav class="tabs">
  <a href="/people"<?= $f['flag'] === '' && $f['status'] === '' ? ' class="on"' : '' ?>>Tümü</a>
  <a href="/people?flag=leaver_access"<?= $f['flag'] === 'leaver_access' ? ' class="on"' : '' ?>>Ayrılmış, erişimi duran</a>
  <a href="/people?flag=no_manager"<?= $f['flag'] === 'no_manager' ? ' class="on"' : '' ?>>Yöneticisi tanımsız</a>
</nav>

<form class="filters" method="get" action="/people">
  <?php if ($f['flag'] !== ''): ?><input type="hidden" name="flag" value="<?= e($f['flag']) ?>"><?php endif; ?>
  <input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Ad, kullanıcı adı, e-posta, sicil">
  <select name="status"><?= options(Teyit::PERSON_STATUSES, $f['status'], 'Tüm durumlar') ?></select>
  <select name="department"><?= options(array_combine($departments, $departments) ?: [], $f['department'], 'Tüm birimler') ?></select>
  <button class="btn">Süz</button>
  <?php if ($qs([]) !== ''): ?><a class="btn btn-ghost" href="/people">Temizle</a><?php endif; ?>
</form>

<?php if (!$rows): ?>
  <section class="card empty"><p class="muted"><?= $qs([]) === '' ? 'Henüz kişi yok. İK\'dan ya da Active Directory\'den alınan personel listesini yükleyin.' : 'Bu süzgeçle kişi yok.' ?></p></section>
<?php else: ?>
<p class="muted small list-summary"><?= count($rows) ?> kişi</p>
<div class="table-wrap"><table class="list">
  <thead><tr><th>Kişi</th><th>Birim ve unvan</th><th>Yönetici</th><th>Durum</th><th class="num">Erişim</th><th class="num">Ayrıcalıklı</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): $bad = $r['status'] !== 'active' && (int) $r['access_n'] > 0; ?>
    <tr class="<?= $bad ? 'row-crit' : '' ?>">
      <td><a href="/people/<?= (int) $r['id'] ?>"><?= e($r['name']) ?></a><div class="muted small"><?= e($r['username'] ?? '') ?><?= $r['email'] ? ' · ' . e($r['email']) : '' ?></div></td>
      <td class="small"><?= e($r['department'] ?? '') ?><div class="muted"><?= e($r['title'] ?? '') ?></div></td>
      <td class="small"><?= $r['manager_name'] ? e($r['manager_name']) : ($r['status'] === 'active' ? '<span class="warn-text">tanımsız</span>' : '—') ?></td>
      <td><?= status_badge('person', $r['status']) ?><?= $r['left_on'] ? '<div class="muted small">' . e(fmt_date($r['left_on'])) . '</div>' : '' ?></td>
      <td class="num <?= $bad ? 'warn-text' : '' ?>"><?= (int) $r['access_n'] ?></td>
      <td class="num"><?= (int) $r['priv_n'] ?: '' ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>
