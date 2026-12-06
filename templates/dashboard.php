<?php
use Teyit\Auth;
use Teyit\Teyit;
$stale = (int) setting('stale_import_days', '90');
$empty = !$s['apps'] && !$s['people_active'];
?>
<div class="page-head">
  <div>
    <h1>Panel</h1>
    <p class="muted"><?= e(setting('org_name')) ?> · <?= (int) $s['people_active'] ?> çalışan · <?= (int) $s['apps'] ?> sistem · <?= (int) $s['access_n'] ?> erişim</p>
  </div>
  <?php if (Auth::can('edit')): ?>
  <div class="actions">
    <a class="btn" href="/people/import"><?= icon('upload') ?> Personel listesi</a>
    <a class="btn btn-primary" href="/campaigns/new">Yeni kampanya</a>
  </div>
  <?php endif; ?>
</div>

<?php if ($mine): ?>
<section class="card card-accent setup-banner">
  <div><h2>Size atanmış <?= $mine ?> erişim karar bekliyor</h2><p class="muted small">Her erişim için "kalsın" ya da "kaldırılsın" deyin.</p></div>
  <a class="btn btn-primary" href="/reviews">Gözden geçir →</a>
</section>
<?php endif; ?>

<?php if ($empty): ?>
<section class="card">
  <h2>Nasıl başlanır?</h2>
  <ol class="start-steps">
    <li><b>Personel listesini yükleyin.</b> İK'dan ya da Active Directory'den alınan liste: kim çalışıyor, kim ayrıldı, yöneticisi kim. <a href="/people/import">Personel listesi yükle</a></li>
    <li><b>Sistemleri ekleyin.</b> Gözden geçirilecek her uygulama için bir kayıt açın ve sahibini seçin. <a href="/apps/new">Sistem ekle</a></li>
    <li><b>Erişim listelerini yükleyin.</b> Her sistemden "hangi hesap hangi yetkiye sahip" listesini CSV olarak alın. GLPI ve Active Directory için <a href="/integrations">Bağlantılar</a> sayfasına bakın.</li>
    <li><b>Kampanyayı açın.</b> Yöneticiler kendi ekiplerinin erişimlerini görür ve karar verir. Kaldırılan erişim, sistemin sonraki listesinde görünmezse doğrulanır.</li>
  </ol>
</section>
<?php endif; ?>

<section class="kpis five">
  <a class="kpi <?= $s['leaver_access'] ? 'kpi-crit' : '' ?>" href="/access?flag=leaver"><span class="kpi-label">Ayrılan kişilerin erişimi</span><span class="kpi-value"><?= (int) $s['leaver_access'] ?></span>
    <span class="kpi-note"><?= (int) $s['leavers'] ?> kişi ayrılmış ama erişimi duruyor</span></a>
  <a class="kpi <?= $s['orphans'] ? 'kpi-warn' : '' ?>" href="/access?flag=orphan"><span class="kpi-label">Sahipsiz hesap</span><span class="kpi-value"><?= (int) $s['orphans'] ?></span>
    <span class="kpi-note">Personel listesindeki kimseyle eşleşmeyen hesaplar</span></a>
  <a class="kpi" href="/access?flag=privileged"><span class="kpi-label">Ayrıcalıklı erişim</span><span class="kpi-value"><?= (int) $s['privileged'] ?></span>
    <span class="kpi-note"><?= (int) $s['dormant'] ?> erişim uzun süredir kullanılmıyor</span></a>
  <a class="kpi <?= $s['sod'] ? 'kpi-warn' : '' ?>" href="/sod"><span class="kpi-label">Görev ayrılığı çakışması</span><span class="kpi-value"><?= (int) $s['sod'] ?></span>
    <span class="kpi-note">Birlikte olmaması gereken yetkileri olan kişi</span></a>
  <a class="kpi <?= $s['rem_open'] ? 'kpi-crit' : '' ?>" href="/remediation"><span class="kpi-label">Kaldırılmayı bekleyen</span><span class="kpi-value"><?= (int) $s['rem_open'] ?></span>
    <span class="kpi-note"><?= (int) $s['rem_manual'] ?> kaldırma doğrulama bekliyor<?= $s['rem_oldest'] ? ' · en eskisi ' . (int) $s['rem_oldest'] . ' gün' : '' ?></span></a>
</section>

<div class="grid-2 wide-left">
  <section class="card">
    <div class="section-head"><h2>Açık kampanyalar</h2><?php if (Auth::can('edit')): ?><a class="btn btn-sm" href="/campaigns">Tümü</a><?php endif; ?></div>
    <?php if (!$campaigns): ?>
      <p class="muted">Açık kampanya yok.<?= $closed ? ' Son kampanya ' . e(fmt_date($closed['closed_at'])) . ' tarihinde kapandı.' : '' ?></p>
    <?php else: ?>
      <table class="list">
        <thead><tr><th>Kampanya</th><th>İlerleme</th><th>Son gün</th></tr></thead>
        <tbody>
        <?php foreach ($campaigns as $c): $st = $c['stats']; $left = days_until($c['due_on']); ?>
          <tr>
            <td><a href="/campaigns/<?= e($c['code']) ?>"><?= e($c['name']) ?></a><div class="muted small code"><?= e($c['code']) ?> · <?= count($c['apps']) ?> sistem</div></td>
            <td><div class="progress"><?= pct_bar($st['pct']) ?><span class="num small">%<?= $st['pct'] ?></span></div>
              <div class="muted small"><?= $st['total'] - $st['pending'] ?> / <?= $st['total'] ?> karar · <?= $st['revoke_n'] ?> kaldırılsın<?= $st['unassigned'] ? ' · <span class="warn-text">' . $st['unassigned'] . ' atanmamış</span>' : '' ?></div></td>
            <td class="nowrap small"><?= e(fmt_date($c['due_on'])) ?><div class="<?= $left < 0 ? 'warn-text' : 'muted' ?>"><?= $left < 0 ? -$left . ' gün geçti' : ($left === 0 ? 'bugün' : $left . ' gün kaldı') ?></div></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
    <?php if ($closed): $cs = $closed['stats']; ?>
      <p class="muted small">Son kapanan: <a href="/campaigns/<?= e($closed['code']) ?>"><?= e($closed['name']) ?></a> · <?= $cs['total'] ?> erişim, <?= $cs['revoke_n'] ?> kaldırma kararı, <?= $cs['rem_verified'] ?> tanesi doğrulandı.</p>
    <?php endif; ?>
  </section>

  <section class="card">
    <div class="section-head"><h2>Ayrılan ama erişimi duranlar</h2><a class="btn btn-sm" href="/people?flag=leaver_access">Tümü</a></div>
    <?php if (!$leavers): ?>
      <p class="ok-text small"><?= icon('check') ?> Ayrılan kişilerin açık erişimi yok.</p>
    <?php else: ?>
      <table class="list compact">
        <tbody>
        <?php foreach ($leavers as $l): ?>
          <tr><td><a href="/people/<?= (int) $l['id'] ?>"><?= e($l['name']) ?></a><div class="muted small"><?= e($l['department'] ?? '') ?><?= $l['left_on'] ? ' · ' . e(fmt_date($l['left_on'])) . ' ayrıldı' : '' ?></div></td>
            <td class="small"><b><?= (int) $l['access_n'] ?></b> erişim<div class="muted"><?= e(mb_strimwidth((string) $l['apps'], 0, 50, '…')) ?></div></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </section>
</div>

<section class="card">
  <div class="section-head"><h2>Erişim listeleri ne kadar güncel?</h2><?php if (Auth::can('edit')): ?><a class="btn btn-sm" href="/apps">Sistemler</a><?php endif; ?></div>
  <?php if (!$apps): ?>
    <p class="muted">Henüz sistem yok.</p>
  <?php else: ?>
    <p class="muted small">Kaldırma kararlarının doğrulanması için her sistemin erişim listesi düzenli yüklenmeli. <?= $stale ?> günden eski listeler işaretlidir.</p>
    <div class="table-wrap"><table class="list">
      <thead><tr><th>Sistem</th><th>Kaynak</th><th class="num">Hesap</th><th class="num">Sahipsiz</th><th>Son yükleme</th></tr></thead>
      <tbody>
      <?php foreach ($apps as $a): $old = $a['age'] === null || (int) $a['age'] > $stale; ?>
        <tr><td><a href="/apps/<?= (int) $a['id'] ?>"><?= e($a['name']) ?></a></td>
          <td class="small"><?= e(Teyit::SOURCES[$a['source']] ?? $a['source']) ?></td>
          <td class="num"><?= (int) $a['account_n'] ?></td>
          <td class="num <?= $a['orphan_n'] ? 'warn-text' : '' ?>"><?= (int) $a['orphan_n'] ?></td>
          <td class="small nowrap <?= $old ? 'warn-text' : '' ?>"><?= $a['last_import_at'] ? e(fmt_date($a['last_import_at'])) . ' · ' . (int) $a['age'] . ' gün önce' : 'hiç yüklenmedi' ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
</section>
