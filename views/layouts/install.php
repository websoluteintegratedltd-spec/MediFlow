<?php
use MediFlow\Core\Config;

$steps = ['System check', 'Database', 'Hospital', 'Administrator', 'Review', 'Done'];
$step = $step ?? 1;
?><!doctype html>
<html lang="en">
<head><?php MediFlow\Core\View::partial('head', ['pageTitle' => ($pageTitle ?? 'Install') . ' — Installation']); ?></head>
<body>
<div class="install-wrap">
  <header class="install-head">
    <span class="brand-mark" aria-hidden="true">M</span>
    <div>
      <strong style="font-size:1.15rem">MediFlow installation</strong>
      <div class="muted small">Version <?= e(Config::get('app.version')) ?> · Developed by Web Solute Integrated Ltd</div>
    </div>
  </header>
  <nav aria-label="Installation progress">
    <ol class="steps">
      <?php foreach ($steps as $i => $label): $n = $i + 1; ?>
        <li class="<?= $n < $step ? 'done' : '' ?>" <?= $n === $step ? 'aria-current="step"' : '' ?>><?= e($label) ?><?= $n < $step ? '<span class="sr-only"> (completed)</span>' : '' ?></li>
      <?php endforeach; ?>
    </ol>
  </nav>
  <main id="main">
    <?php MediFlow\Core\View::partial('flash', ['flashStyle' => 'alert']); ?>
    <?= $content ?>
  </main>
  <p class="powered">Need help? <a href="<?= e(Config::get('app.vendor_url')) ?>" target="_blank" rel="noopener noreferrer">websolute.com.ng</a> · <?= e(Config::get('app.vendor_email')) ?> · <?= e(Config::get('app.vendor_phone')) ?></p>
</div>
<script src="<?= e(asset('js/app.js')) ?>" nonce="<?= e(nonce()) ?>"></script>
</body>
</html>
