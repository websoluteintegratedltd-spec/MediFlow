<!doctype html>
<html lang="en" data-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e(($pageTitle ?? 'Document') . ' · ' . hospital_name()) ?></title>
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="print-page">
<main class="print-doc">
  <p class="no-print"><button type="button" class="btn btn-primary btn-sm" data-print>Print</button></p>
  <?= $content ?>
  <footer class="print-footer small">Printed <?= e(local_now()->format('d M Y, H:i')) ?> · Confidential medical information · MediFlow — Developed by Web Solute Integrated Ltd</footer>
</main>
<script nonce="<?= e(nonce()) ?>">document.querySelector('[data-print]').addEventListener('click', function () { window.print(); });</script>
</body>
</html>
