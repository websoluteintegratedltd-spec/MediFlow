<div class="page-head"><div><h1>Change password</h1><p><?= $forced ? 'Your administrator requires you to set a new password before continuing.' : 'Changing your password signs you out on all other devices.' ?></p></div></div>
<section class="card" style="max-width:640px">
  <form method="post" action="<?= e(url('/account/password')) ?>" novalidate>
    <?= csrf_field() ?>
    <div style="display:grid;gap:1rem">
      <?php MediFlow\Core\View::partial('password', ['name' => 'current_password', 'label' => 'Current password', 'autocomplete' => 'current-password']); ?>
      <?php MediFlow\Core\View::partial('password', ['name' => 'password', 'label' => 'New password', 'autocomplete' => 'new-password', 'meter' => true, 'hint' => 'At least 10 characters with upper- and lower-case letters and a number.']); ?>
      <?php MediFlow\Core\View::partial('password', ['name' => 'password_confirmation', 'label' => 'Confirm new password', 'autocomplete' => 'new-password']); ?>
    </div>
    <div class="form-actions">
      <?php if (!$forced): ?><a class="btn btn-ghost" href="<?= e(url('/account')) ?>">Cancel</a><?php endif; ?>
      <button type="submit" class="btn btn-primary">Update password</button>
    </div>
  </form>
</section>
