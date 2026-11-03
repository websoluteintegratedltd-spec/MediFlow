<div class="auth-brand">
  <?php if (setting('hospital.logo')): ?>
    <img src="<?= e(url('/branding/logo')) ?>" alt="<?= e(hospital_name()) ?> logo">
  <?php else: ?>
    <span class="brand-mark" aria-hidden="true">M</span>
  <?php endif; ?>
  <div>
    <strong><?= e(hospital_name()) ?></strong>
    <div class="muted small">Staff sign in</div>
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
  <p class="small muted" style="margin-top:1rem">Forgotten your password? Ask your hospital administrator to reset it.</p>
</div>
