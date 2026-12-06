<?php
use Teyit\Teyit;
?>
<p class="crumbs"><a href="/people">Kişiler</a> / <?= e($p['name']) ?></p>
<div class="page-head">
  <div>
    <h1><?= e($p['name']) ?> <?= status_badge('person', $p['status']) ?></h1>
    <p class="muted"><?= e(implode(' · ', array_filter([$p['title'], $p['department'], $p['username'], $p['email'], $p['employee_no'] ? 'sicil ' . $p['employee_no'] : null]))) ?></p>
  </div>
</div>

<?php if ($p['status'] !== 'active' && $access): ?>
  <div class="flash flash-error" role="status"><?= icon('alert') ?><span>Bu kişi <?= $p['left_on'] ? e(fmt_date($p['left_on'])) . ' tarihinde ' : '' ?><?= $p['status'] === 'leaver' ? 'ayrılmış' : 'dizinde kapatılmış' ?>, ama <?= count($access) ?> erişimi hâlâ duruyor. Sistem sahipleriyle kaldırın; sonraki erişim listesi yüklenince burada görünmez.</span></div>
<?php endif; ?>

<div class="grid-2 wide-left">
  <section class="card">
    <div class="section-head"><h2>Güncel erişimler (<?= count($access) ?>)</h2></div>
    <?php if (!$access): ?><p class="muted">Bu kişiye bağlı erişim yok.</p><?php else: ?>
    <div class="table-wrap"><table class="list">
      <thead><tr><th>Sistem</th><th>Yetki</th><th>Hesap</th><th>Son giriş</th></tr></thead>
      <tbody>
      <?php foreach ($access as $a): ?>
        <tr><td><a href="/apps/<?= (int) $a['app_id'] ?>"><?= e($a['app_name']) ?></a></td>
          <td><?= e($a['entitlement']) ?><?= $a['is_privileged'] ? ' <span class="flag flag-privileged">Ayrıcalıklı</span>' : '' ?></td>
          <td class="small code"><?= e($a['account_name']) ?><?= $a['account_status'] !== 'active' ? ' <span class="muted">(kapalı)</span>' : '' ?></td>
          <td class="small nowrap"><?= last_login_cell($a['last_login_at'], $a['dormant_days'] === null ? null : (int) $a['dormant_days']) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </section>

  <section class="card">
    <h2>Bilgiler</h2>
    <dl class="kv">
      <dt>Yönetici</dt><dd><?= $p['manager_id'] ? '<a href="/people/' . (int) $p['manager_id'] . '">' . e($p['manager_name']) . '</a>' : '<span class="warn-text">tanımsız</span>' ?></dd>
      <dt>Kaynak</dt><dd><?= e(Teyit::SOURCES[$p['source']] ?? ($p['source'] === 'manual' ? 'Elle' : $p['source'])) ?></dd>
      <dt>Kayıt</dt><dd><?= e(fmt_date($p['created_at'])) ?></dd>
      <?php if ($p['left_on']): ?><dt>Ayrılış</dt><dd><?= e(fmt_date($p['left_on'])) ?></dd><?php endif; ?>
    </dl>
    <?php if ($sod): ?>
      <h3>Görev ayrılığı çakışması</h3>
      <ul class="plain small">
        <?php foreach ($sod as $x): ?><li><span class="flag flag-sod"><?= e($x['rule']) ?></span> <?= e($x['app_a'] . ' / ' . $x['ent_a']) ?> + <?= e($x['app_b'] . ' / ' . $x['ent_b']) ?></li><?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <?php if ($reports): ?>
      <h3>Bağlı çalışanlar (<?= count($reports) ?>)</h3>
      <ul class="plain small">
        <?php foreach ($reports as $r): ?><li><a href="/people/<?= (int) $r['id'] ?>"><?= e($r['name']) ?></a> <span class="muted"><?= e($r['title'] ?? '') ?></span><?= $r['status'] !== 'active' ? ' ' . status_badge('person', $r['status']) : '' ?></li><?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>
</div>

<section class="card">
  <h2>Gözden geçirme geçmişi</h2>
  <?php if (!$reviews): ?><p class="muted">Bu kişinin erişimleri henüz bir kampanyada gözden geçirilmedi.</p><?php else: ?>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Kampanya</th><th>Sistem ve yetki</th><th>Gözden geçiren</th><th>Karar</th><th>Kaldırma</th></tr></thead>
    <tbody>
    <?php foreach ($reviews as $r): ?>
      <tr><td><a href="/campaigns/<?= e($r['code']) ?>"><?= e($r['campaign_name']) ?></a><div class="muted small code"><?= e($r['code']) ?></div></td>
        <td><?= e($r['app_name']) ?> · <?= e($r['entitlement_name']) ?><div class="flags"><?= flag_badges($r['flags'], $r['flag_note']) ?></div></td>
        <td class="small"><?= e($r['reviewer_name'] ?? '—') ?></td>
        <td class="small"><?= status_badge('decision', $r['decision']) ?><?= $r['comment'] ? '<div class="muted">' . e($r['comment']) . '</div>' : '' ?></td>
        <td class="small"><?= $r['remediation'] !== 'none' ? status_badge('remediation', $r['remediation']) : '' ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
