<div class="auth-brand">
  <?php if (setting('hospital.logo')): ?>
    <img src="<?= e(url('/branding/logo')) ?>" alt="<?= e(hospital_name()) ?> logo">
  <?php else: ?>
    <span class="brand-mark" aria-hidden="true">M</span>
  <?php endif; ?>
  <div>
    <strong><?= e(hospital_name()) ?></strong>
    <div class="muted small">Staff sign in — doctors, nurses, administrators</div>
  </div>
</div>
<div class="card">
  <h1 style="font-size:1.35rem">Welcome back</h1>
  <p class="muted">Sign in with your staff account.</p>
  <?php MediFlow\Core\View::partial('flash', ['flashStyle' => 'alert']); ?>
  <form method="post" action="<?= e(url('/login')) ?>" novalidate>
    <?= csrf_field() ?>
    <div style="display:grid;gap:1rem">
      <?php MediFlow\Core\View::partial('field', ['name' => 'email', 'label' => 'Email address', 'type' => 'email', 'value' => old('email'), 'required' => true, 'autocomplete' => 'username', 'attrs' => 'autofocus']); ?>
      <?php MediFlow\Core\View::partial('password', ['name' => 'password', 'label' => 'Password', 'autocomplete' => 'current-password']); ?>
    </div>
    <div class="form-actions" style="justify-content:stretch">
      <button type="submit" class="btn btn-primary" style="width:100%" data-loading="Signing in…">
        <span class="spinner" aria-hidden="true"></span><span data-label>Sign in</span>
      </button>
    </div>
  </form>
  <p class="small" style="margin-top:1rem"><a href="<?= e(url('/password/forgot')) ?>">Forgotten your password?</a></p>
  <?php if (\MediFlow\Portal\PortalAuth::enabled()): ?><p class="small muted">Not staff? <a href="<?= e(url('/portal/login')) ?>">Patient sign in</a> · <a href="<?= e(url('/')) ?>">All sign-in options</a></p><?php endif; ?>
</div>
