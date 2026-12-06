<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title ?? 'Teyit') ?> · <?= e(setting('org_name')) ?></title>
<link rel="stylesheet" href="/static/print.css">
<link rel="icon" href="/static/favicon.svg" type="image/svg+xml">
<script src="/static/app.js" defer></script>
</head>
<body>
<div class="toolbar no-print">
  <a href="<?= e($back ?? '/') ?>">← Geri</a>
  <button type="button" data-print>Yazdır / PDF</button>
</div>
<?= $content ?>
</body>
</html>
