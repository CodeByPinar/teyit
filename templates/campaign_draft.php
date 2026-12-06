<?php
use Teyit\Auth;
use Teyit\Teyit;
$n = count($plan['items']);
$missing = count($plan['missing']);
?>
<p class="crumbs"><a href="/campaigns">Kampanyalar</a> / <?= e($c['code']) ?></p>
<div class="page-head">
  <div>
    <h1><?= e($c['name']) ?> <?= status_badge('campaign', 'draft') ?></h1>
    <p class="muted"><?= e(implode(', ', array_column($c['apps'], 'name'))) ?> · <?= e(Teyit::SCOPES[$c['scope']]) ?> · <?= e(Teyit::REVIEWER_MODES[$c['reviewer_mode']]) ?> · son gün <?= e(fmt_date($c['due_on'])) ?></p>
  </div>
  <?php if (Auth::can('edit')): ?>
  <div class="actions">
    <a class="btn" href="/campaigns/<?= e($c['code']) ?>/edit">Düzenle</a>
    <form method="post" action="/campaigns/<?= e($c['code']) ?>/delete"><?= csrf_field() ?><button class="btn btn-ghost" data-confirm="Taslak silinsin mi?">Sil</button></form>
  </div>
  <?php endif; ?>
</div>

<?= stepper_nav(['Sistemler', 'Gözden geçiren', 'Ad ve süre', 'Kontrol ve açılış'], 3) ?>

<section class="step">
  <h2>4. Açılırsa ne olacak?</h2>
  <p class="step-help">Bu sayılar şu anki erişim listelerinden hesaplandı. Kampanya açıldığı an erişimlerin kopyası alınır; sonraki yüklemeler bu kopyayı değiştirmez.</p>
  <div class="preview-stats">
    <div><b><?= $n ?></b><span>erişim gözden geçirilecek</span></div>
    <div><b><?= count($plan['reviewers']) ?></b><span>gözden geçiren</span></div>
    <div><b class="<?= ($plan['flags']['leaver'] ?? 0) ? 'penalty' : '' ?>"><?= (int) ($plan['flags']['leaver'] ?? 0) ?></b><span>ayrılan kişinin erişimi</span></div>
    <div><b class="<?= ($plan['flags']['orphan'] ?? 0) ? 'penalty' : '' ?>"><?= (int) ($plan['flags']['orphan'] ?? 0) ?></b><span>sahipsiz hesap erişimi</span></div>
    <div><b class="<?= $plan['unassigned'] ? 'penalty' : '' ?>"><?= $plan['unassigned'] ?></b><span>erişimin gözden geçireni yok</span></div>
  </div>

  <?php if ($plan['flags']): ?>
  <p class="small">İşaretli erişimler: <?php foreach (Teyit::FLAGS as $k => [$l]): if (!empty($plan['flags'][$k])): ?><span class="flag flag-<?= $k ?>"><?= e($l) ?> <?= (int) $plan['flags'][$k] ?></span><?php endif; endforeach; ?></p>
  <?php endif; ?>

  <?php if ($plan['unassigned']): ?>
    <div class="help-box"><p><b><?= $plan['unassigned'] ?> erişimin gözden geçireni bulunamadı.</b> Kişinin yöneticisi tanımlı değil ve sistemin sahibi yok (ya da sahip kişinin kendisi). Kampanyayı açtıktan sonra bu erişimleri birine atayabilirsiniz; daha iyisi, önce <a href="/apps">sistemlere sahip</a> atayın ya da personel listesinde yöneticileri tamamlayın.</p></div>
  <?php endif; ?>

  <?php if ($plan['reviewers']): ?>
  <h3>Kim neyi gözden geçirecek?</h3>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Gözden geçiren</th><th class="num">Erişim</th><th class="num">Riskli</th><th>Hesap</th></tr></thead>
    <tbody>
    <?php foreach ($plan['reviewers'] as $r): ?>
      <tr><td><?= e($r['name']) ?><div class="muted small"><?= e($r['email']) ?></div></td>
        <td class="num"><?= (int) $r['n'] ?></td><td class="num"><?= (int) $r['risky'] ?></td>
        <td class="small"><?= $r['has_account'] ? '<span class="ok-text">var</span>' : '<span class="warn-text">yok, açılışta oluşturulabilir</span>' ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>

  <details>
    <summary>Erişimlerin ilk 200 tanesi</summary>
    <div class="table-wrap"><table class="list compact">
      <thead><tr><th>Sistem</th><th>Hesap</th><th>Yetki</th><th>Kişi</th><th>İşaretler</th></tr></thead>
      <tbody>
      <?php foreach (array_slice($plan['items'], 0, 200) as $it): ?>
        <tr><td class="small"><?= e($it['app_name']) ?></td><td class="small code"><?= e($it['account_name']) ?></td><td class="small"><?= e($it['entitlement_name']) ?></td>
          <td class="small"><?= e($it['person_name'] ?? '—') ?></td><td><?= flag_badges($it['flags'], $it['flag_note']) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </details>
</section>

<?php if (Auth::can('edit')): ?>
<form method="post" action="/campaigns/<?= e($c['code']) ?>/open" class="card">
  <?= csrf_field() ?>
  <?php if ($missing): ?>
    <label class="check"><input type="checkbox" name="create_accounts" value="1" checked>
      <span><b><?= $missing ?> yöneticinin Teyit hesabı yok. Onlara "gözden geçiren" hesabı açılsın.</b>
      <span class="muted small"><?= $mail ? 'Her birine parolasını kendisinin belirleyeceği bir bağlantı e-postayla gider.' : 'E-posta kapalı: parola belirleme bağlantıları açılıştan sonra bir kez gösterilir, kendiniz iletirsiniz.' ?> Dizin (LDAP) açıksa ve kişi dizinden geldiyse kurum parolasıyla girer. Gözden geçiren yalnızca kendisine atanan erişimleri görür.</span></span></label>
  <?php endif; ?>
  <p class="small muted"><?= $mail ? 'Açılınca gözden geçirenlere e-posta gider.' : 'E-posta gönderimi kapalı. Açtıktan sonra gözden geçirenlere kendiniz haber verin.' ?> Açılan kampanyanın kapsamı ve gözden geçireni değiştirilemez.</p>
  <div class="btn-row"><button class="btn btn-primary"<?= $n ? '' : ' disabled' ?> data-confirm="Kampanya açılsın mı? <?= $n ?> erişim gözden geçirenlere dağıtılacak.">Kampanyayı aç</button></div>
</form>
<?php endif; ?>
