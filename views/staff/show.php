<?php
use MediFlow\Core\View;
use MediFlow\Repositories\ScheduleRepository;
use MediFlow\Services\StaffService;

$s = $staff;
$statusBadge = ['active' => 'badge-ok', 'inactive' => 'badge-muted', 'suspended' => 'badge-err'];
?>
<div class="page-head">
  <div>
    <h1><?= e($s['first_name'] . ' ' . $s['last_name']) ?></h1>
    <p><?= e($s['role_name']) ?><?= $s['department_name'] ? ' · ' . e($s['department_name']) : '' ?> · <span class="badge <?= $statusBadge[$s['status']] ?>"><?= e(ucfirst($s['status'])) ?></span></p>
  </div>
  <div style="display:flex;gap:.5rem;flex-wrap:wrap">
    <a class="btn btn-ghost" href="<?= e(url('/staff')) ?>">All staff</a>
    <?php if ($canManage): ?><a class="btn btn-primary" href="<?= e(url('/staff/' . (int) $s['id'] . '/edit')) ?>"><?= icon('edit') ?> Edit</a><?php endif; ?>
  </div>
</div>

<?php if ($credential): ?>
  <div class="alert alert-warning" role="alert">
    <?= icon('key') ?>
    <div>
      <strong>Temporary password (shown once):</strong>
      <code style="font-size:1.05rem;user-select:all"><?= e($credential['password']) ?></code><br>
      Give it to <?= e($s['first_name']) ?> in person or by phone — not by email or chat. They must choose a new password when they first sign in with <strong><?= e($s['email']) ?></strong>.
    </div>
  </div>
<?php endif; ?>

<div class="grid grid-2">
  <section class="card" aria-labelledby="h-det">
    <h2 id="h-det">Details</h2>
    <dl class="kv">
      <dt>Staff number</dt><dd class="mono"><?= e($s['staff_no'] ?? '—') ?></dd>
      <dt>Email</dt><dd><?= e($s['email']) ?></dd>
      <dt>Phone</dt><dd><?= e($s['phone'] ?? '—') ?></dd>
      <dt>Job title</dt><dd><?= e($s['job_title'] ?? '—') ?></dd>
      <dt>Specialisation</dt><dd><?= e($s['specialization'] ?? '—') ?></dd>
      <dt>Licence no.</dt><dd><?= e($s['license_no'] ?? '—') ?></dd>
      <dt>Employment</dt><dd><?= e(StaffService::EMPLOYMENT[$s['employment_type'] ?? ''] ?? '—') ?></dd>
      <dt>Date joined</dt><dd><?= $s['date_joined'] ? e((new DateTimeImmutable($s['date_joined']))->format((string) setting('locale.date_format', 'd M Y'))) : '—' ?></dd>
      <dt>Last sign-in</dt><dd><?= e(fmt_datetime($s['last_login_at'])) ?></dd>
      <dt>Account created</dt><dd><?= e(fmt_datetime($s['created_at'])) ?></dd>
    </dl>
  </section>

  <?php if ($canManage && !$isSelf): ?>
    <section class="card" aria-labelledby="h-access">
      <h2 id="h-access">Access</h2>
      <p class="muted small">Deactivating or suspending signs the person out everywhere immediately. Their records and history are kept.</p>
      <div class="form-actions" style="justify-content:flex-start">
        <?php if ($s['status'] === 'active'): ?>
          <form method="post" action="<?= e(url('/staff/' . (int) $s['id'] . '/status')) ?>" data-confirm="Deactivate <?= e($s['first_name'] . ' ' . $s['last_name']) ?>? They will be signed out and unable to sign in.">
            <?= csrf_field() ?><input type="hidden" name="status" value="inactive">
            <button class="btn btn-ghost" type="submit">Deactivate</button>
          </form>
          <form method="post" action="<?= e(url('/staff/' . (int) $s['id'] . '/status')) ?>" data-confirm="Suspend <?= e($s['first_name'] . ' ' . $s['last_name']) ?>? Use this while a security or disciplinary matter is investigated.">
            <?= csrf_field() ?><input type="hidden" name="status" value="suspended">
            <button class="btn btn-ghost" type="submit">Suspend</button>
          </form>
        <?php else: ?>
          <form method="post" action="<?= e(url('/staff/' . (int) $s['id'] . '/status')) ?>" data-confirm="Reactivate this account?">
            <?= csrf_field() ?><input type="hidden" name="status" value="active">
            <button class="btn btn-primary" type="submit">Reactivate</button>
          </form>
        <?php endif; ?>
        <form method="post" action="<?= e(url('/staff/' . (int) $s['id'] . '/reset-password')) ?>" data-confirm="Generate a new temporary password for <?= e($s['first_name']) ?>? Their current password stops working and they are signed out.">
          <?= csrf_field() ?>
          <button class="btn btn-ghost" type="submit"><?= icon('key') ?> Reset password</button>
        </form>
        <?php if (!empty($s['mfa_enabled_at'])): ?>
          <form method="post" action="<?= e(url('/staff/' . (int) $s['id'] . '/mfa/reset')) ?>" data-confirm="Reset two-factor sign-in for <?= e($s['first_name']) ?>? Only do this after confirming their identity (e.g. a lost phone). They will be signed out everywhere.">
            <?= csrf_field() ?>
            <button class="btn btn-ghost" type="submit"><?= icon('shield') ?> Reset two-factor</button>
          </form>
        <?php endif; ?>
      </div>
    </section>
  <?php endif; ?>
</div>

<section class="card" style="margin-top:1rem" id="schedule" aria-labelledby="h-sched">
  <div class="card-head"><h2 id="h-sched"><?= icon('clock') ?> Weekly availability</h2></div>
  <p class="muted small">Used to offer appointment slots<?= $s['role_slug'] === 'doctor' ? '' : ' (bookable appointments are offered for doctors)' ?>. Times are in the hospital's time zone (<?= e(hospital_tz()->getName()) ?>).</p>
  <?php if (!$schedule): ?>
    <div class="empty"><?= icon('calendar') ?><p>No availability set.</p></div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th scope="col">Day</th><th scope="col">From</th><th scope="col">To</th><th scope="col">Slot</th><th scope="col">Department</th><?php if ($canManage): ?><th scope="col"><span class="sr-only">Actions</span></th><?php endif; ?></tr></thead>
        <tbody>
          <?php foreach ($schedule as $b): ?>
            <tr>
              <td><?= e(ScheduleRepository::DAYS[(int) $b['weekday']]) ?></td>
              <td><?= e(substr($b['start_time'], 0, 5)) ?></td>
              <td><?= e(substr($b['end_time'], 0, 5)) ?></td>
              <td><?= (int) $b['slot_minutes'] ?> min</td>
              <td><?= e($b['department_name'] ?? '—') ?></td>
              <?php if ($canManage): ?>
                <td><form method="post" action="<?= e(url('/staff/' . (int) $s['id'] . '/schedule/' . (int) $b['id'] . '/delete')) ?>" data-confirm="Remove this availability block?">
                  <?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit">Remove</button></form></td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <?php if ($canManage): ?>
    <form method="post" action="<?= e(url('/staff/' . (int) $s['id'] . '/schedule')) ?>" style="margin-top:1rem" novalidate>
      <?= csrf_field() ?>
      <h3>Add availability</h3>
      <div class="form-grid">
        <?php View::partial('select', ['name' => 'weekday', 'label' => 'Day', 'options' => ScheduleRepository::DAYS, 'value' => old('weekday', '1'), 'required' => true]); ?>
        <?php View::partial('field', ['name' => 'start_time', 'label' => 'From', 'type' => 'time', 'value' => old('start_time', '08:00'), 'required' => true]); ?>
        <?php View::partial('field', ['name' => 'end_time', 'label' => 'To', 'type' => 'time', 'value' => old('end_time', '16:00'), 'required' => true]); ?>
        <?php View::partial('select', ['name' => 'slot_minutes', 'label' => 'Slot length', 'options' => [10 => '10 min', 15 => '15 min', 20 => '20 min', 30 => '30 min', 45 => '45 min', 60 => '60 min'], 'value' => old('slot_minutes', '15'), 'required' => true]); ?>
        <?php View::partial('select', ['name' => 'department_id', 'label' => 'Department', 'options' => $departments, 'value' => old('department_id', (string) ($s['department_id'] ?? '')), 'placeholder' => 'Same as staff department']); ?>
      </div>
      <div class="form-actions"><button class="btn btn-primary" type="submit"><?= icon('plus') ?> Add</button></div>
    </form>
  <?php endif; ?>
</section>
