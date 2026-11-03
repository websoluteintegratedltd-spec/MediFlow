<?php use MediFlow\Core\View; use MediFlow\Services\PatientService; ?>
<h1 class="portal-h1">My details</h1>
<div class="grid grid-2">
  <section class="card">
    <h2>Details held by the hospital</h2>
    <dl class="kv">
      <dt>Name</dt><dd><?= e(trim($me['first_name'] . ' ' . ($me['middle_name'] ?? '') . ' ' . $me['last_name'])) ?></dd>
      <dt>Patient number</dt><dd class="mono"><?= e($me['patient_no']) ?></dd>
      <dt>Sex</dt><dd><?= e(PatientService::SEX[$me['sex']]) ?></dd>
      <dt>Date of birth</dt><dd><?= e($me['date_of_birth'] ?? '—') ?></dd>
      <dt>Phone</dt><dd><?= e($me['phone'] ?? '—') ?></dd>
      <dt>Email</dt><dd><?= e($me['email'] ?? '—') ?></dd>
      <dt>Address</dt><dd><?= e(implode(', ', array_filter([$me['address'], $me['city'], $me['state']]))) ?: '—' ?></dd>
    </dl>
    <p class="small" style="margin-top:1rem">Something wrong? <a href="<?= e(url('/portal/requests')) ?>">Ask for a correction</a>.</p>
  </section>
  <section class="card">
    <h2>Change password</h2>
    <form method="post" action="<?= e(url('/portal/password')) ?>" novalidate>
      <?= csrf_field() ?>
      <div style="display:grid;gap:1rem">
        <?php View::partial('password', ['name' => 'current_password', 'label' => 'Current password', 'autocomplete' => 'current-password']); ?>
        <?php View::partial('password', ['name' => 'password', 'label' => 'New password', 'autocomplete' => 'new-password', 'meter' => true]); ?>
        <?php View::partial('password', ['name' => 'password_confirmation', 'label' => 'Confirm new password', 'autocomplete' => 'new-password']); ?>
      </div>
      <div class="form-actions"><button class="btn btn-primary" type="submit">Change password</button></div>
    </form>
  </section>
</div>
