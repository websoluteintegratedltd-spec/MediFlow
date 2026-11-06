<?php /** $available: email is configured */ ?>
<div class="card">
  <h1 style="font-size:1.35rem">Forgotten password</h1>
  <?php if ($available): ?>
    <p class="muted">Enter the email address of your staff account. If it matches an active account, we'll email you a link to choose a new password.</p>
    <form method="post" action="<?= e(url('/password/forgot')) ?>" novalidate>
      <?= csrf_field() ?>
      <?php MediFlow\Core\View::partial('field', ['name' => 'email', 'label' => 'Email address', 'type' => 'email', 'required' => true, 'autocomplete' => 'username', 'attrs' => 'autofocus']); ?>
      <div class="form-actions" style="justify-content:stretch"><button class="btn btn-primary" style="width:100%" type="submit">Send reset link</button></div>
    </form>
  <?php else: ?>
    <p>This hospital has not set up email, so passwords can't be reset online. Ask your hospital administrator to reset your password; you'll get a temporary password to change when you sign in.</p>
  <?php endif; ?>
  <p class="small" style="margin-top:1rem"><a href="<?= e(url('/login')) ?>">Back to staff sign in</a></p>
</div>
