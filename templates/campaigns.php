<?php
use Teyit\Auth;
use Teyit\Teyit;
?>
<div class="page-head">
  <div>
    <h1>Kampanyalar</h1>
    <p class="muted">Her kampanya, seçilen sistemlerdeki erişimlerin o anki kopyasını alır ve gözden geçirenlere dağıtır. Kapanan kampanya değiştirilemez; denetçiye kanıt olarak raporu verilir.</p>
  </div>
  <?php if (Auth::can('edit')): ?><div class="actions"><a class="btn btn-primary" href="/campaigns/new">Yeni kampanya</a></div><?php endif; ?>
</div>

<?php if (!$rows): ?>
  <section class="card empty"><p class="muted">Henüz kampanya yok.<?= Auth::can('edit') ? ' Erişim listelerini yükledikten sonra <a href="/campaigns/new">ilk kampanyayı açın</a>.' : '' ?></p></section>
<?php else: ?>
<div class="table-wrap"><table class="list">
  <thead><tr><th>Kampanya</th><th>Durum</th><th>Sistemler</th><th>Gözden geçiren</th><th>İlerleme</th><th>Son gün</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $c): $pct = $c['item_n'] ? (int) floor(100 * $c['done_n'] / $c['item_n']) : 0; ?>
    <tr>
      <td><a href="/campaigns/<?= e($c['code']) ?>"><?= e($c['name']) ?></a><div class="muted small code"><?= e($c['code']) ?></div></td>
      <td><?= status_badge('campaign', $c['status']) ?></td>
      <td class="small"><?= e(mb_strimwidth((string) $c['app_names'], 0, 70, '…')) ?><div class="muted"><?= e(Teyit::SCOPES[$c['scope']]) ?></div></td>
      <td class="small"><?= e(Teyit::REVIEWER_MODES[$c['reviewer_mode']]) ?></td>
      <td><?php if ($c['status'] === 'draft'): ?><span class="muted small">açılmadı</span><?php else: ?>
        <div class="progress"><?= pct_bar($pct) ?><span class="num small">%<?= $pct ?></span></div>
        <div class="muted small"><?= (int) $c['done_n'] ?> / <?= (int) $c['item_n'] ?> · <?= (int) $c['revoke_n'] ?> kaldırılsın</div><?php endif; ?></td>
      <td class="small nowrap"><?= e(fmt_date($c['due_on'])) ?><?php if ($c['status'] === 'active' && is_overdue($c['due_on'])): ?><div class="warn-text">süresi geçti</div><?php elseif ($c['status'] === 'closed'): ?><div class="muted">kapandı <?= e(fmt_date($c['closed_at'])) ?></div><?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>
