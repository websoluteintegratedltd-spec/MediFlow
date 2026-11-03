<?php
use MediFlow\Core\View;
use MediFlow\Services\StaffService;

$roleOptions = [];
foreach ($roles as $r) {
    if ($r['slug'] === 'super_admin' && !$isSuper) {
        continue; // only a Super Administrator may grant this role (also enforced server-side)
    }
    $roleOptions[(int) $r['id']] = $r['name'];
}
$action = $staff ? '/staff/' . (int) $staff['id'] : '/staff';
?>
<div class="page-head">
  <div><h1><?= e($pageTitle) ?></h1><?php if (!$staff): ?><p>A temporary password is generated; the staff member must change it at first sign-in.</p><?php endif; ?></div>
  <a class="btn btn-ghost" href="<?= e(url($staff ? '/staff/' . (int) $staff['id'] : '/staff')) ?>">Cancel</a>
</div>
<form method="post" action="<?= e(url($action)) ?>" novalidate>
  <?= csrf_field() ?>
  <section class="card" aria-labelledby="h-acct">
    <h2 id="h-acct">Account</h2>
    <div class="form-grid">
      <?php View::partial('field', ['name' => 'first_name', 'label' => 'First name', 'value' => $values['first_name'], 'required' => true, 'autocomplete' => 'off']); ?>
      <?php View::partial('field', ['name' => 'last_name', 'label' => 'Last name', 'value' => $values['last_name'], 'required' => true, 'autocomplete' => 'off']); ?>
      <?php View::partial('field', ['name' => 'email', 'label' => 'Work email (sign-in)', 'type' => 'email', 'value' => $values['email'], 'required' => true, 'autocomplete' => 'off']); ?>
      <?php View::partial('field', ['name' => 'phone', 'label' => 'Phone', 'type' => 'tel', 'value' => $values['phone']]); ?>
      <?php if ($isSelf): ?>
        <input type="hidden" name="role_id" value="<?= e($values['role_id']) ?>">
        <div class="field"><span class="label">Role</span><p><?= e($staff['role_name']) ?> <span class="muted small">(you cannot change your own role)</span></p></div>
      <?php else: ?>
        <?php View::partial('select', ['name' => 'role_id', 'label' => 'Role', 'options' => $roleOptions, 'value' => $values['role_id'], 'required' => true, 'placeholder' => 'Select a role…', 'hint' => 'Determines what this person can see and do. See Roles & permissions.']); ?>
      <?php endif; ?>
      <?php View::partial('select', ['name' => 'department_id', 'label' => 'Department', 'options' => $departments, 'value' => $values['department_id'], 'placeholder' => 'No department']); ?>
    </div>
  </section>
  <section class="card" style="margin-top:1rem" aria-labelledby="h-emp">
    <h2 id="h-emp">Employment</h2>
    <div class="form-grid">
      <?php View::partial('field', ['name' => 'staff_no', 'label' => 'Staff number', 'value' => $values['staff_no'], 'hint' => $staff ? null : 'Leave blank to generate automatically.']); ?>
      <?php View::partial('field', ['name' => 'job_title', 'label' => 'Job title', 'value' => $values['job_title'], 'hint' => 'e.g. Senior Registrar, Staff Nurse']); ?>
      <?php View::partial('field', ['name' => 'specialization', 'label' => 'Specialisation', 'value' => $values['specialization'], 'hint' => 'For clinicians, e.g. Paediatrics']); ?>
      <?php View::partial('field', ['name' => 'license_no', 'label' => 'Professional licence number', 'value' => $values['license_no'], 'hint' => 'e.g. MDCN, NMCN or PCN number']); ?>
      <?php View::partial('select', ['name' => 'employment_type', 'label' => 'Employment type', 'options' => StaffService::EMPLOYMENT, 'value' => $values['employment_type'], 'required' => true]); ?>
      <?php View::partial('field', ['name' => 'date_joined', 'label' => 'Date joined', 'type' => 'date', 'value' => $values['date_joined']]); ?>
    </div>
  </section>
  <div class="form-actions">
    <button type="submit" class="btn btn-primary" data-loading="Saving…"><span class="spinner" aria-hidden="true"></span><span data-label><?= $staff ? 'Save changes' : 'Create account' ?></span></button>
  </div>
</form>
