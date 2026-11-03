<?php
/** Vital signs entry form. Vars: $patientId, $consultationId (optional) */
use MediFlow\Clinical\ClinicalService;
$L = ClinicalService::VITAL_LIMITS;
$fields = [
    'temperature_c' => ['0.1', 'e.g. 36.8'], 'pulse_bpm' => ['1', 'bpm'], 'resp_rate' => ['1', '/min'],
    'bp_systolic' => ['1', 'mmHg'], 'bp_diastolic' => ['1', 'mmHg'], 'spo2' => ['1', '%'],
    'weight_kg' => ['0.01', 'kg'], 'height_cm' => ['0.1', 'cm'], 'blood_glucose' => ['0.1', 'mmol/L'], 'pain_score' => ['1', '0–10'],
];
?>
<form method="post" action="<?= e(url('/patients/' . (int) $patientId . '/vitals')) ?>" novalidate>
  <?= csrf_field() ?>
  <?php if (!empty($consultationId)): ?><input type="hidden" name="consultation_id" value="<?= (int) $consultationId ?>"><?php endif; ?>
  <?= field_error('vitals') ?>
  <div class="vitals-grid">
    <?php foreach ($fields as $k => [$step, $ph]): ?>
      <div class="field">
        <label for="v-<?= $k ?>"><?= e($L[$k][2]) ?></label>
        <input class="input" type="number" inputmode="decimal" id="v-<?= $k ?>" name="<?= $k ?>" step="<?= $step ?>" min="<?= $L[$k][0] ?>" max="<?= $L[$k][1] ?>" placeholder="<?= e($ph) ?>" value="<?= e(old($k)) ?>">
      </div>
    <?php endforeach; ?>
    <div class="field"><label for="v-date">Measured on</label><input class="input" type="date" id="v-date" name="recorded_at_date" value="<?= e(old('recorded_at_date', local_now()->format('Y-m-d'))) ?>" max="<?= e(local_now()->format('Y-m-d')) ?>"></div>
    <div class="field"><label for="v-time">At</label><input class="input" type="time" id="v-time" name="recorded_at_time" value="<?= e(old('recorded_at_time', local_now()->format('H:i'))) ?>"></div>
    <div class="field span-2"><label for="v-notes">Comment</label><input class="input" id="v-notes" name="notes" maxlength="255" value="<?= e(old('notes')) ?>" placeholder="e.g. taken after rest, left arm"></div>
  </div>
  <p class="hint">Leave blank anything not measured. BMI is calculated from weight and the latest height.</p>
  <div class="form-actions"><button class="btn btn-primary" type="submit">Save vital signs</button></div>
</form>
