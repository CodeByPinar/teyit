<?php
use Teyit\Auth;
use Teyit\Teyit;
$active = $c['status'] === 'active';
$canEdit = Auth::can('edit');
$left = days_until($c['due_on']);
$qs = static function (array $over) use ($f): string {
    $q = array_filter(array_merge($f, $over), static fn ($v) => $v !== '' && $v !== null);
    return $q ? '?' . http_build_query($q) : '';
};
$mailSum = [];
foreach ($mails as $m) {
    $mailSum[$m['kind']][$m['status']] = (int) $m['n'];
}
$mailKinds = ['campaign_open' => 'Açılış', 'reminder' => 'Hatırlatma', 'removal' => 'Kaldırma bildirimi', 'invite' => 'Hesap daveti'];
?>
<p class="crumbs"><a href="/campaigns">Kampanyalar</a> / <?= e($c['code']) ?></p>
<div class="page-head">
  <div>
    <h1><?= e($c['name']) ?> <?= status_badge('campaign', $c['status']) ?></h1>
    <p class="muted"><?= e(implode(', ', array_column($c['apps'], 'name'))) ?> · <?= e(Teyit::SCOPES[$c['scope']]) ?> · <?= e(Teyit::REVIEWER_MODES[$c['reviewer_mode']]) ?>
      · açılış <?= e(fmt_date($c['opened_at'])) ?> (<?= e($c['opened_by_name'] ?? '—') ?>)<?= $c['closed_at'] ? ' · kapanış ' . e(fmt_date($c['closed_at'])) . ' (' . e($c['closed_by_name'] ?? '—') . ')' : '' ?></p>
  </div>
  <div class="actions">
    <a class="btn" href="/campaigns/<?= e($c['code']) ?>/items.csv">CSV</a>
    <a class="btn" href="/campaigns/<?= e($c['code']) ?>/report"><?= icon('print') ?> Rapor</a>
    <?php if ($active && $canEdit): ?>
      <form method="post" action="/campaigns/<?= e($c['code']) ?>/remind"><?= csrf_field() ?><button class="btn" title="Bekleyen kalemi olan herkese e-posta"><?= icon('mail') ?> Hatırlat</button></form>
      <form method="post" action="/campaigns/<?= e($c['code']) ?>/close"><?= csrf_field() ?><button class="btn btn-primary" data-confirm="Kampanya kapatılsın mı? Kapanınca kararlar değiştirilemez<?= $s['pending'] ? ' ve karar verilmemiş ' . $s['pending'] . ' erişim raporda ayrıca listelenir' : '' ?>.">Kampanyayı kapat</button></form>
    <?php endif; ?>
  </div>
</div>

<section class="kpis five">
  <div class="kpi"><span class="kpi-label">İlerleme</span><span class="kpi-value">%<?= $s['pct'] ?></span><span class="kpi-note"><?= $s['total'] - $s['pending'] ?> / <?= $s['total'] ?> karar</span><?= pct_bar($s['pct']) ?></div>
  <a class="kpi" href="<?= e($qs(['decision' => 'keep'])) ?>"><span class="kpi-label">Kalsın</span><span class="kpi-value"><?= $s['keep_n'] ?></span><span class="kpi-note">korunan erişim</span></a>
  <a class="kpi <?= $s['revoke_n'] ? 'kpi-warn' : '' ?>" href="<?= e($qs(['decision' => 'revoke'])) ?>"><span class="kpi-label">Kaldırılsın</span><span class="kpi-value"><?= $s['revoke_n'] ?></span>
    <span class="kpi-note"><?= $s['rem_verified'] ?> doğrulandı · <?= $s['rem_manual'] ?> bildirildi · <?= $s['rem_open'] ?> bekliyor</span></a>
  <a class="kpi <?= $s['pending'] && $active && $left < 0 ? 'kpi-crit' : '' ?>" href="<?= e($qs(['decision' => 'pending'])) ?>"><span class="kpi-label">Karar bekleyen</span><span class="kpi-value"><?= $s['pending'] ?></span>
    <span class="kpi-note">son gün <?= e(fmt_date($c['due_on'])) ?><?= $active ? ' · ' . ($left < 0 ? -$left . ' gün geçti' : $left . ' gün kaldı') : '' ?></span></a>
  <a class="kpi <?= $s['unassigned'] ? 'kpi-crit' : '' ?>" href="<?= e($qs(['reviewer' => 'none'])) ?>"><span class="kpi-label">Gözden geçireni yok</span><span class="kpi-value"><?= $s['unassigned'] ?></span><span class="kpi-note">atama bekleyen erişim</span></a>
</section>

<div class="grid-2 wide-left">
  <section class="card">
    <div class="section-head"><h2>Gözden geçirenler</h2></div>
    <div class="table-wrap"><table class="list reviewer-list">
      <thead><tr><th>Kişi</th><th>İlerleme</th><th class="num">Kaldırılsın</th><th class="num">Riskli, bekleyen</th><th>Son giriş</th></tr></thead>
      <tbody>
      <?php foreach ($reviewers as $r): $pct = $r['total'] ? (int) floor(100 * $r['done'] / $r['total']) : 0; ?>
        <tr>
          <td><?php if ($r['reviewer_user_id'] === null): ?><a class="warn-text" href="<?= e($qs(['reviewer' => 'none'])) ?>">Atanmamış</a><?php else: ?>
            <a href="<?= e($qs(['reviewer' => $r['reviewer_user_id']])) ?>"><?= e($r['name']) ?></a><div class="muted small"><?= e($r['email']) ?></div><?php endif; ?></td>
          <td class="nowrap"><?= pct_bar($pct) ?> <span class="small"><?= (int) $r['done'] ?>/<?= (int) $r['total'] ?></span></td>
          <td class="num"><?= (int) $r['revoke_n'] ?></td>
          <td class="num <?= $r['risky_pending'] ? 'warn-text' : '' ?>"><?= (int) $r['risky_pending'] ?></td>
          <td class="small nowrap"><?= $r['reviewer_user_id'] === null ? '' : ($r['last_login_at'] ? e(fmt_date($r['last_login_at'])) : '<span class="warn-text">hiç girmedi</span>') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </section>

  <section class="card">
    <div class="section-head"><h2>Risk işaretleri</h2></div>
    <table class="list compact"><tbody>
      <?php foreach (Teyit::FLAGS as $k => [$label, $hint]): $cnt = $s['f_' . $k] ?? 0; ?>
        <tr><td><a href="<?= e($qs(['flag' => $k])) ?>"><span class="flag flag-<?= $k ?>"><?= e($label) ?></span></a></td><td class="num"><?= (int) $cnt ?></td><td class="small muted"><?= e($hint) ?></td></tr>
      <?php endforeach; ?>
    </tbody></table>
    <?php if ($mailSum): ?>
      <h3>E-postalar</h3>
      <p class="small"><?php foreach ($mailSum as $k => $st): ?><?= e($mailKinds[$k] ?? $k) ?>: <?= (int) ($st['sent'] ?? 0) ?> gönderildi<?= !empty($st['failed']) ? ', <span class="warn-text">' . (int) $st['failed'] . ' başarısız</span>' : '' ?><?= !empty($st['skipped']) ? ', ' . (int) $st['skipped'] . ' atlandı' : '' ?><br><?php endforeach; ?></p>
    <?php endif; ?>
    <?php if ($active && $canEdit): ?>
      <form method="post" action="/campaigns/<?= e($c['code']) ?>/extend" class="inline-form">
        <?= csrf_field() ?>
        <label class="small">Son günü uzat <input type="date" name="due_on" min="<?= e(date('Y-m-d', strtotime($c['due_on'] . ' +1 day'))) ?>" required></label>
        <button class="btn btn-sm">Uzat</button>
      </form>
    <?php endif; ?>
  </section>
</div>

<h2 id="kalemler">Erişimler</h2>
<form class="filters" method="get" action="/campaigns/<?= e($c['code']) ?>">
  <input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Kişi, hesap, yetki, birim">
  <select name="decision"><?= options(Teyit::DECISIONS, $f['decision'], 'Tüm kararlar') ?></select>
  <select name="flag"><?= options(['risky' => 'Riskli işaretli'] + array_map(static fn ($x) => $x[0], Teyit::FLAGS), $f['flag'], 'Tüm işaretler') ?></select>
  <select name="app"><?= options(array_column($c['apps'], 'name', 'id'), $f['app'], 'Tüm sistemler') ?></select>
  <select name="reviewer"><?= options(['none' => 'Atanmamış'] + array_column(array_filter($reviewers, static fn ($r) => $r['reviewer_user_id'] !== null), 'name', 'reviewer_user_id'), $f['reviewer'], 'Tüm gözden geçirenler') ?></select>
  <select name="remediation"><?= options(array_slice(Teyit::REMEDIATION, 1, null, true), $f['remediation'], 'Kaldırma durumu') ?></select>
  <button class="btn">Süz</button>
  <?php if ($qs([]) !== ''): ?><a class="btn btn-ghost" href="/campaigns/<?= e($c['code']) ?>">Temizle</a><?php endif; ?>
</form>

<?php if (!$items): ?>
  <section class="card empty"><p class="muted">Bu süzgeçle erişim yok.</p></section>
<?php else: ?>
<?php if ($active && $canEdit): ?>
<form id="reassign" method="post" action="/campaigns/<?= e($c['code']) ?>/reassign" class="bulk-bar">
  <?= csrf_field() ?>
  <input type="hidden" name="back_reviewer" value="<?= e($f['reviewer']) ?>">
  <span class="muted small">Seçilenleri (<b data-count-of="items[]">0</b>) başka birine ata:</span>
  <select name="user_id" required><?= user_options(null, true, 'Gözden geçiren seçin') ?></select>
  <button class="btn" data-confirm="Seçilen erişimler yeniden atansın mı? Verilmiş kararlar sıfırlanır.">Ata</button>
</form>
<?php endif; ?>
<p class="muted small list-summary"><?= count($items) ?> erişim</p>
<div class="table-wrap"><table class="list">
  <thead><tr><?= $active && $canEdit ? '<th class="sel"><span class="sr">Seç</span></th>' : '' ?><th>Kişi</th><th>Sistem ve yetki</th><th>Son giriş</th><th>Gözden geçiren</th><th>Karar</th><th>Kaldırma</th></tr></thead>
  <tbody>
  <?php foreach (array_slice($items, 0, 1000) as $it): ?>
    <tr>
      <?php if ($active && $canEdit): ?><td class="sel"><input type="checkbox" name="items[]" value="<?= (int) $it['id'] ?>" form="reassign" aria-label="Seç"></td><?php endif; ?>
      <td><?php if ($it['person_id']): ?><a href="/people/<?= (int) $it['person_id'] ?>"><?= e($it['person_name']) ?></a><?php else: ?><?= e($it['person_name'] ?? '—') ?><?php endif; ?>
        <div class="muted small"><?= e($it['department'] ?? '') ?><?= $it['person_status'] && $it['person_status'] !== 'active' ? ' · ' . status_badge('person', $it['person_status']) : '' ?></div></td>
      <td><b><?= e($it['app_name']) ?></b> · <?= e($it['entitlement_name']) ?><div class="small muted code"><?= e($it['account_name']) ?></div><div class="flags"><?= flag_badges($it['flags'], $it['flag_note']) ?></div></td>
      <td class="small nowrap"><?= last_login_cell($it['last_login_at']) ?></td>
      <td class="small"><?= $it['reviewer_name'] ? e($it['reviewer_name']) : '<span class="warn-text">atanmamış</span>' ?><div class="muted"><?= e(Teyit::REVIEWER_REASONS[$it['reviewer_reason'] ?? ''] ?? '') ?></div></td>
      <td class="small"><?= status_badge('decision', $it['decision']) ?><?= $it['comment'] ? '<div class="muted">' . e(mb_strimwidth($it['comment'], 0, 80, '…')) . '</div>' : '' ?><?= $it['decided_at'] ? '<div class="muted">' . e(fmt_date($it['decided_at'])) . '</div>' : '' ?></td>
      <td class="small"><?= $it['remediation'] !== 'none' ? status_badge('remediation', $it['remediation']) : '' ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php if (count($items) > 1000): ?><p class="muted small">İlk 1000 erişim gösteriliyor. Tamamı için CSV alın.</p><?php endif; ?>
<?php endif; ?>
