<?php
use MediFlow\Core\View;
use MediFlow\Services\PatientService;
$action = $patient ? '/patients/' . (int) $patient['id'] : '/patients';
?>
<div class="page-head">
  <div><h1><?= e($pageTitle) ?></h1><p><?= $patient ? e($patient['patient_no']) : 'A unique patient number is assigned automatically.' ?> Only collect what the hospital needs.</p></div>
  <a class="btn btn-ghost" href="<?= e(url($patient ? '/patients/' . (int) $patient['id'] : '/patients')) ?>">Cancel</a>
</div>

<?php if ($dupes): ?>
  <section class="card" style="border-color:var(--warn);margin-bottom:1rem" aria-labelledby="h-dupes">
    <h2 id="h-dupes"><?= icon('alert') ?> Is this patient already registered?</h2>
    <p class="muted">These existing records have the same name and date of birth, or the same phone number. Duplicate records split a patient's history — open the existing record if it is the same person.</p>
    <ul class="list">
      <?php foreach ($dupes as $d): ?>
        <li>
          <span><strong><?= e($d['last_name'] . ', ' . $d['first_name']) ?></strong> <span class="mono muted"><?= e($d['patient_no']) ?></span>
            <span class="muted small"> · DOB <?= e($d['date_of_birth'] ?? '—') ?> · <?= e($d['phone'] ?? 'no phone') ?> · <?= e($d['status']) ?></span></span>
          <a class="btn btn-ghost btn-sm" href="<?= e(url('/patients/' . (int) $d['id'])) ?>">Open record</a>
        </li>
      <?php endforeach; ?>
    </ul>
  </section>
<?php endif; ?>

<form method="post" action="<?= e(url($action)) ?>" novalidate>
  <?= csrf_field() ?>
  <section class="card" aria-labelledby="h-demo">
    <h2 id="h-demo">Personal details</h2>
    <div class="form-grid">
      <?php View::partial('field', ['name' => 'first_name', 'label' => 'First name', 'value' => $values['first_name'], 'required' => true, 'autocomplete' => 'off']); ?>
      <?php View::partial('field', ['name' => 'middle_name', 'label' => 'Middle name', 'value' => $values['middle_name'], 'autocomplete' => 'off']); ?>
      <?php View::partial('field', ['name' => 'last_name', 'label' => 'Surname', 'value' => $values['last_name'], 'required' => true, 'autocomplete' => 'off']); ?>
      <?php View::partial('select', ['name' => 'sex', 'label' => 'Sex', 'options' => PatientService::SEX, 'value' => $values['sex'], 'required' => true, 'placeholder' => 'Select…']); ?>
      <div class="field">
        <?php View::partial('field', ['name' => 'date_of_birth', 'label' => 'Date of birth', 'type' => 'date', 'value' => $values['date_of_birth'], 'attrs' => 'max="' . e(local_now()->format('Y-m-d')) . '"']); ?>
        <div class="check" style="margin-top:.4rem">
          <input type="checkbox" id="f-dob_estimated" name="dob_estimated" value="1" <?= $values['dob_estimated'] ? 'checked' : '' ?>>
          <label for="f-dob_estimated" class="small">Date is estimated (exact date unknown)</label>
        </div>
      </div>
    </div>
  </section>

  <section class="card" style="margin-top:1rem" aria-labelledby="h-contact">
    <h2 id="h-contact">Contact</h2>
    <div class="form-grid">
      <?php View::partial('field', ['name' => 'phone', 'label' => 'Phone', 'type' => 'tel', 'value' => $values['phone'], 'autocomplete' => 'off']); ?>
      <?php View::partial('field', ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'value' => $values['email'], 'autocomplete' => 'off', 'hint' => 'Optional. Needed later for patient-portal access.']); ?>
      <?php View::partial('field', ['name' => 'address', 'label' => 'Address', 'value' => $values['address'], 'class' => 'span-2', 'autocomplete' => 'off']); ?>
      <?php View::partial('field', ['name' => 'city', 'label' => 'Town / city', 'value' => $values['city'], 'autocomplete' => 'off']); ?>
      <?php View::partial('field', ['name' => 'state', 'label' => 'State', 'value' => $values['state'], 'autocomplete' => 'off']); ?>
    </div>
  </section>

  <div class="grid grid-2" style="margin-top:1rem">
    <section class="card" aria-labelledby="h-nok">
      <h2 id="h-nok">Next of kin</h2>
      <div class="form-grid">
        <?php View::partial('field', ['name' => 'nok_name', 'label' => 'Full name', 'value' => $values['nok_name'], 'class' => 'span-2', 'autocomplete' => 'off']); ?>
        <?php View::partial('field', ['name' => 'nok_relationship', 'label' => 'Relationship', 'value' => $values['nok_relationship'], 'hint' => 'e.g. Spouse, Parent']); ?>
        <?php View::partial('field', ['name' => 'nok_phone', 'label' => 'Phone', 'type' => 'tel', 'value' => $values['nok_phone'], 'autocomplete' => 'off']); ?>
      </div>
    </section>
    <section class="card" aria-labelledby="h-em">
      <h2 id="h-em">Emergency contact</h2>
      <p class="muted small" style="margin-top:-.25rem">Leave blank if the same as next of kin.</p>
      <div class="form-grid">
        <?php View::partial('field', ['name' => 'em_name', 'label' => 'Full name', 'value' => $values['em_name'], 'class' => 'span-2', 'autocomplete' => 'off']); ?>
        <?php View::partial('field', ['name' => 'em_relationship', 'label' => 'Relationship', 'value' => $values['em_relationship']]); ?>
        <?php View::partial('field', ['name' => 'em_phone', 'label' => 'Phone', 'type' => 'tel', 'value' => $values['em_phone'], 'autocomplete' => 'off']); ?>
      </div>
    </section>
  </div>

  <div class="form-actions">
    <?php if ($dupes): ?>
      <div class="check" style="margin-right:auto;align-items:center">
        <input type="checkbox" id="confirm_new" name="confirm_new" value="1">
        <label for="confirm_new">I have checked — this is a different person</label>
      </div>
    <?php endif; ?>
    <button type="submit" class="btn btn-primary" data-loading="Saving…"><span class="spinner" aria-hidden="true"></span><span data-label><?= $patient ? 'Save changes' : 'Register patient' ?></span></button>
  </div>
</form>
