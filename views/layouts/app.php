<?php
use MediFlow\Auth\Auth;
use MediFlow\Core\Config;
use MediFlow\Core\Request;

$user = Auth::user();
$path = Request::current()->path;
$hasLogo = (bool) setting('hospital.logo');

// Only modules that exist AND that this user may open are listed. Server-side checks still guard every route.
$nav = [
    'Overview' => [
        ['/dashboard', 'Dashboard', 'dashboard', 'dashboard.view'],
    ],
    'Patient care' => [
        ['/patients', 'Patients', 'patients', 'patients.view'],
        ['/appointments', 'Appointments', 'calendar', 'appointments.view'],
        ['/appointments/requests', 'Portal requests', 'clock', 'appointments.manage'],
        ['/consultations', 'My consultations', 'stethoscope', 'clinical.write'],
        ['/inpatients', 'Inpatients', 'bed', 'inpatient.view'],
        ['/records', 'Records', 'file', 'records.view'],
        ['/lab', 'Laboratory', 'flask', 'lab.view'],
        ['/pharmacy', 'Pharmacy', 'pill', 'pharmacy.view'],
    ],
    'Finance' => [
        ['/billing', 'Billing', 'billing', 'billing.view'],
        ['/insurance', 'Insurance / HMO', 'umbrella', 'insurance.manage'],
        ['/reports', 'Reports', 'chart', 'reports.view'],
    ],
    'Administration' => [
        ['/staff', 'Staff', 'staff', 'staff.view'],
        ['/departments', 'Departments', 'building', 'departments.manage'],
        ['/inpatients/wards', 'Wards and beds', 'bed', 'wards.manage'],
        ['/lab/tests', 'Lab test catalogue', 'flask', 'lab.catalogue'],
        ['/settings', 'Hospital settings', 'settings', 'settings.manage'],
        ['/settings/email', 'Email', 'mail', 'settings.manage'],
        ['/pharmacy/stock', 'Medicines & stock', 'pill', 'inventory.manage'],
        ['/settings/payments', 'Payment settings', 'key', 'super_admin'],
        ['/system/licence', 'Licence', 'shield', 'updates.manage'],
        ['/system/updates', 'Software updates', 'refresh', 'updates.manage'],
        ['/system/backups', 'Backups', 'database', 'backups.manage'],
        ['/roles', 'Roles & permissions', 'shield', 'roles.manage,staff.manage'],
        ['/audit', 'Audit log', 'log', 'audit.view'],
        ['/privacy', 'Data protection', 'shield', 'privacy.manage'],
        ['/privacy/requests', 'Information requests', 'shield', 'privacy.manage'],
    ],
];
$allowed = static function (string $perms) use ($user): bool {
    if ($perms === 'super_admin') { // pages restricted to the role itself (e.g. payment gateway secret keys)
        return ($user['role_slug'] ?? '') === 'super_admin';
    }
    foreach (explode(',', $perms) as $p) {
        if (can($p)) {
            return true;
        }
    }
    return false;
};
// The most specific matching item is the current page (so /lab/tests highlights the catalogue, not /lab).
$currentNav = '';
foreach ($nav as $items) {
    foreach ($items as [$href]) {
        if (($path === $href || str_starts_with($path, $href . '/')) && strlen($href) > strlen($currentNav)) {
            $currentNav = $href;
        }
    }
}
?><!doctype html>
<html lang="en">
<head><?php MediFlow\Core\View::partial('head', ['pageTitle' => $pageTitle ?? '']); ?></head>
<body>
<a class="skip-link" href="#main">Skip to main content</a>
<div class="shell">
  <aside class="sidebar" id="sidebar" aria-label="Main navigation">
    <div class="brand">
      <?php if ($hasLogo): ?>
        <img class="brand-logo" src="<?= e(url('/branding/logo')) ?>" alt="">
      <?php else: ?>
        <span class="brand-mark" aria-hidden="true">M</span>
      <?php endif; ?>
      <div class="brand-text">
        <span class="brand-name"><?= e(hospital_name()) ?></span>
        <span class="brand-sub">MediFlow HMS</span>
      </div>
    </div>
    <nav class="nav">
      <?php foreach ($nav as $section => $items):
          $visible = array_filter($items, static fn ($i) => $allowed($i[3]));
          if (!$visible) { continue; } ?>
        <div class="nav-label"><?= e($section) ?></div>
        <?php foreach ($visible as [$href, $label, $ic]): ?>
          <a href="<?= e(url($href)) ?>" title="<?= e($label) ?>" <?= $href === $currentNav ? 'aria-current="page"' : '' ?>>
            <?= icon($ic) ?><span><?= e($label) ?></span>
          </a>
        <?php endforeach; ?>
      <?php endforeach; ?>
      <div class="nav-label">Account</div>
      <a href="<?= e(url('/account')) ?>" title="My account" <?= str_starts_with($path, '/account') ? 'aria-current="page"' : '' ?>><?= icon('user') ?><span>My account</span></a>
    </nav>
    <div class="sidebar-foot">
      MediFlow v<?= e(Config::get('app.version')) ?><br>
      Developed by <a href="<?= e(Config::get('app.vendor_url')) ?>" target="_blank" rel="noopener noreferrer">Web Solute Integrated Ltd</a>
    </div>
  </aside>
  <div class="sidebar-backdrop" aria-hidden="true"></div>

  <div class="main">
    <header class="topbar">
      <button type="button" class="icon-btn" data-sidebar-toggle aria-controls="sidebar" aria-expanded="true" aria-label="Toggle navigation"><?= icon('menu') ?></button>
      <div class="topbar-title"><?= e($pageTitle ?? '') ?></div>
      <div class="topbar-actions">
        <button type="button" class="icon-btn" data-theme-toggle aria-pressed="false" aria-label="Toggle dark theme">
          <span data-icon-moon><?= icon('moon') ?></span><span data-icon-sun hidden><?= icon('sun') ?></span>
        </button>
        <a class="user-chip" href="<?= e(url('/account')) ?>">
          <span class="avatar" aria-hidden="true"><?= e(initials($user['first_name'], $user['last_name'])) ?></span>
          <span class="user-meta"><strong><?= e($user['first_name'] . ' ' . $user['last_name']) ?></strong><span><?= e($user['role_name']) ?></span></span>
        </a>
        <form method="post" action="<?= e(url('/logout')) ?>" data-offline-logout>
          <?= csrf_field() ?>
          <button type="submit" class="icon-btn" aria-label="Sign out" title="Sign out"><?= icon('logout') ?></button>
        </form>
      </div>
    </header>

    <main class="content" id="main" tabindex="-1">
      <?php if (can('updates.manage')):
          // Licence notices are shown only to the people who can act on them, and never block anything.
          $lic = \MediFlow\Licensing\LicenceService::status();
          if (in_array($lic['state'], ['expiring', 'grace', 'expired', 'suspended', 'invalid'], true) && !str_starts_with($path, '/system/licence')): ?>
            <div class="alert <?= in_array($lic['state'], ['expired', 'suspended', 'invalid'], true) ? 'alert-error' : 'alert-warning' ?>"><?= icon('shield') ?><div><strong>Licence: <?= e($lic['label']) ?>.</strong> <?= e($lic['message']) ?> <a href="<?= e(url('/system/licence')) ?>">Licence details</a></div></div>
          <?php endif;
      endif; ?>
      <?= $content ?>
    </main>
    <footer class="app-footer">
      <?php MediFlow\Core\View::partial('legal_footer'); ?>
      MediFlow — Developed by Web Solute Integrated Ltd · <?= e(hospital_name()) ?>
    </footer>
  </div>
</div>

<?php MediFlow\Core\View::partial('flash', ['flashStyle' => 'toast']); ?>
<dialog class="confirm" id="confirm-dialog" aria-labelledby="confirm-title">
  <form method="dialog">
    <h2 id="confirm-title">Please confirm</h2>
    <p data-confirm-text></p>
    <div class="form-actions">
      <button class="btn btn-ghost" value="cancel">Cancel</button>
      <button class="btn btn-primary" value="ok">Confirm</button>
    </div>
  </form>
</dialog>
<?php MediFlow\Core\View::partial('cookie_banner'); ?>
<script src="<?= e(asset('js/app.js')) ?>" nonce="<?= e(nonce()) ?>"></script>
</body>
</html>
<?php if (can('records.manage') && (string) setting('records.offline_drafts', '1') === '1'): // offline save-in-draft for the records department ?>
<script src="<?= e(asset('js/records-offline.js')) ?>" nonce="<?= e(nonce()) ?>" data-user="<?= (int) $user['id'] ?>" data-base="<?= e(Request::basePath()) ?>"></script>
<?php endif; ?>
