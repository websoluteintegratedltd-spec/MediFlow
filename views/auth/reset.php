<?php /** $valid, $token */ ?>
<div class="card">
  <h1 style="font-size:1.35rem">Choose a new password</h1>
  <?php MediFlow\Core\View::partial('flash', ['flashStyle' => 'alert']); ?>
  <?php if ($valid): ?>
    <form method="post" action="<?= e(url('/password/reset/' . rawurlencode($token))) ?>" novalidate>
      <?= csrf_field() ?>
      <div style="display:grid;gap:1rem">
        <?php MediFlow\Core\View::partial('password', ['name' => 'password', 'label' => 'New password', 'autocomplete' => 'new-password', 'meter' => true, 'hint' => 'At least 10 characters with upper- and lower-case letters and a number.']); ?>
        <?php MediFlow\Core\View::partial('password', ['name' => 'password_confirmation', 'label' => 'Repeat new password', 'autocomplete' => 'new-password']); ?>
      </div>
      <div class="form-actions" style="justify-content:stretch"><button class="btn btn-primary" style="width:100%" type="submit">Change password</button></div>
    </form>
    <p class="small muted" style="margin-top:1rem">You will be signed out on every device. If two-factor sign-in is on, you'll still need your authenticator code.</p>
  <?php else: ?>
    <p>This link has expired or was already used.</p>
    <p><a class="btn btn-ghost" href="<?= e(url('/password/forgot')) ?>">Request a new link</a></p>
  <?php endif; ?>
</div>
