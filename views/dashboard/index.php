<?php
use MediFlow\Auth\Auth;
use MediFlow\Core\View;
use MediFlow\Services\AppointmentService;

$u = Auth::user();
$hour = (int) local_now()->format('G');
$labels = [
    'auth.login' => 'Signed in', 'auth.logout' => 'Signed out', 'auth.login_failed' => 'Failed sign-in', 'auth.login_throttled' => 'Sign-in throttled',
    'patient.registered' => 'Registered a patient', 'patient.viewed' => 'Opened a patient record', 'patient.updated' => 'Updated a patient',
    'appointment.booked' => 'Booked an appointment', 'appointment.status_changed' => 'Updated an appointment', 'appointment.cancelled' => 'Cancelled an appointment',
    'appointment.rescheduled' => 'Rescheduled an appointment', 'staff.created' => 'Created a staff account', 'staff.updated' => 'Updated a staff account',
    'settings.updated' => 'Updated hospital settings', 'roles.permissions_changed' => 'Changed role permissions', 'access.denied' => 'Access denied',
    'system.installed' => 'Installed MediFlow', 'system.migrated' => 'Applied database update',
];
$statusColours = [
    'Scheduled' => ['scheduled', '#3b6cf6'], 'Checked in' => ['checked_in', '#f59e0b'], 'With doctor' => ['in_progress', '#a855f7'],
    'Completed' => ['completed', '#10b981'], 'Did not attend' => ['no_show', '#ef4444'], 'Cancelled' => ['cancelled', '#94a3b8'],
];
?>
<div class="page-head">
  <div>
    <h1>Good <?= $hour < 12 ? 'morning' : ($hour < 17 ? 'afternoon' : 'evening') ?>, <?= e($u['first_name']) ?></h1>
    <p><?= e(hospital_name()) ?> · <?= e(local_now()->format('l j F Y')) ?></p>
  </div>
  <div style="display:flex;gap:.5rem;flex-wrap:wrap">
    <?php if (can('patients.create')): ?><a class="btn btn-ghost" href="<?= e(url('/patients/new')) ?>"><?= icon('plus') ?> Register patient</a><?php endif; ?>
    <?php if (can('appointments.manage')): ?><a class="btn btn-primary" href="<?= e(url('/appointments/new')) ?>"><?= icon('calendar') ?> Book appointment</a><?php endif; ?>
  </div>
</div>

<div class="grid grid-4">
  <?php if (isset($patientTotal)): ?>
    <a class="card stat" href="<?= e(url('/patients')) ?>" style="color:inherit;text-decoration:none"><span class="stat-icon"><?= icon('patients') ?></span><div><div class="stat-value"><?= number_format($patientTotal) ?></div><div class="stat-label">Registered patients</div></div></a>
  <?php endif; ?>
  <?php if (isset($todayCount)): ?>
    <a class="card stat" href="<?= e(url('/appointments')) ?>" style="color:inherit;text-decoration:none"><span class="stat-icon teal"><?= icon('calendar') ?></span><div><div class="stat-value"><?= (int) $todayCount ?></div><div class="stat-label"><?= $mine ? 'My appointments today' : "Today's appointments" ?></div></div></a>
    <a class="card stat" href="<?= e(url('/appointments', ['view' => 'week'])) ?>" style="color:inherit;text-decoration:none"><span class="stat-icon violet"><?= icon('clock') ?></span><div><div class="stat-value"><?= (int) $upcomingCount ?></div><div class="stat-label">Upcoming (next 7 days)</div></div></a>
    <div class="card stat"><span class="stat-icon"><?= icon('stethoscope') ?></span><div><div class="stat-value"><?= count($doctorsToday) ?></div><div class="stat-label">Doctors scheduled today</div></div></div>
  <?php endif; ?>
  <?php if (isset($draftConsultations)): ?>
    <a class="card stat" href="<?= e(url('/consultations', ['status' => 'draft'])) ?>" style="color:inherit;text-decoration:none"><span class="stat-icon violet"><?= icon('stethoscope') ?></span><div><div class="stat-value"><?= (int) $draftConsultations ?></div><div class="stat-label">My unsigned consultations</div></div></a>
  <?php endif; ?>
  <?php if (isset($inpatient)): ?>
    <a class="card stat" href="<?= e(url('/inpatients')) ?>" style="color:inherit;text-decoration:none"><span class="stat-icon teal"><?= icon('bed') ?></span><div><div class="stat-value"><?= (int) ($inpatient['inpatients'] ?? 0) ?></div><div class="stat-label">Inpatients · <?= (int) ($inpatient['available'] ?? 0) ?> of <?= (int) ($inpatient['beds'] ?? 0) ?> beds free</div></div></a>
  <?php endif; ?>
  <?php if (!empty($onlineUnverified)): ?>
    <a class="card stat" href="<?= e(url('/patients', ['status' => 'online_unverified'])) ?>" style="color:inherit;text-decoration:none"><span class="stat-icon rose"><?= icon('user') ?></span><div><div class="stat-value"><?= (int) $onlineUnverified ?></div><div class="stat-label">Online sign-ups to ID-check</div></div></a>
  <?php endif; ?>
  <?php if (!empty($insuranceOwed)): ?>
    <a class="card stat" href="<?= e(url('/insurance')) ?>" style="color:inherit;text-decoration:none"><span class="stat-icon violet"><?= icon('umbrella') ?></span><div><div class="stat-value"><?= e(money($insuranceOwed)) ?></div><div class="stat-label">Owed by insurers</div></div></a>
  <?php endif; ?>
  <?php if (isset($lab)): ?>
    <a class="card stat" href="<?= e(url('/lab')) ?>" style="color:inherit;text-decoration:none"><span class="stat-icon teal"><?= icon('flask') ?></span><div><div class="stat-value"><?= (int) $lab['pending'] ?></div><div class="stat-label">Open lab requests<?= $lab['urgent'] ? ' · ' . (int) $lab['urgent'] . ' urgent' : '' ?></div></div></a>
    <a class="card stat" href="<?= e(url('/lab', ['status' => 'awaiting_verification'])) ?>" style="color:inherit;text-decoration:none"><span class="stat-icon rose"><?= icon('check') ?></span><div><div class="stat-value"><?= (int) $lab['awaiting'] ?></div><div class="stat-label">Results awaiting verification</div></div></a>
  <?php endif; ?>
  <?php if (isset($billing)): ?>
    <a class="card stat" href="<?= e(url('/billing')) ?>" style="color:inherit;text-decoration:none"><span class="stat-icon teal"><?= icon('billing') ?></span><div><div class="stat-value"><?= e(money($billing['today_minor'])) ?></div><div class="stat-label">Collected today</div></div></a>
    <a class="card stat" href="<?= e(url('/billing', ['status' => 'outstanding'])) ?>" style="color:inherit;text-decoration:none"><span class="stat-icon rose"><?= icon('alert') ?></span><div><div class="stat-value"><?= e(money($billing['outstanding_minor'])) ?></div><div class="stat-label">Outstanding (<?= (int) $billing['outstanding_count'] ?> invoices)</div></div></a>
  <?php endif; ?>
  <?php if (isset($pharmacy)): ?>
    <a class="card stat" href="<?= e(url('/pharmacy')) ?>" style="color:inherit;text-decoration:none"><span class="stat-icon"><?= icon('pill') ?></span><div><div class="stat-value"><?= (int) $pharmacy['queue'] ?></div><div class="stat-label">Prescriptions to dispense</div></div></a>
    <a class="card stat" href="<?= e(url('/pharmacy/stock', ['filter' => 'low'])) ?>" style="color:inherit;text-decoration:none"><span class="stat-icon rose"><?= icon('alert') ?></span><div><div class="stat-value"><?= (int) $pharmacy['low'] ?></div><div class="stat-label">Low stock · <?= (int) $pharmacy['expired'] ?> expired batches</div></div></a>
  <?php endif; ?>
  <?php if (isset($activeStaff) && !isset($todayCount)): ?>
    <div class="card stat"><span class="stat-icon teal"><?= icon('staff') ?></span><div><div class="stat-value"><?= (int) $activeStaff ?></div><div class="stat-label">Active staff</div></div></div>
  <?php endif; ?>
  <?php if ($canAudit): ?>
    <a class="card stat" href="<?= e(url('/audit', ['action' => 'auth.login_failed'])) ?>" style="color:inherit;text-decoration:none"><span class="stat-icon rose"><?= icon('alert') ?></span><div><div class="stat-value"><?= (int) $failed24h ?></div><div class="stat-label">Failed sign-ins (24 h)</div></div></a>
  <?php endif; ?>
</div>

<?php if (isset($todayCount)): ?>
  <div class="grid grid-2" style="margin-top:1rem">
    <section class="card" aria-labelledby="h-daily">
      <div class="card-head"><h2 id="h-daily">Appointments — last 14 days</h2><span class="muted small">excl. cancelled</span></div>
      <?php View::partial('chart_bar', ['id' => 'ch-daily', 'title' => 'Appointments per day, last 14 days', 'data' => $daily, 'labelEvery' => 2]); ?>
    </section>
    <section class="card" aria-labelledby="h-today">
      <div class="card-head"><h2 id="h-today">Today's status</h2><a class="btn btn-ghost btn-sm" href="<?= e(url('/appointments')) ?>">Open day list</a></div>
      <?php
      $donut = [];
      foreach ($statusColours as $label => [$key, $colour]) {
          $donut[$label] = [(int) ($todayStatus[$key] ?? 0), $colour];
      }
      View::partial('chart_donut', ['id' => 'ch-status', 'title' => "Today's appointments by status", 'data' => $donut]);
      ?>
    </section>
  </div>

  <div class="grid grid-2" style="margin-top:1rem">
    <section class="card" aria-labelledby="h-queue">
      <div class="card-head"><h2 id="h-queue"><?= $mine ? 'My patients today' : "Today's queue" ?></h2></div>
      <?php if (!$queue): ?>
        <div class="empty"><?= icon('calendar') ?><p>No appointments today.</p></div>
      <?php else: ?>
        <ul class="list">
          <?php foreach ($queue as $a): ?>
            <li>
              <span><strong><?= e(fmt_time($a['starts_at'])) ?></strong> · <a href="<?= e(url('/appointments/' . (int) $a['id'])) ?>"><?= e($a['patient_first'] . ' ' . $a['patient_last']) ?></a>
                <span class="muted small"><?= $mine ? '' : '· Dr ' . e($a['doctor_last']) ?> · <?= e(AppointmentService::TYPES[$a['type']]) ?></span></span>
              <?php View::partial('appt_status', ['status' => $a['status']]); ?>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>
    <section class="card" aria-labelledby="h-docs">
      <div class="card-head"><h2 id="h-docs">Doctors on duty today</h2></div>
      <?php if (!$doctorsToday): ?>
        <div class="empty"><?= icon('stethoscope') ?><p>No doctor has availability set for <?= e(local_now()->format('l')) ?>.</p></div>
      <?php else: ?>
        <ul class="list">
          <?php foreach ($doctorsToday as $d): ?>
            <li><span><strong>Dr <?= e($d['first_name'] . ' ' . $d['last_name']) ?></strong><?= $d['specialization'] ? ' <span class="muted small">· ' . e($d['specialization']) . '</span>' : '' ?></span>
              <span class="muted small"><?= e(substr($d['first_start'], 0, 5)) ?>–<?= e(substr($d['last_end'], 0, 5)) ?></span></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>
  </div>
<?php endif; ?>

<?php if (isset($registrations)): ?>
  <div class="grid grid-2" style="margin-top:1rem">
    <section class="card" aria-labelledby="h-reg">
      <div class="card-head"><h2 id="h-reg">New patient registrations</h2><span class="muted small">last 6 months</span></div>
      <?php View::partial('chart_line', ['id' => 'ch-reg', 'title' => 'Patient registrations per month', 'data' => $registrations]); ?>
    </section>
    <section class="card" aria-labelledby="h-recentp">
      <div class="card-head"><h2 id="h-recentp">Recently registered</h2><a class="btn btn-ghost btn-sm" href="<?= e(url('/patients')) ?>">All patients</a></div>
      <?php if (!$recentPatients): ?>
        <div class="empty"><?= icon('patients') ?><p>No patients registered yet.</p></div>
      <?php else: ?>
        <ul class="list">
          <?php foreach ($recentPatients as $p): ?>
            <li><span><a href="<?= e(url('/patients/' . (int) $p['id'])) ?>"><strong><?= e($p['first_name'] . ' ' . $p['last_name']) ?></strong></a> <span class="mono muted small"><?= e($p['patient_no']) ?></span></span>
              <span class="muted small"><?= e(fmt_datetime($p['created_at'], false)) ?></span></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>
  </div>
<?php endif; ?>

<?php if (isset($health) || $canAudit): ?>
  <div class="grid grid-2" style="margin-top:1rem">
    <?php if (isset($health)): ?>
      <section class="card" aria-labelledby="h-setup">
        <div class="card-head"><h2 id="h-setup">Setup checklist</h2><span class="badge badge-info">v<?= e($health['version']) ?></span></div>
        <ul class="list">
          <?php
          $items = [
              ['Hospital logo uploaded', $health['logo'], '/settings', 'Upload'],
              ['Departments created', $health['departments'] > 0, '/departments', 'Add'],
              ['Doctor accounts created', $health['doctors'] > 0, '/staff/new', 'Add'],
              ['Doctor availability set', $health['schedules'] > 0, '/staff', 'Set'],
          ];
          foreach ($items as [$label, $ok, $href, $cta]): ?>
            <li><span><?= e($label) ?></span><?= $ok ? '<span class="badge badge-ok">' . icon('check') . ' Done</span>' : '<a class="btn btn-ghost btn-sm" href="' . e(url($href)) . '">' . e($cta) . '</a>' ?></li>
          <?php endforeach; ?>
          <li><span>HTTPS</span><?= $health['https'] ? '<span class="badge badge-ok">' . icon('check') . ' Secure</span>' : '<span class="badge badge-warn">' . icon('alert') . ' Not secure</span>' ?></li>
        </ul>
        <dl class="kv small" style="margin-top:1rem">
          <dt>PHP / database</dt><dd><?= e($health['php']) ?> · <?= e($health['db']) ?></dd>
          <dt>Schema</dt><dd><?= (int) $health['migrations'] ?> migrations applied</dd>
          <dt>Installation ID</dt><dd class="mono"><?= e($health['install_id']) ?></dd>
        </dl>
      </section>
    <?php endif; ?>
    <?php if ($canAudit): ?>
      <section class="card" aria-labelledby="h-recent">
        <div class="card-head"><h2 id="h-recent">Recent activity</h2><a class="btn btn-ghost btn-sm" href="<?= e(url('/audit')) ?>">Audit log</a></div>
        <?php if (!$recent): ?>
          <div class="empty"><?= icon('log') ?><p>No activity recorded yet.</p></div>
        <?php else: ?>
          <ul class="list">
            <?php foreach ($recent as $r): ?>
              <li><span><strong><?= e(trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? '')) ?: 'System') ?></strong>
                <span class="muted"> — <?= e($labels[$r['action']] ?? $r['action']) ?></span></span>
                <span class="muted small"><?= e(fmt_datetime($r['created_at'])) ?></span></li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </section>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php if (!isset($todayCount) && !isset($registrations) && !isset($health)): ?>
  <section class="card" style="margin-top:1rem">
    <h2>Your workspace</h2>
    <p class="muted">You are signed in as <?= e($u['role_name']) ?>. The modules for your role appear in the menu as they are released for this hospital.</p>
  </section>
<?php endif; ?>
