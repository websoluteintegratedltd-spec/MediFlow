<?php
/** Compact patient identification strip for clinical screens. Var: $p (needs patient_no, first/last, sex, date_of_birth) */
use MediFlow\Services\PatientService;
$first = $p['first_name'] ?? $p['patient_first'];
$last = $p['last_name'] ?? $p['patient_last'];
$dob = $p['date_of_birth'] ?? $p['patient_dob'] ?? null;
$sex = $p['sex'] ?? $p['patient_sex'] ?? 'unknown';
$age = age_from_dob($dob);
$pid = (int) ($p['patient_id'] ?? $p['id']);
?>
<div class="patient-strip">
  <span class="avatar" aria-hidden="true"><?= e(initials($first, $last)) ?></span>
  <div>
    <strong><?= e($last) ?>, <?= e($first) ?></strong>
    <span class="muted small"> · <span class="mono"><?= e($p['patient_no']) ?></span> · <?= e(PatientService::SEX[$sex] ?? '') ?><?= $age !== null ? ' · ' . $age . ' yrs' : '' ?><?= $dob ? ' · DOB ' . e($dob) : '' ?></span>
  </div>
  <?php if (can('clinical.view')): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('/patients/' . $pid . '/clinical')) ?>" style="margin-left:auto">Clinical record</a><?php endif; ?>
</div>
