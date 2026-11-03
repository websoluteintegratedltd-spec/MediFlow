<?php /** Public, sign-in-free pages (legal pages, cookie settings, unsubscribe). */ ?><!doctype html>
<html lang="en">
<head><?php MediFlow\Core\View::partial('head', ['pageTitle' => $pageTitle ?? '']); ?></head>
<body class="public-page">
<a class="skip-link" href="#main">Skip to main content</a>
<header class="portal-top">
  <a class="portal-brand" href="<?= e(url('/')) ?>">
    <?php if (setting('hospital.logo')): ?><img src="<?= e(url('/branding/logo')) ?>" alt=""><?php else: ?><span class="brand-mark" aria-hidden="true">M</span><?php endif; ?>
    <div><strong><?= e(hospital_name()) ?></strong><span>MediFlow</span></div>
  </a>
  <div class="topbar-actions">
    <button type="button" class="icon-btn" data-theme-toggle aria-pressed="false" aria-label="Toggle dark theme"><span data-icon-moon><?= icon('moon') ?></span><span data-icon-sun hidden><?= icon('sun') ?></span></button>
  </div>
</header>
<main class="public-main" id="main" tabindex="-1">
  <?php MediFlow\Core\View::partial('flash', ['flashStyle' => 'alert']); ?>
  <?= $content ?>
</main>
<footer class="app-footer" style="text-align:center">
  <?php MediFlow\Core\View::partial('legal_footer'); ?>
  <?= e(hospital_name()) ?> · Powered by MediFlow (Web Solute Integrated Ltd)
</footer>
<?php MediFlow\Core\View::partial('cookie_banner'); ?>
<script src="<?= e(asset('js/app.js')) ?>" nonce="<?= e(nonce()) ?>"></script>
</body>
</html>
