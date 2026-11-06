<?php
use MediFlow\Core\Request;
$path = Request::current()->path;
$nav = [
    '/portal/home' => ['Home', 'dashboard'], '/portal/appointments' => ['Appointments', 'calendar'], '/portal/results' => ['Results', 'flask'],
    '/portal/prescriptions' => ['Medicines', 'pill'], '/portal/bills' => ['Bills', 'billing'], '/portal/documents' => ['Documents', 'file'], '/portal/profile' => ['My details', 'user'],
];
if (setting('portal.show_prescriptions', '1') !== '1') {
    unset($nav['/portal/prescriptions']);
}
?><!doctype html>
<html lang="en">
<head><?php MediFlow\Core\View::partial('head', ['pageTitle' => ($pageTitle ?? 'Patient portal') . ' — Patient portal']); ?></head>
<body class="portal">
<a class="skip-link" href="#main">Skip to main content</a>
<header class="portal-top">
  <div class="portal-brand">
    <?php if (setting('hospital.logo')): ?><img src="<?= e(url('/branding/logo')) ?>" alt=""><?php else: ?><span class="brand-mark" aria-hidden="true">M</span><?php endif; ?>
    <div><strong><?= e(hospital_name()) ?></strong><span>Patient portal</span></div>
  </div>
  <div class="topbar-actions">
    <button type="button" class="icon-btn" data-theme-toggle aria-pressed="false" aria-label="Toggle dark theme"><span data-icon-moon><?= icon('moon') ?></span><span data-icon-sun hidden><?= icon('sun') ?></span></button>
    <?php if (!empty($me)): ?>
      <a class="icon-btn notif-btn" href="<?= e(url('/portal/notifications')) ?>" aria-label="Notifications<?= $unread ? ' (' . (int) $unread . ' unread)' : '' ?>"><?= icon('info') ?><?php if ($unread): ?><span class="notif-dot" aria-hidden="true"><?= (int) $unread ?></span><?php endif; ?></a>
      <form method="post" action="<?= e(url('/portal/logout')) ?>"><?= csrf_field() ?><button class="icon-btn" type="submit" aria-label="Sign out" title="Sign out"><?= icon('logout') ?></button></form>
    <?php endif; ?>
  </div>
</header>
<?php if (!empty($me)): ?>
  <nav class="portal-nav" aria-label="Portal">
    <?php foreach ($nav as $href => [$label, $ic]): ?>
      <a href="<?= e(url($href)) ?>" <?= ($path === $href || str_starts_with($path, $href . '/')) ? 'aria-current="page"' : '' ?>><?= icon($ic) ?><span><?= e($label) ?></span></a>
    <?php endforeach; ?>
  </nav>
<?php endif; ?>
<main class="portal-main" id="main" tabindex="-1">
  <?php MediFlow\Core\View::partial('flash', ['flashStyle' => 'alert']); ?>
  <?= $content ?>
</main>
<footer class="app-footer" style="text-align:center">
  <?php MediFlow\Core\View::partial('legal_footer'); ?>
  <?= e(hospital_name()) ?><?= setting('hospital.phone') ? ' · ' . e(setting('hospital.phone')) : '' ?> · Powered by MediFlow (Web Solute Integrated Ltd)<br>
  <span class="small">In an emergency, go to the nearest emergency department or call the hospital. Do not use this portal for urgent medical needs.</span>
</footer>
<?php MediFlow\Core\View::partial('cookie_banner'); ?>
<script src="<?= e(asset('js/app.js')) ?>" nonce="<?= e(nonce()) ?>"></script>
</body>
</html>
