<?php /** Entry hub. $portal: patient portal enabled; $signup: online registration enabled. */ ?>
<div class="auth-brand">
  <?php if (setting('hospital.logo')): ?>
    <img src="<?= e(url('/branding/logo')) ?>" alt="<?= e(hospital_name()) ?> logo">
  <?php else: ?>
    <span class="brand-mark" aria-hidden="true">M</span>
  <?php endif; ?>
  <div>
    <strong><?= e(hospital_name()) ?></strong>
    <div class="muted small">Welcome</div>
  </div>
</div>
<?php MediFlow\Core\View::partial('flash', ['flashStyle' => 'alert']); ?>
<h1 style="font-size:1.35rem;margin-bottom:.25rem">How would you like to sign in?</h1>
<p class="muted" style="margin-top:0">Choose the option that describes you.</p>

<div class="choice-list">
  <?php if ($portal): ?>
    <section class="choice-card" aria-labelledby="h-patients">
      <span class="choice-icon" aria-hidden="true"><?= icon('user') ?></span>
      <div class="choice-body">
        <h2 id="h-patients">Patients</h2>
        <p>See your appointments, test results, medicines and bills, and request appointments.</p>
        <div class="choice-actions">
          <a class="btn btn-primary" href="<?= e(url('/portal/login')) ?>">Patient sign in</a>
          <?php if ($signup): ?><a class="btn btn-ghost" href="<?= e(url('/portal/signup')) ?>">Create an account</a><?php endif; ?>
        </div>
        <p class="small muted">Given an activation code by the hospital? <a href="<?= e(url('/portal/activate')) ?>">Activate your account</a>.</p>
      </div>
    </section>
  <?php endif; ?>
  <section class="choice-card" aria-labelledby="h-staff">
    <span class="choice-icon" aria-hidden="true"><?= icon('stethoscope') ?></span>
    <div class="choice-body">
      <h2 id="h-staff">Hospital staff</h2>
      <p>Doctors, nurses, laboratory, pharmacy, front desk, accounts, administrators and super administrators.</p>
      <div class="choice-actions">
        <a class="btn <?= $portal ? 'btn-ghost' : 'btn-primary' ?>" href="<?= e(url('/login')) ?>">Staff sign in</a>
      </div>
      <p class="small muted">Staff accounts are created by the hospital administrator.</p>
    </div>
  </section>
</div>
<p class="small muted" style="margin-top:1rem">In an emergency, go to the nearest emergency department or call the hospital<?= setting('hospital.phone') ? ' on ' . e(setting('hospital.phone')) : '' ?>.</p>
