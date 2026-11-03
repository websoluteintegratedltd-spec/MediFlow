<?php use MediFlow\Core\View; ?>
<div class="portal-narrow">
  <section class="card">
    <h1 style="font-size:1.35rem">Sign in to your patient portal</h1>
    <p class="muted">See your appointments, test results, medicines and bills.</p>
    <form method="post" action="<?= e(url('/portal/login')) ?>" novalidate>
      <?= csrf_field() ?>
      <div style="display:grid;gap:1rem">
        <?php View::partial('field', ['name' => 'patient_no', 'label' => 'Patient number', 'value' => old('patient_no'), 'required' => true, 'hint' => 'Printed on your hospital card, e.g. MF-000123', 'attrs' => 'autocomplete="username" autocapitalize="characters" spellcheck="false"']); ?>
        <?php View::partial('password', ['name' => 'password', 'label' => 'Password', 'autocomplete' => 'current-password']); ?>
      </div>
      <div class="form-actions" style="justify-content:stretch"><button class="btn btn-primary" style="width:100%" type="submit" data-loading="Signing in…"><span class="spinner" aria-hidden="true"></span><span data-label>Sign in</span></button></div>
    </form>
    <p class="small" style="margin-top:1rem">First time? <a href="<?= e(url('/portal/activate')) ?>">Activate your account</a> with the code the hospital gave you.</p>
    <p class="small muted">Forgotten your password? Ask the hospital's front desk for a new activation code.</p>
  </section>
  <p class="small muted" style="text-align:center;margin-top:1rem">Staff? <a href="<?= e(url('/login')) ?>">Staff sign in</a></p>
</div>
