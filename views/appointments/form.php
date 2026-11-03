<?php
use MediFlow\Core\View;
use MediFlow\Services\AppointmentService;

$getPath = $appt ? '/appointments/' . (int) $appt['id'] . '/reschedule' : '/appointments/new';
$postPath = $appt ? '/appointments/' . (int) $appt['id'] . '/reschedule' : '/appointments';
$freeSlots = array_filter($slots, static fn ($s) => $s['free']);
$oldSlot = old('slot');
?>
<div class="page-head">
  <div><h1><?= e($pageTitle) ?></h1><p>Times are shown in the hospital's time zone (<?= e(hospital_tz()->getName()) ?>).</p></div>
  <a class="btn btn-ghost" href="<?= e(url($appt ? '/appointments/' . (int) $appt['id'] : '/appointments')) ?>">Cancel</a>
</div>

<section class="card" aria-labelledby="h-step1">
  <h2 id="h-step1"><span class="step-no">1</span> Patient</h2>
  <?php if ($patient): ?>
    <div style="display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap">
      <div><strong><?= e($patient['last_name'] . ', ' . $patient['first_name']) ?></strong> <span class="mono muted"><?= e($patient['patient_no']) ?></span>
        <div class="muted small"><?= e($patient['phone'] ?? 'No phone') ?><?= $patient['date_of_birth'] ? ' · ' . age_from_dob($patient['date_of_birth']) . ' yrs' : '' ?></div></div>
      <?php if (!$appt): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('/appointments/new')) ?>">Change patient</a><?php endif; ?>
    </div>
  <?php else: ?>
    <form class="filters" method="get" action="<?= e(url('/appointments/new')) ?>" role="search" aria-label="Find patient">
      <div class="field" style="flex:3 1 260px"><label for="bq">Find patient</label><input class="input" id="bq" name="q" value="<?= e($q) ?>" placeholder="Patient number, name or phone" autofocus></div>
      <div><button class="btn btn-primary" type="submit"><?= icon('search') ?> Search</button></div>
    </form>
    <?php if ($results !== null): ?>
      <?php if (!$results): ?>
        <div class="empty"><p>No active patients match “<?= e($q) ?>”.</p>
          <?php if (can('patients.create')): ?><a class="btn btn-ghost" href="<?= e(url('/patients/new')) ?>"><?= icon('plus') ?> Register new patient</a><?php endif; ?></div>
      <?php else: ?>
        <ul class="list">
          <?php foreach ($results as $r): ?>
            <li><span><strong><?= e($r['last_name'] . ', ' . $r['first_name']) ?></strong> <span class="mono muted"><?= e($r['patient_no']) ?></span>
              <span class="muted small"> · <?= e($r['phone'] ?? 'no phone') ?></span></span>
              <a class="btn btn-ghost btn-sm" href="<?= e(url('/appointments/new', ['patient' => (int) $r['id']])) ?>">Select<span class="sr-only"> <?= e($r['first_name'] . ' ' . $r['last_name']) ?></span></a></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    <?php endif; ?>
  <?php endif; ?>
</section>

<?php if ($patient): ?>
  <section class="card" style="margin-top:1rem" aria-labelledby="h-step2">
    <h2 id="h-step2"><span class="step-no">2</span> Doctor and date</h2>
    <?php if (!$doctors): ?>
      <div class="alert alert-warning"><?= icon('alert') ?><div>No active doctors exist yet. An administrator must create staff accounts with the Doctor role first.</div></div>
    <?php else: ?>
      <form class="filters" method="get" action="<?= e(url($getPath)) ?>">
        <?php if (!$appt): ?><input type="hidden" name="patient" value="<?= (int) $patient['id'] ?>"><?php endif; ?>
        <?php if (!empty($requestId)): ?><input type="hidden" name="request" value="<?= (int) $requestId ?>"><?php endif; ?>
        <div class="field" style="flex:2 1 240px"><label for="bd">Doctor</label>
          <select class="input" id="bd" name="doctor" required><option value="">Select a doctor…</option>
            <?php foreach ($doctors as $id => $n): ?><option value="<?= (int) $id ?>" <?= $doctorId === $id ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?>
          </select></div>
        <div class="field"><label for="bdate">Date</label><input class="input" type="date" id="bdate" name="date" value="<?= e($date) ?>" min="<?= e(local_now()->format('Y-m-d')) ?>" required></div>
        <div><button class="btn btn-primary" type="submit">Show available times</button></div>
      </form>
    <?php endif; ?>
  </section>

  <?php if ($doctorId): ?>
    <section class="card" style="margin-top:1rem" aria-labelledby="h-step3">
      <h2 id="h-step3"><span class="step-no">3</span> Time and details — <?= e((new DateTimeImmutable($date))->format('l j F Y')) ?></h2>
      <form method="post" action="<?= e(url($postPath)) ?>" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="patient_id" value="<?= (int) $patient['id'] ?>">
        <input type="hidden" name="doctor_id" value="<?= (int) $doctorId ?>">
        <?php if (!empty($requestId)): ?><input type="hidden" name="request_id" value="<?= (int) $requestId ?>"><?php endif; ?>
        <input type="hidden" name="date" value="<?= e($date) ?>">
        <?= field_error('time') ?>

        <?php if ($hasSchedule && $slots): ?>
          <fieldset class="slot-group">
            <legend>Available times <span class="muted small">(<?= count($freeSlots) ?> free of <?= count($slots) ?>)</span></legend>
            <?php if (!$freeSlots): ?><p class="muted">No free slots on this day. Try another date, or book outside working hours below.</p><?php endif; ?>
            <div class="slots">
              <?php foreach ($slots as $i => $s): $val = $s['time'] . '|' . $s['minutes'] . '|' . ($s['department_id'] ?? ''); ?>
                <label class="slot <?= $s['free'] ? '' : 'is-taken' ?>">
                  <input type="radio" name="slot" value="<?= e($val) ?>" <?= $s['free'] ? '' : 'disabled' ?> <?= $oldSlot === $val ? 'checked' : '' ?>>
                  <span><?= e($s['time']) ?><?= $s['free'] ? '' : '<span class="sr-only"> (unavailable)</span>' ?></span>
                </label>
              <?php endforeach; ?>
            </div>
          </fieldset>
          <details style="margin-top:1rem" <?= old('outside_hours') === '1' ? 'open' : '' ?>>
            <summary>Book outside working hours (emergency add-on)</summary>
            <div class="form-grid" style="margin-top:.75rem">
              <?php View::partial('field', ['name' => 'time', 'label' => 'Start time', 'type' => 'time', 'value' => old('time')]); ?>
              <?php View::partial('select', ['name' => 'minutes', 'label' => 'Length', 'options' => [10 => '10 min', 15 => '15 min', 20 => '20 min', 30 => '30 min', 45 => '45 min', 60 => '60 min'], 'value' => old('minutes', (string) setting('appointment.default_minutes', '15'))]); ?>
              <div class="check span-2"><input type="checkbox" id="f-outside" name="outside_hours" value="1" <?= old('outside_hours') === '1' ? 'checked' : '' ?>><label for="f-outside">Book at this time even though it is outside the doctor's working hours</label></div>
            </div>
          </details>
        <?php elseif ($hasSchedule): ?>
          <div class="alert alert-info"><?= icon('info') ?><div>The doctor has no working hours on <?= e((new DateTimeImmutable($date))->format('l')) ?>s. Choose another date, or book outside working hours.</div></div>
          <div class="form-grid">
            <?php View::partial('field', ['name' => 'time', 'label' => 'Start time', 'type' => 'time', 'value' => old('time'), 'required' => true]); ?>
            <?php View::partial('select', ['name' => 'minutes', 'label' => 'Length', 'options' => [10 => '10 min', 15 => '15 min', 20 => '20 min', 30 => '30 min', 45 => '45 min', 60 => '60 min'], 'value' => old('minutes', '15')]); ?>
            <div class="check span-2"><input type="checkbox" id="f-outside" name="outside_hours" value="1" <?= old('outside_hours') === '1' ? 'checked' : '' ?>><label for="f-outside">Book outside working hours</label></div>
          </div>
        <?php else: ?>
          <p class="muted small">This doctor has no weekly availability set, so any time can be booked (clashes are still prevented). Set availability on the staff profile to offer slots.</p>
          <div class="form-grid">
            <?php View::partial('field', ['name' => 'time', 'label' => 'Start time', 'type' => 'time', 'value' => old('time'), 'required' => true]); ?>
            <?php View::partial('select', ['name' => 'minutes', 'label' => 'Length', 'options' => [10 => '10 min', 15 => '15 min', 20 => '20 min', 30 => '30 min', 45 => '45 min', 60 => '60 min'], 'value' => old('minutes', (string) setting('appointment.default_minutes', '15'))]); ?>
          </div>
        <?php endif; ?>

        <?php if (!$appt): ?>
          <div class="form-grid" style="margin-top:1rem">
            <?php View::partial('select', ['name' => 'type', 'label' => 'Appointment type', 'options' => array_diff_key(AppointmentService::TYPES, ['walk_in' => 1]), 'value' => old('type', 'consultation'), 'required' => true]); ?>
            <?php View::partial('select', ['name' => 'department_id', 'label' => 'Department', 'options' => $departments, 'value' => old('department_id'), 'placeholder' => 'From the doctor\'s schedule']); ?>
            <?php View::partial('field', ['name' => 'reason', 'label' => 'Reason for visit (administrative)', 'value' => old('reason'), 'class' => 'span-2', 'hint' => 'Brief, e.g. "Antenatal review". Clinical details belong in the consultation record.', 'attrs' => 'maxlength="255"']); ?>
          </div>
        <?php else: ?>
          <input type="hidden" name="type" value="<?= e($appt['type']) ?>">
          <input type="hidden" name="department_id" value="<?= e((string) ($appt['department_id'] ?? '')) ?>">
        <?php endif; ?>
        <div class="form-actions">
          <button type="submit" class="btn btn-primary" data-loading="Booking…"><span class="spinner" aria-hidden="true"></span><span data-label><?= $appt ? 'Confirm new time' : 'Book appointment' ?></span></button>
        </div>
      </form>
    </section>
  <?php endif; ?>

  <?php if (!$appt && can('appointments.manage')): ?>
    <section class="card" style="margin-top:1rem" aria-labelledby="h-walkin">
      <h2 id="h-walkin">Walk-in (now)</h2>
      <p class="muted small">Registers the patient as arrived and checked in with the selected doctor at the current time.</p>
      <?php if ($doctors): ?>
        <form method="post" action="<?= e(url('/appointments')) ?>" class="filters">
          <?= csrf_field() ?>
          <input type="hidden" name="patient_id" value="<?= (int) $patient['id'] ?>">
          <input type="hidden" name="type" value="walk_in">
          <div class="field" style="flex:2 1 240px"><label for="wd">Doctor</label>
            <select class="input" id="wd" name="doctor_id" required><option value="">Select…</option>
              <?php foreach ($doctors as $id => $n): ?><option value="<?= (int) $id ?>" <?= $doctorId === $id ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?>
            </select></div>
          <div><button class="btn btn-ghost" type="submit">Check in walk-in</button></div>
        </form>
      <?php endif; ?>
    </section>
  <?php endif; ?>
<?php endif; ?>
