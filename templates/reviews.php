<?php
use Teyit\Campaigns;
use Teyit\Teyit;
$total = (int) ($counts['total'] ?? 0);
$pending = (int) ($counts['pending'] ?? 0);
$left = $counts['due'] ? days_until($counts['due']) : null;
$gi = 0;
?>
<div class="page-head">
  <div>
    <h1>Gözden geçirmelerim</h1>
    <p class="muted">Aşağıdaki kişilerin sistemlere erişimi size soruluyor. Her erişim için karar verin: işini yapması için gerekiyorsa <b>Kalsın</b>, gerekmiyorsa <b>Kaldırılsın</b>. Emin değilseniz kişiye ya da sistem sahibine sorun.</p>
  </div>
</div>

<?php if (!$total): ?>
  <section class="card empty"><p class="muted">Açık bir kampanyada size atanmış erişim yok.</p></section>
<?php else: ?>

<section class="kpis">
  <div class="kpi <?= $pending ? 'kpi-warn' : '' ?>"><span class="kpi-label">Karar bekleyen</span><span class="kpi-value"><?= $pending ?></span><span class="kpi-note"><?= $total ?> erişimin <?= $total - $pending ?> tanesine karar verdiniz</span></div>
  <div class="kpi <?= $left !== null && $left < 0 ? 'kpi-crit' : '' ?>"><span class="kpi-label">Son gün</span><span class="kpi-value small-value"><?= e(fmt_date($counts['due'])) ?></span>
    <span class="kpi-note"><?= $left === null ? '' : ($left < 0 ? -$left . ' gün geçti' : ($left === 0 ? 'bugün' : $left . ' gün kaldı')) ?></span></div>
  <div class="kpi"><span class="kpi-label">İlerleme</span><span class="kpi-value">%<?= $total ? (int) floor(100 * ($total - $pending) / $total) : 0 ?></span><span class="kpi-note"><?= pct_bar($total ? (int) floor(100 * ($total - $pending) / $total) : 0) ?></span></div>
  <div class="kpi"><span class="kpi-label">Kararlar ne zaman kesinleşir?</span><span class="kpi-note">Kampanya kapanana kadar kararınızı değiştirebilirsiniz. "Kaldırılsın" dediğiniz erişim sistem sahibinin kaldırılacaklar listesine düşer.</span></div>
</section>

<details class="card">
  <summary>İşaretler ne anlama geliyor?</summary>
  <table class="list compact"><tbody>
    <?php foreach (Teyit::FLAGS as $k => [$label, $hint]): ?><tr><td class="nowrap"><span class="flag flag-<?= e($k) ?>"><?= e($label) ?></span></td><td class="small"><?= e($hint) ?><?= in_array($k, Campaigns::RISK_FLAGS, true) ? ' <b>Korumak için gerekçe yazmanız gerekir.</b>' : '' ?></td></tr><?php endforeach; ?>
  </tbody></table>
</details>

<nav class="tabs">
  <a href="/reviews"<?= $show === 'pending' ? ' class="on"' : '' ?>>Karar bekleyenler (<?= $pending ?>)</a>
  <a href="/reviews?show=all"<?= $show === 'all' ? ' class="on"' : '' ?>>Tümü (<?= $total ?>)</a>
</nav>

<?php if (!$groups): ?>
  <section class="card empty"><p class="ok-text"><?= icon('check') ?> Tüm erişimlere karar verdiniz. Teşekkürler.</p><p class="muted small">Kararlarınızı görmek ya da değiştirmek için "Tümü" sekmesine geçin.</p></section>
<?php else: ?>
<form id="decide" method="post" action="/reviews/decide">
  <?= csrf_field() ?>
  <input type="hidden" name="back" value="<?= e($show) ?>">

  <?php foreach ($groups as $g): $gi++; $leaver = $g['person_status'] !== null && $g['person_status'] !== 'active'; ?>
  <section class="card review-group">
    <header>
      <div>
        <h3><?php if ($g['person_name'] !== null): ?><?= e($g['person_name']) ?><?php else: ?><span class="flag flag-orphan">Sahipsiz hesap</span> <span class="code"><?= e($g['account_name']) ?></span><?php endif; ?></h3>
        <p class="muted small"><?= implode(' · ', array_filter([e($g['department'] ?? ''), $g['person_name'] !== null ? status_badge('person', $g['person_status']) : 'Bu hesap kimseyle eşleşmedi. Kimin olduğunu bilmiyorsanız kaldırılsın deyin.'])) ?></p>
      </div>
      <label class="check small"><input type="checkbox" data-check-all="g<?= $gi ?>"> Bu kişinin tüm erişimlerini seç</label>
    </header>
    <div class="table-wrap"><table class="list">
      <thead><tr><th class="sel"><span class="sr">Seç</span></th><th>Sistem ve yetki</th><th>Son giriş</th><th>Gerekçe</th><th class="act">Karar</th></tr></thead>
      <tbody>
      <?php foreach ($g['items'] as $it): $id = (int) $it['id']; $done = $it['decision'] !== 'pending'; ?>
        <tr class="<?= $done ? 'row-done' : '' ?>">
          <td class="sel"><input type="checkbox" name="items[]" value="<?= $id ?>" data-group="g<?= $gi ?>" aria-label="Seç: <?= e($it['app_name'] . ' ' . $it['entitlement_name']) ?>"></td>
          <td><b><?= e($it['app_name']) ?></b> · <?= e($it['entitlement_name']) ?>
            <div class="small muted">hesap <span class="code"><?= e($it['account_name']) ?></span><?= count(array_unique(array_column($groups, 'campaign_name'))) > 1 ? ' · ' . e($it['code']) : '' ?></div>
            <div class="flags"><?= flag_badges($it['flags'], $it['flag_note']) ?></div></td>
          <td class="small nowrap"><?= last_login_cell($it['last_login_at']) ?></td>
          <td><input class="comment" name="comment_<?= $id ?>" maxlength="1000" value="<?= e($it['comment'] ?? '') ?>"
                     placeholder="<?= array_intersect(set_list($it['flags']), Campaigns::RISK_FLAGS) ? 'Korunacaksa neden? (zorunlu)' : 'İsteğe bağlı' ?>" aria-label="Gerekçe"></td>
          <td class="act">
            <?php if ($done): ?>
              <?= status_badge('decision', $it['decision']) ?>
              <button class="btn btn-sm btn-ghost" name="one_<?= $id ?>" value="pending" title="Kararı geri al">Geri al</button>
            <?php else: ?>
              <span class="decision-btns">
                <button class="btn btn-sm btn-keep" name="one_<?= $id ?>" value="keep">Kalsın</button>
                <button class="btn btn-sm btn-revoke" name="one_<?= $id ?>" value="revoke">Kaldırılsın</button>
              </span>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </section>
  <?php endforeach; ?>

  <div class="sticky-bar">
    <span class="small"><b data-count-of="items[]">0</b> erişim seçili</span>
    <input name="comment" maxlength="1000" placeholder="Seçilenler için ortak gerekçe (riskli işaretliler için zorunlu)" aria-label="Ortak gerekçe">
    <button class="btn btn-keep" name="decision" value="keep">Seçilenler kalsın</button>
    <button class="btn btn-revoke" name="decision" value="revoke">Seçilenler kaldırılsın</button>
  </div>
</form>
<?php endif; ?>
<?php endif; ?>
