<?php use MediFlow\Core\View; ?>
<div class="portal-narrow">
  <section class="card">
    <h1 style="font-size:1.35rem">Activate your account</h1>
    <p class="muted">Enter the details from the activation slip the hospital gave you, then choose a password. The code works once and expires after 72 hours.</p>
    <form method="post" action="<?= e(url('/portal/activate')) ?>" novalidate>
      <?= csrf_field() ?>
      <div style="display:grid;gap:1rem">
        <?php View::partial('field', ['name' => 'patient_no', 'label' => 'Patient number', 'value' => old('patient_no'), 'required' => true, 'attrs' => 'autocomplete="username" autocapitalize="characters" spellcheck="false"']); ?>
        <?php View::partial('field', ['name' => 'code', 'label' => 'Activation code', 'required' => true, 'hint' => 'Format XXXX-XXXX-XX', 'attrs' => 'autocomplete="one-time-code" autocapitalize="characters" spellcheck="false" maxlength="14"']); ?>
        <?php View::partial('field', ['name' => 'date_of_birth', 'label' => 'Date of birth', 'type' => 'date', 'value' => old('date_of_birth'), 'hint' => 'As recorded by the hospital. Leave blank only if the hospital has no date of birth for you.', 'attrs' => 'autocomplete="bday"']); ?>
        <?php View::partial('password', ['name' => 'password', 'label' => 'Choose a password', 'autocomplete' => 'new-password', 'meter' => true, 'hint' => 'At least 10 characters with upper- and lower-case letters and a number.']); ?>
        <?php View::partial('password', ['name' => 'password_confirmation', 'label' => 'Confirm password', 'autocomplete' => 'new-password']); ?>
      </div>
      <div class="form-actions" style="justify-content:stretch"><button class="btn btn-primary" style="width:100%" type="submit">Activate and sign in</button></div>
    </form>
    <p class="small" style="margin-top:1rem"><a href="<?= e(url('/portal/login')) ?>">Back to sign in</a></p>
  </section>
</div>
