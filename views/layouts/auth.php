<?php use MediFlow\Core\Config; ?><!doctype html>
<html lang="en">
<head><?php MediFlow\Core\View::partial('head', ['pageTitle' => $pageTitle ?? '']); ?></head>
<body data-clear-offline>
<a class="skip-link" href="#main">Skip to main content</a>
<div class="auth-page">
  <section class="auth-hero" aria-hidden="true">
    <div style="display:flex;align-items:center;gap:.75rem">
      <span class="brand-mark">M</span>
      <strong style="color:#fff;font-size:1.1rem">MediFlow</strong>
    </div>
    <div>
      <p class="hero-title">Hospital operations, organised and secure.</p>
      <p>Patient records, appointments, clinical care, laboratory, pharmacy and billing — in one system that stays inside your hospital's own installation.</p>
      <ul class="hero-points">
        <li><?= icon('shield') ?> Role-based access to clinical information</li>
        <li><?= icon('database') ?> Your data stays in your own database</li>
        <li><?= icon('log') ?> Tamper-evident audit trail</li>
      </ul>
    </div>
    <div class="hero-card small">MediFlow — Developed by Web Solute Integrated Ltd</div>
  </section>
  <main class="auth-panel" id="main">
    <div class="auth-card">
      <?= $content ?>
      <?php MediFlow\Core\View::partial('legal_footer'); ?>
      <p class="powered">MediFlow v<?= e(Config::get('app.version')) ?> · Developed by <a href="<?= e(Config::get('app.vendor_url')) ?>" target="_blank" rel="noopener noreferrer">Web Solute Integrated Ltd</a></p>
    </div>
  </main>
</div>
<?php MediFlow\Core\View::partial('cookie_banner'); ?>
<script src="<?= e(asset('js/app.js')) ?>" nonce="<?= e(nonce()) ?>"></script>
</body>
</html>
