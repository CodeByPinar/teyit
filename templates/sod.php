<?php
use Teyit\Auth;
$canEdit = Auth::can('edit');
?>
<div class="page-head">
  <div>
    <h1>Görev ayrılığı</h1>
    <p class="muted">Aynı kişide birlikte bulunmaması gereken yetki çiftleri. Örnek: ödeme talimatı girme ve onaylama; kullanıcı açma ve denetim kaydı silme. Çakışan erişimler kampanyada işaretlenir ve gerekçesiz korunamaz.</p>
  </div>
</div>

<div class="grid-2 wide-left">
  <section class="card">
    <h2>Kurallar</h2>
    <?php if (!$rules): ?><p class="muted">Henüz kural yok.</p><?php else: ?>
    <table class="list">
      <thead><tr><th>Kural</th><th>Yetki çifti</th><th class="num">Çakışan kişi</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rules as $r): ?>
        <tr class="<?= $r['is_active'] ? '' : 'row-done' ?>">
          <td><b><?= e($r['name']) ?></b><?= $r['description'] ? '<div class="muted small">' . e($r['description']) . '</div>' : '' ?></td>
          <td class="small"><?= e($r['app_a'] . ' / ' . $r['ent_a']) ?><br>+ <?= e($r['app_b'] . ' / ' . $r['ent_b']) ?></td>
          <td class="num <?= $r['is_active'] && $r['conflict_n'] ? 'warn-text' : '' ?>"><?= (int) $r['conflict_n'] ?></td>
          <td><?php if ($canEdit): ?><form method="post" action="/sod/<?= (int) $r['id'] ?>/toggle"><?= csrf_field() ?><button class="btn btn-sm btn-ghost"><?= $r['is_active'] ? 'Kapat' : 'Aç' ?></button></form><?php else: ?><?= $r['is_active'] ? '' : '<span class="muted small">kapalı</span>' ?><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </section>

  <?php if ($canEdit): ?>
  <section class="card">
    <h2>Kural ekle</h2>
    <?php if (!$ents): ?><p class="muted">Önce sistemlerin erişim listelerini yükleyin; yetkiler oradan gelir.</p><?php else: ?>
    <form method="post" action="/sod" class="stack">
      <?= csrf_field() ?>
      <label>Kuralın adı <input name="name" maxlength="160" required placeholder="Ör. Ödeme girişi ve onayı"></label>
      <label>Birinci yetki <select name="ent_a" required><option value="">Seçin</option><?php foreach ($ents as $app => $list): ?><optgroup label="<?= e($app) ?>"><?php foreach ($list as $id => $n): ?><option value="<?= (int) $id ?>"><?= e($n) ?></option><?php endforeach; ?></optgroup><?php endforeach; ?></select></label>
      <label>İkinci yetki <select name="ent_b" required><option value="">Seçin</option><?php foreach ($ents as $app => $list): ?><optgroup label="<?= e($app) ?>"><?php foreach ($list as $id => $n): ?><option value="<?= (int) $id ?>"><?= e($n) ?></option><?php endforeach; ?></optgroup><?php endforeach; ?></select></label>
      <p class="step-help">Yetkiler farklı sistemlerden olabilir.</p>
      <label>Açıklama <input name="description" maxlength="500" placeholder="Neden birlikte olmamalı?"></label>
      <button class="btn btn-primary">Ekle</button>
    </form>
    <?php endif; ?>
  </section>
  <?php endif; ?>
</div>

<section class="card">
  <h2>Şu anki çakışmalar (<?= count($conflicts) ?>)</h2>
  <?php if (!$conflicts): ?><p class="ok-text small"><?= icon('check') ?> Etkin kurallara göre çakışma yok.</p><?php else: ?>
  <div class="table-wrap"><table class="list">
    <thead><tr><th>Kişi</th><th>Kural</th><th>Yetkiler</th></tr></thead>
    <tbody>
    <?php foreach ($conflicts as $c): ?>
      <tr><td><a href="/people/<?= (int) $c['person_id'] ?>"><?= e($c['person_name']) ?></a><div class="muted small"><?= e($c['department'] ?? '') ?></div></td>
        <td><span class="flag flag-sod"><?= e($c['rule']) ?></span></td>
        <td class="small"><?= e($c['app_a'] . ' / ' . $c['ent_a']) ?> + <?= e($c['app_b'] . ' / ' . $c['ent_b']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
