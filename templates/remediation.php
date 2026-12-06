<?php
use Teyit\Auth;
$me = Auth::user();
$canAll = in_array($me['role'], ['admin', 'editor'], true);
$open = count(array_filter($rows, static fn ($r) => $r['remediation'] === 'open'));
?>
<div class="page-head">
  <div>
    <h1>Kaldırılacak erişimler</h1>
    <p class="muted">Kampanyalarda "kaldırılsın" denen erişimler. Sistem sahibi erişimi kaldırır ve burada bildirir; sistemin sonraki erişim listesinde görünmezse kayıt kendiliğinden "doğrulandı" olur ve bu listeden çıkar.<?= $all ? '' : ' Yalnızca sahibi olduğunuz sistemler gösteriliyor.' ?></p>
  </div>
</div>

<form class="filters" method="get" action="/remediation">
  <select name="app"><?= options(array_column($apps, 'name', 'id'), $f['app'], 'Tüm sistemler') ?></select>
  <select name="state"><?= options(['open' => 'Kaldırılmayı bekliyor', 'done_manual' => 'Kaldırıldı, doğrulama bekliyor'], $f['state'], 'Tüm durumlar') ?></select>
  <button class="btn">Süz</button>
</form>

<?php if (!$rows): ?>
  <section class="card empty"><p class="ok-text"><?= icon('check') ?> Kaldırılmayı bekleyen erişim yok.</p></section>
<?php else: ?>
<p class="muted small list-summary"><?= count($rows) ?> erişim · <?= $open ?> tanesi kaldırılmayı bekliyor</p>
<div class="table-wrap"><table class="list">
  <thead><tr><th>Sistem ve hesap</th><th>Kişi</th><th>Karar</th><th>Durum</th><th>Kaldırdım</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): $mine = $canAll || (int) $r['owner_user_id'] === (int) $me['id']; ?>
    <tr class="<?= $r['remediation'] === 'open' && (int) $r['age'] > 14 ? 'row-crit' : '' ?>">
      <td><b><?= e($r['app_name']) ?></b> · <?= e($r['entitlement_name']) ?><div class="code small"><?= e($r['account_name']) ?></div><div class="muted small">sahibi: <?= e($r['owner_name'] ?? '—') ?></div></td>
      <td><?= e($r['person_name'] ?? 'Sahipsiz') ?><div class="muted small"><?= e($r['department'] ?? '') ?></div><div class="flags"><?= flag_badges($r['flags'], $r['flag_note']) ?></div></td>
      <td class="small"><a class="code" href="/campaigns/<?= e($r['code']) ?>"><?= e($r['code']) ?></a><div><?= e($r['decided_by_name'] ?? '') ?> · <?= e(fmt_date($r['decided_at'])) ?></div>
        <div class="<?= (int) $r['age'] > 14 ? 'warn-text' : 'muted' ?>"><?= (int) $r['age'] ?> gün önce</div><?= $r['comment'] ? '<div class="muted">' . e($r['comment']) . '</div>' : '' ?></td>
      <td class="small"><?= status_badge('remediation', $r['remediation']) ?><?= $r['remediation'] === 'done_manual' ? '<div class="muted">' . e($r['remediated_by_name'] ?? '') . ' · ' . e(fmt_date($r['remediated_at'])) . '</div><div class="muted">' . e($r['remediation_note'] ?? '') . '</div>' : '' ?></td>
      <td><?php if ($r['remediation'] === 'open' && $mine): ?>
        <form method="post" action="/remediation/<?= (int) $r['id'] ?>" class="inline-form">
          <?= csrf_field() ?>
          <input name="note" maxlength="1000" required placeholder="Ne yapıldı? Ör. hesap silindi, iş kaydı 4512" aria-label="Not">
          <button class="btn btn-sm">Bildir</button>
        </form>
      <?php elseif ($r['remediation'] === 'done_manual'): ?><span class="muted small">Sonraki erişim listesinde doğrulanacak.</span><?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>
