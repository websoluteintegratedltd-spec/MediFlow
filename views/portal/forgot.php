<?php /** $available: email is configured */ ?>
<div class="portal-narrow">
  <section class="card">
    <h1 style="font-size:1.35rem">Forgotten password</h1>
    <?php if ($available): ?>
      <p class="muted">Enter the email address you use to sign in. If it matches an account, we'll email you a link to choose a new password.</p>
      <form method="post" action="<?= e(url('/portal/forgot')) ?>" novalidate>
        <?= csrf_field() ?>
        <?php MediFlow\Core\View::partial('field', ['name' => 'email', 'label' => 'Email address', 'type' => 'email', 'required' => true, 'autocomplete' => 'email', 'attrs' => 'autofocus']); ?>
        <div class="form-actions" style="justify-content:stretch"><button class="btn btn-primary" style="width:100%" type="submit">Send reset link</button></div>
      </form>
      <p class="small muted">No email on your account? Ask the hospital's front desk for a new activation code.</p>
    <?php else: ?>
      <p>Online password reset isn't available at this hospital. Please ask the front desk for a new activation code — bring photo ID.</p>
    <?php endif; ?>
    <p class="small" style="margin-top:1rem"><a href="<?= e(url('/portal/login')) ?>">Back to sign in</a></p>
  </section>
</div>
