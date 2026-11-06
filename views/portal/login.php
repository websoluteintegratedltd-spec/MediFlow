<?php use MediFlow\Core\View; ?>
<div class="portal-narrow">
  <section class="card">
    <h1 style="font-size:1.35rem">Sign in to your patient portal</h1>
    <p class="muted">See your appointments, test results, medicines and bills.</p>
    <form method="post" action="<?= e(url('/portal/login')) ?>" novalidate>
      <?= csrf_field() ?>
      <div style="display:grid;gap:1rem">
        <?php View::partial('field', ['name' => 'identifier', 'label' => 'Email or patient number', 'value' => old('identifier'), 'required' => true, 'hint' => 'Your account email, or the number on your hospital card (e.g. MF-000123)', 'attrs' => 'autocomplete="username" spellcheck="false" autofocus']); ?>
        <?php View::partial('password', ['name' => 'password', 'label' => 'Password', 'autocomplete' => 'current-password']); ?>
      </div>
      <div class="form-actions" style="justify-content:stretch"><button class="btn btn-primary" style="width:100%" type="submit" data-loading="Signing in…"><span class="spinner" aria-hidden="true"></span><span data-label>Sign in</span></button></div>
    </form>
    <?php if (\MediFlow\Core\Session::get('_unverified_email')): ?>
      <form method="post" action="<?= e(url('/portal/verify/resend')) ?>" style="margin-top:.75rem"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit">Send a new confirmation link</button></form>
    <?php endif; ?>
    <p class="small" style="margin-top:1rem"><a href="<?= e(url('/portal/forgot')) ?>">Forgotten your password?</a></p>
    <?php if (\MediFlow\Portal\PatientAccounts::signupEnabled()): ?><p class="small">New patient? <a href="<?= e(url('/portal/signup')) ?>">Create an account</a></p><?php endif; ?>
    <p class="small">Given an activation code by the hospital? <a href="<?= e(url('/portal/activate')) ?>">Activate your account</a></p>
  </section>
  <p class="small muted" style="text-align:center;margin-top:1rem">Hospital staff? <a href="<?= e(url('/login')) ?>">Staff sign in</a></p>
</div>
