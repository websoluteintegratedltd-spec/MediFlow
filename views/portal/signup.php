<?php use MediFlow\Core\View; /** $verify: an email confirmation will be required */ ?>
<div class="portal-narrow">
  <section class="card">
    <h1 style="font-size:1.35rem">Create your patient account</h1>
    <p class="muted">For new and existing patients of <?= e(hospital_name()) ?>. It takes a minute.</p>
    <div class="alert alert-info" role="note"><?= icon('info') ?><div>
      This creates a <strong>new</strong> patient record with the details you enter. If you have been treated here before, the front desk will
      confirm your identity on your next visit and connect this account to your existing records. Please bring photo ID.
    </div></div>
    <form method="post" action="<?= e(url('/portal/signup')) ?>" novalidate>
      <?= csrf_field() ?>
      <div class="hp-field" aria-hidden="true"><label for="f-website">Leave this empty</label><input id="f-website" name="website" tabindex="-1" autocomplete="off"></div>
      <div class="form-grid">
        <?php View::partial('field', ['name' => 'first_name', 'label' => 'First name', 'value' => old('first_name'), 'required' => true, 'autocomplete' => 'given-name', 'attrs' => 'maxlength="80"']); ?>
        <?php View::partial('field', ['name' => 'last_name', 'label' => 'Last name', 'value' => old('last_name'), 'required' => true, 'autocomplete' => 'family-name', 'attrs' => 'maxlength="80"']); ?>
        <?php View::partial('select', ['name' => 'sex', 'label' => 'Sex', 'value' => old('sex'), 'required' => true, 'placeholder' => 'Select…', 'options' => \MediFlow\Services\PatientService::SEX]); ?>
        <?php View::partial('field', ['name' => 'date_of_birth', 'label' => 'Date of birth', 'type' => 'date', 'value' => old('date_of_birth'), 'required' => true, 'autocomplete' => 'bday', 'attrs' => 'max="' . e(local_now()->format('Y-m-d')) . '"']); ?>
        <?php View::partial('field', ['name' => 'phone', 'label' => 'Mobile phone', 'type' => 'tel', 'value' => old('phone'), 'required' => true, 'autocomplete' => 'tel']); ?>
        <?php View::partial('field', ['name' => 'email', 'label' => 'Email (you will sign in with this)', 'type' => 'email', 'value' => old('email'), 'required' => true, 'autocomplete' => 'email']); ?>
        <?php View::partial('password', ['name' => 'password', 'label' => 'Password', 'autocomplete' => 'new-password', 'meter' => true, 'hint' => 'At least 10 characters with upper- and lower-case letters and a number.']); ?>
        <?php View::partial('password', ['name' => 'password_confirmation', 'label' => 'Repeat password', 'autocomplete' => 'new-password']); ?>
      </div>
      <div class="check" style="margin-top:1rem"><input type="checkbox" id="f-agree" name="agree" value="1" <?= old('agree') === '1' ? 'checked' : '' ?><?= aria_err('agree') ?>>
        <label for="f-agree">These are my own details (or I am the parent/guardian registering a child), and I have read how the hospital uses personal information<?php
          $pub = \MediFlow\Privacy\LegalPages::published();
          if (isset($pub['privacy'])): ?> in the <a href="<?= e(url('/legal/privacy')) ?>" target="_blank" rel="noopener">privacy policy</a><?php endif; ?>.</label></div>
      <?= field_error('agree') ?>
      <div class="form-actions" style="justify-content:stretch"><button class="btn btn-primary" style="width:100%" type="submit" data-loading="Creating account…"><span class="spinner" aria-hidden="true"></span><span data-label>Create account</span></button></div>
    </form>
    <?php if ($verify): ?><p class="small muted">We'll email you a link to confirm your address before you can sign in.</p><?php endif; ?>
    <p class="small" style="margin-top:1rem">Already have an account? <a href="<?= e(url('/portal/login')) ?>">Sign in</a></p>
  </section>
</div>
