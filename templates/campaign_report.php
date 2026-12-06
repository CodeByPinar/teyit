<?php
use Teyit\Teyit;
$closed = $c['status'] === 'closed';
$itemRow = static function (array $it, bool $withComment = true): string {
    return '<tr><td>' . e($it['person_name'] ?? 'Sahipsiz') . '<div class="small">' . e($it['department'] ?? '') . '</div></td>'
        . '<td>' . e($it['app_name']) . '<div class="small">' . e($it['account_name']) . '</div></td>'
        . '<td>' . e($it['entitlement_name']) . '</td>'
        . '<td class="small">' . e(implode(', ', array_map(static fn ($f) => Teyit::FLAGS[$f][0], set_list($it['flags'])))) . '</td>'
        . '<td class="small">' . e($it['decided_by_name'] ?? $it['reviewer_name'] ?? '—') . ($it['decided_at'] ? '<br>' . e(fmt_date($it['decided_at'])) : '') . '</td>'
        . ($withComment ? '<td class="small">' . e($it['comment'] ?? '') . '</td>' : '')
        . '</tr>';
};
?>
<article class="doc">
  <?php if (!$closed): ?><div class="watermark">TASLAK</div><?php endif; ?>
  <header class="doc-head">
    <div>
      <p class="doc-org"><?= e(setting('org_name')) ?></p>
      <h1>Erişim Gözden Geçirme Raporu</h1>
      <p class="doc-sub"><?= e($c['name']) ?> · <?= e(implode(', ', array_column($c['apps'], 'name'))) ?></p>
    </div>
    <table class="doc-meta">
      <tr><th>Kampanya</th><td><?= e($c['code']) ?></td></tr>
      <tr><th>Durum</th><td><?= e(Teyit::CAMPAIGN_STATUSES[$c['status']]) ?></td></tr>
      <tr><th>Açılış</th><td><?= e(fmt_date($c['opened_at'], true)) ?></td></tr>
      <tr><th>Son gün</th><td><?= e(fmt_date($c['due_on'])) ?></td></tr>
      <tr><th>Kapanış</th><td><?= $c['closed_at'] ? e(fmt_date($c['closed_at'], true)) : '—' ?></td></tr>
      <tr><th>Rapor tarihi</th><td><?= e(date('d.m.Y H:i')) ?></td></tr>
    </table>
  </header>

  <h2>Kapsam ve yöntem</h2>
  <p class="small">Kapsam: <?= e(Teyit::SCOPES[$c['scope']]) ?>. Gözden geçiren: <?= e(Teyit::REVIEWER_MODES[$c['reviewer_mode']]) ?>; yöneticisi olmayan ya da sahipsiz hesaplar sistem sahibine verildi. Kimse kendi erişimini gözden geçirmedi (veritabanı kuralı).
    Erişim listesi kampanya açıldığı an kopyalandı; bu rapordaki kayıtlar o anın görüntüsüdür. Riskli işaretli erişimler (ayrılan kişi, sahipsiz hesap, görev ayrılığı, ayrıcalıklı, kullanılmayan) yalnızca yazılı gerekçeyle korunabildi.
    "Kaldırılsın" kararları, sistemin sonraki erişim listesinde ilgili erişim görülmediğinde "doğrulandı" sayılır.<?= $c['note'] ? ' Not: ' . e($c['note']) : '' ?></p>

  <h2>Özet</h2>
  <table class="grid kpi-grid">
    <tr><th>Erişim</th><th>Kalsın</th><th>Kaldırılsın</th><th>Karar verilmedi</th><th>Kaldırma doğrulandı</th><th>Kaldırma bildirildi</th><th>Kaldırılmayı bekliyor</th><th>Riskli işaretli</th></tr>
    <tr><td class="num"><?= $s['total'] ?></td><td class="num"><?= $s['keep_n'] ?></td><td class="num"><?= $s['revoke_n'] ?></td><td class="num<?= $s['pending'] ? ' bad' : '' ?>"><?= $s['pending'] ?></td>
      <td class="num ok"><?= $s['rem_verified'] ?></td><td class="num"><?= $s['rem_manual'] ?></td><td class="num<?= $s['rem_open'] ? ' bad' : '' ?>"><?= $s['rem_open'] ?></td><td class="num"><?= $s['risky'] ?></td></tr>
  </table>

  <h2>Sistem bazında</h2>
  <table class="grid">
    <thead><tr><th>Sistem</th><th class="num">Erişim</th><th class="num">Kalsın</th><th class="num">Kaldırılsın</th><th class="num">Karar yok</th><th class="num">Doğrulandı</th></tr></thead>
    <tbody>
    <?php foreach ($by_app as $a): ?>
      <tr><td><?= e($a['app_name']) ?></td><td class="num"><?= (int) $a['n'] ?></td><td class="num"><?= (int) $a['keep_n'] ?></td><td class="num"><?= (int) $a['revoke_n'] ?></td><td class="num"><?= (int) $a['pending_n'] ?></td><td class="num"><?= (int) $a['verified_n'] ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>

  <h2>Gözden geçirenler</h2>
  <table class="grid">
    <thead><tr><th>Gözden geçiren</th><th class="num">Erişim</th><th class="num">Karar verilen</th><th class="num">Kaldırılsın</th></tr></thead>
    <tbody>
    <?php foreach ($reviewers as $r): ?>
      <tr><td><?= e($r['name'] ?? 'Atanmamış') ?></td><td class="num"><?= (int) $r['total'] ?></td><td class="num"><?= (int) $r['done'] ?></td><td class="num"><?= (int) $r['revoke_n'] ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>

  <h2>Kaldırılmasına karar verilen erişimler (<?= count($revoked) ?>)</h2>
  <table class="grid">
    <thead><tr><th>Kişi</th><th>Sistem / hesap</th><th>Yetki</th><th>İşaretler</th><th>Karar veren</th><th>Kaldırma</th></tr></thead>
    <tbody>
    <?php foreach ($revoked as $it): ?>
      <tr><td><?= e($it['person_name'] ?? 'Sahipsiz') ?><div class="small"><?= e($it['department'] ?? '') ?></div></td>
        <td><?= e($it['app_name']) ?><div class="small"><?= e($it['account_name']) ?></div></td><td><?= e($it['entitlement_name']) ?></td>
        <td class="small"><?= e(implode(', ', array_map(static fn ($f) => Teyit::FLAGS[$f][0], set_list($it['flags'])))) ?></td>
        <td class="small"><?= e($it['decided_by_name'] ?? '—') ?><br><?= e(fmt_date($it['decided_at'])) ?></td>
        <td class="small<?= $it['remediation'] === 'verified' ? ' ok' : ($it['remediation'] === 'open' ? ' bad' : '') ?>"><?= e(Teyit::REMEDIATION[$it['remediation']]) ?><?= $it['remediated_at'] ? '<br>' . e(fmt_date($it['remediated_at'])) : '' ?><?= $it['remediation_note'] ? '<br>' . e($it['remediation_note']) : '' ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$revoked): ?><tr><td colspan="6">Yok.</td></tr><?php endif; ?>
    </tbody>
  </table>

  <h2>Gerekçeyle korunan riskli erişimler (<?= count($risky_kept) ?>)</h2>
  <table class="grid">
    <thead><tr><th>Kişi</th><th>Sistem / hesap</th><th>Yetki</th><th>İşaretler</th><th>Karar veren</th><th>Gerekçe</th></tr></thead>
    <tbody>
    <?php foreach ($risky_kept as $it): ?><?= $itemRow($it) ?><?php endforeach; ?>
    <?php if (!$risky_kept): ?><tr><td colspan="6">Yok.</td></tr><?php endif; ?>
    </tbody>
  </table>

  <?php if ($pending): ?>
  <h2>Karar verilmeyen erişimler (<?= count($pending) ?>)</h2>
  <table class="grid">
    <thead><tr><th>Kişi</th><th>Sistem / hesap</th><th>Yetki</th><th>İşaretler</th><th>Gözden geçiren</th></tr></thead>
    <tbody><?php foreach ($pending as $it): ?><?= $itemRow($it, false) ?><?php endforeach; ?></tbody>
  </table>
  <?php endif; ?>

  <div class="sign"><div>Hazırlayan</div><div>Bilgi güvenliği sorumlusu</div><div>Onaylayan</div></div>
  <p class="doc-foot small">Teyit <?= e(TEYIT_VERSION) ?> tarafından üretildi. Tüm kalemler ve kararlar <?= e($c['code']) ?>-kalemler.csv dosyasında; kararların kim tarafından ne zaman verildiği denetim izinde kayıtlıdır.</p>
</article>
