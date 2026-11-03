<div class="card">
  <h1 style="font-size:1.3rem">Super Administrator account</h1>
  <p class="muted">This person will have full control of the installation: staff accounts, roles, settings, backups and updates. Use a personal work email — not a shared one.</p>
  <form method="post" action="<?= e(url('/install/admin')) ?>" novalidate>
    <?= csrf_field() ?>
    <div class="form-grid">
      <?php MediFlow\Core\View::partial('field', ['name' => 'first_name', 'label' => 'First name', 'value' => old('first_name', $admin['first_name'] ?? ''), 'required' => true, 'autocomplete' => 'given-name']); ?>
      <?php MediFlow\Core\View::partial('field', ['name' => 'last_name', 'label' => 'Last name', 'value' => old('last_name', $admin['last_name'] ?? ''), 'required' => true, 'autocomplete' => 'family-name']); ?>
      <?php MediFlow\Core\View::partial('field', ['name' => 'email', 'label' => 'Email address', 'type' => 'email', 'value' => old('email', $admin['email'] ?? ''), 'required' => true, 'autocomplete' => 'email', 'class' => 'span-2']); ?>
      <?php MediFlow\Core\View::partial('password', ['name' => 'password', 'label' => 'Password', 'autocomplete' => 'new-password', 'meter' => true, 'hint' => 'At least 10 characters with upper- and lower-case letters and a number. Must not contain your name or the hospital name.']); ?>
      <?php MediFlow\Core\View::partial('password', ['name' => 'password_confirmation', 'label' => 'Confirm password', 'autocomplete' => 'new-password']); ?>
    </div>
    <div class="form-actions">
      <a class="btn btn-ghost" href="<?= e(url('/install/hospital')) ?>">Back</a>
      <button type="submit" class="btn btn-primary">Continue</button>
    </div>
  </form>
</div>
