<?php use MediFlow\Core\View; /** $p, $beds, $doctors, $departments, $consultationId */
$byWard = [];
foreach ($beds as $b) {
    $byWard[$b['ward_name'] . ($b['gender'] !== 'mixed' ? ' (' . $b['gender'] . ' only)' : '') . ($b['daily_rate_minor'] ? ' — ' . money($b['daily_rate_minor']) . '/night' : '')][(int) $b['id']] = $b['label'];
} ?>
<div class="page-head"><div><h1>Admit patient</h1></div><a class="btn btn-ghost" href="<?= e(url('/patients/' . (int) $p['id'])) ?>">Cancel</a></div>
<?php View::partial('patient_strip', ['p' => $p]); ?>
<?php if (!$beds): ?>
  <div class="alert alert-warning" role="status"><?= icon('alert') ?><div>No beds are available. Free a bed on the <a href="<?= e(url('/inpatients')) ?>">ward board</a><?= can('wards.manage') ? ' or <a href="' . e(url('/inpatients/wards')) . '">add beds</a>' : '' ?>.</div></div>
<?php else: ?>
<section class="card" style="margin-top:1rem">
  <form method="post" action="<?= e(url('/patients/' . (int) $p['id'] . '/admit')) ?>" novalidate>
    <?= csrf_field() ?>
    <?php if ($consultationId): ?><input type="hidden" name="consultation_id" value="<?= (int) $consultationId ?>"><?php endif; ?>
    <div class="form-grid">
      <div class="field"><label for="f-bed_id">Ward and bed <span class="req" aria-hidden="true">*</span></label>
        <select class="input" id="f-bed_id" name="bed_id" required<?= aria_err('bed_id') ?>><option value="">Choose a bed…</option>
          <?php foreach ($byWard as $ward => $list): ?><optgroup label="<?= e($ward) ?>"><?php foreach ($list as $bid => $label): ?><option value="<?= $bid ?>" <?= old('bed_id') === (string) $bid ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></optgroup><?php endforeach; ?>
        </select><?= field_error('bed_id') ?></div>
      <?php View::partial('select', ['name' => 'doctor_id', 'label' => 'Admitting doctor', 'required' => true, 'placeholder' => 'Choose…', 'options' => $doctors,
          'value' => old('doctor_id', \MediFlow\Auth\Auth::user()['role_slug'] === 'doctor' ? (string) \MediFlow\Auth\Auth::id() : '')]); ?>
      <?php View::partial('select', ['name' => 'department_id', 'label' => 'Department', 'placeholder' => '—', 'options' => $departments, 'value' => old('department_id')]); ?>
      <?php View::partial('field', ['name' => 'expected_discharge', 'label' => 'Expected discharge', 'type' => 'date', 'value' => old('expected_discharge')]); ?>
      <div class="field span-2"><label for="f-reason">Reason for admission <span class="req" aria-hidden="true">*</span></label><input class="input" id="f-reason" name="reason" maxlength="255" required value="<?= e(old('reason')) ?>"<?= aria_err('reason') ?>><?= field_error('reason') ?></div>
      <div class="field span-2"><label for="f-pd">Provisional diagnosis</label><input class="input" id="f-pd" name="provisional_diagnosis" maxlength="255" value="<?= e(old('provisional_diagnosis')) ?>"></div>
      <div class="field span-2"><label for="f-go">Single-sex ward override (only if needed)</label><input class="input" id="f-go" name="gender_override" maxlength="255" value="<?= e(old('gender_override')) ?>" placeholder="Clinical reason for placing this patient on a ward for the other sex"></div>
    </div>
    <div class="form-actions"><button class="btn btn-primary" type="submit"><?= icon('bed') ?> Admit</button></div>
  </form>
</section>
<?php endif; ?>
