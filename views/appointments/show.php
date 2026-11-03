<?php
use MediFlow\Core\View;
use MediFlow\Services\AppointmentService;
use MediFlow\Services\PatientService;

$canManage = can('appointments.manage');
$start = utc_to_local($a['starts_at']);
?>
<div class="page-head">
  <div>
    <h1><?= e($start->format('l j F Y, H:i')) ?>–<?= e(fmt_time($a['ends_at'])) ?></h1>
    <p><span class="mono"><?= e($a['ref']) ?></span> · <?php View::partial('appt_status', ['status' => $a['status']]); ?></p>
  </div>
  <div style="display:flex;gap:.5rem;flex-wrap:wrap">
    <a class="btn btn-ghost" href="<?= e(url('/appointments', ['date' => $start->format('Y-m-d')])) ?>">Day list</a>
    <?php if ($canManage && $a['status'] === 'scheduled'): ?><a class="btn btn-ghost" href="<?= e(url('/appointments/' . (int) $a['id'] . '/reschedule')) ?>"><?= icon('clock') ?> Reschedule</a><?php endif; ?>
    <?php if (!empty($consultationId) && can('clinical.view')): ?>
      <a class="btn btn-primary" href="<?= e(url('/consultations/' . (int) $consultationId)) ?>"><?= icon('stethoscope') ?> Open consultation</a>
    <?php elseif (can('clinical.write') && in_array($a['status'], ['checked_in', 'in_progress'], true)): ?>
      <form method="post" action="<?= e(url('/appointments/' . (int) $a['id'] . '/consultation')) ?>"><?= csrf_field() ?><button class="btn btn-primary" type="submit"><?= icon('stethoscope') ?> Start consultation</button></form>
    <?php endif; ?>
  </div>
</div>

<div class="grid grid-2">
  <section class="card" aria-labelledby="h-pt">
    <h2 id="h-pt">Patient</h2>
    <dl class="kv">
      <dt>Name</dt><dd><?php if (can('patients.view')): ?><a href="<?= e(url('/patients/' . (int) $a['patient_id'])) ?>"><?= e($a['patient_first'] . ' ' . $a['patient_last']) ?></a><?php else: ?><?= e($a['patient_first'] . ' ' . $a['patient_last']) ?><?php endif; ?></dd>
      <dt>Patient no.</dt><dd class="mono"><?= e($a['patient_no']) ?></dd>
      <dt>Sex / age</dt><dd><?= e(PatientService::SEX[$a['patient_sex']] ?? '') ?><?= $a['patient_dob'] ? ' · ' . age_from_dob($a['patient_dob']) . ' yrs' : '' ?></dd>
      <dt>Phone</dt><dd><?= e($a['patient_phone'] ?? '—') ?></dd>
    </dl>
  </section>
  <section class="card" aria-labelledby="h-ap">
    <h2 id="h-ap">Appointment</h2>
    <dl class="kv">
      <dt>Doctor</dt><dd>Dr <?= e($a['doctor_first'] . ' ' . $a['doctor_last']) ?></dd>
      <dt>Department</dt><dd><?= e($a['department_name'] ?? '—') ?></dd>
      <dt>Type</dt><dd><?= e(AppointmentService::TYPES[$a['type']]) ?></dd>
      <dt>Reason</dt><dd><?= e($a['reason'] ?? '—') ?></dd>
      <?php if ($a['checked_in_at']): ?><dt>Checked in</dt><dd><?= e(fmt_datetime($a['checked_in_at'])) ?></dd><?php endif; ?>
      <?php if ($a['completed_at']): ?><dt>Completed</dt><dd><?= e(fmt_datetime($a['completed_at'])) ?></dd><?php endif; ?>
      <?php if ($a['status'] === 'cancelled'): ?><dt>Cancelled</dt><dd><?= e(fmt_datetime($a['cancelled_at'])) ?> — <?= e($a['cancel_reason']) ?></dd><?php endif; ?>
      <?php if ($a['rescheduled_count']): ?><dt>Rescheduled</dt><dd><?= (int) $a['rescheduled_count'] ?> time(s)</dd><?php endif; ?>
      <dt>Booked</dt><dd><?= e(fmt_datetime($a['created_at'])) ?></dd>
    </dl>
  </section>
</div>

<?php if ($canManage && (isset(AppointmentService::TRANSITIONS[$a['status']]) || in_array($a['status'], AppointmentService::CANCELLABLE, true))): ?>
  <section class="card" style="margin-top:1rem" aria-labelledby="h-act">
    <h2 id="h-act">Update status</h2>
    <div class="form-actions" style="justify-content:flex-start">
      <?php foreach (AppointmentService::TRANSITIONS[$a['status']] ?? [] as $to => $label): ?>
        <form method="post" action="<?= e(url('/appointments/' . (int) $a['id'] . '/status')) ?>" <?= $to === 'no_show' ? 'data-confirm="Mark this patient as did not attend?"' : '' ?>>
          <?= csrf_field() ?><input type="hidden" name="status" value="<?= e($to) ?>">
          <button class="btn <?= $to === 'no_show' ? 'btn-ghost' : 'btn-primary' ?>" type="submit"><?= e($label) ?></button>
        </form>
      <?php endforeach; ?>
    </div>
    <?php if (in_array($a['status'], AppointmentService::CANCELLABLE, true)): ?>
      <form method="post" action="<?= e(url('/appointments/' . (int) $a['id'] . '/cancel')) ?>" style="margin-top:1rem" data-confirm="Cancel this appointment?">
        <?= csrf_field() ?>
        <div class="form-grid">
          <?php View::partial('field', ['name' => 'cancel_reason', 'label' => 'Cancellation reason', 'required' => true, 'class' => 'span-2', 'hint' => 'e.g. Patient requested, doctor unavailable', 'attrs' => 'maxlength="255"']); ?>
        </div>
        <div class="form-actions" style="justify-content:flex-start"><button class="btn btn-ghost" type="submit">Cancel appointment</button></div>
      </form>
    <?php endif; ?>
  </section>
<?php endif; ?>
