<?php
use MediFlow\Controllers\AppointmentController;
use MediFlow\Core\View;
use MediFlow\Services\AppointmentService;

$step = $view === 'week' ? '7 days' : '1 day';
$base = ['view' => $view, 'doctor' => $doctorParam, 'department' => $filters['department'], 'status' => $filters['status']];
$link = static fn (array $over) => url('/appointments', array_filter($over + $base, static fn ($v) => $v !== null && $v !== ''));
$prev = $from->modify('-' . $step)->format('Y-m-d');
$next = $from->modify('+' . $step)->format('Y-m-d');
$today = local_now()->format('Y-m-d');
$canManage = can('appointments.manage');
$title = $view === 'week'
    ? $from->format('j M') . ' – ' . $to->modify('-1 day')->format('j M Y')
    : $from->format('l, j F Y');
?>
<div class="page-head">
  <div><h1>Appointments</h1><p><?= e($title) ?><?= $date === $today && $view === 'day' ? ' · Today' : '' ?></p></div>
  <div style="display:flex;gap:.5rem;flex-wrap:wrap">
    <?php if ($canManage): ?>
      <a class="btn btn-ghost" href="<?= e(url('/appointments/reminders')) ?>"><?= icon('phone') ?> Reminder list</a>
      <a class="btn btn-primary" href="<?= e(url('/appointments/new')) ?>"><?= icon('plus') ?> Book appointment</a>
    <?php endif; ?>
  </div>
</div>

<section class="card">
  <div style="display:flex;flex-wrap:wrap;gap:.5rem;align-items:center;justify-content:space-between;margin-bottom:1rem">
    <nav aria-label="Change date" style="display:flex;gap:.4rem;align-items:center">
      <a class="btn btn-ghost btn-sm" href="<?= e($link(['date' => $prev])) ?>"><?= icon('arrow-left') ?><span class="sr-only">Previous <?= $view ?></span></a>
      <a class="btn btn-ghost btn-sm" href="<?= e($link(['date' => $today])) ?>">Today</a>
      <a class="btn btn-ghost btn-sm" href="<?= e($link(['date' => $next])) ?>"><?= icon('arrow-right') ?><span class="sr-only">Next <?= $view ?></span></a>
    </nav>
    <div role="group" aria-label="Calendar view" style="display:flex;gap:.3rem">
      <a class="btn btn-sm <?= $view === 'day' ? 'btn-primary' : 'btn-ghost' ?>" href="<?= e($link(['view' => 'day', 'date' => $date])) ?>" <?= $view === 'day' ? 'aria-current="true"' : '' ?>>Day</a>
      <a class="btn btn-sm <?= $view === 'week' ? 'btn-primary' : 'btn-ghost' ?>" href="<?= e($link(['view' => 'week', 'date' => $date])) ?>" <?= $view === 'week' ? 'aria-current="true"' : '' ?>>Week</a>
    </div>
  </div>

  <form class="filters" method="get" action="<?= e(url('/appointments')) ?>" aria-label="Filter appointments">
    <input type="hidden" name="view" value="<?= e($view) ?>">
    <div class="field"><label for="ad">Date</label><input class="input" type="date" id="ad" name="date" value="<?= e($date) ?>"></div>
    <div class="field"><label for="adr">Doctor</label>
      <select class="input" id="adr" name="doctor"><option value="all">All doctors</option>
        <?php foreach ($doctors as $id => $n): ?><option value="<?= (int) $id ?>" <?= $filters['doctor'] === $id ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?>
      </select></div>
    <div class="field"><label for="adp">Department</label>
      <select class="input" id="adp" name="department"><option value="">All</option>
        <?php foreach ($departments as $id => $n): ?><option value="<?= (int) $id ?>" <?= $filters['department'] === $id ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?>
      </select></div>
    <div class="field"><label for="ast">Status</label>
      <select class="input" id="ast" name="status"><option value="">Any</option>
        <?php foreach (AppointmentController::statusOptions() as $v => $l): ?><option value="<?= e($v) ?>" <?= $filters['status'] === $v ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
      </select></div>
    <div><button class="btn btn-primary" type="submit">Apply</button></div>
  </form>

  <?php if ($view === 'day'): ?>
    <?php if (!$rows): ?>
      <div class="empty"><?= icon('calendar') ?><p>No appointments for this day<?= $filters['doctor'] ? ' for the selected doctor' : '' ?>.</p></div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table">
          <caption><?= count($rows) ?> appointment<?= count($rows) === 1 ? '' : 's' ?></caption>
          <thead><tr><th scope="col">Time</th><th scope="col">Patient</th><th scope="col">Doctor</th><th scope="col">Type</th><th scope="col">Status</th><?php if ($canManage): ?><th scope="col"><span class="sr-only">Actions</span></th><?php endif; ?></tr></thead>
          <tbody>
            <?php foreach ($rows as $a): ?>
              <tr>
                <td style="white-space:nowrap"><a href="<?= e(url('/appointments/' . (int) $a['id'])) ?>"><strong><?= e(fmt_time($a['starts_at'])) ?></strong>–<?= e(fmt_time($a['ends_at'])) ?></a></td>
                <td><strong><?= e($a['patient_last'] . ', ' . $a['patient_first']) ?></strong><div class="muted small mono"><?= e($a['patient_no']) ?></div></td>
                <td>Dr <?= e($a['doctor_first'] . ' ' . $a['doctor_last']) ?><div class="muted small"><?= e($a['department_name'] ?? '') ?></div></td>
                <td><?= e(AppointmentService::TYPES[$a['type']]) ?></td>
                <td><?php View::partial('appt_status', ['status' => $a['status']]); ?></td>
                <?php if ($canManage): ?>
                  <td style="white-space:nowrap">
                    <?php foreach (array_slice(AppointmentService::TRANSITIONS[$a['status']] ?? [], 0, 1, true) as $to => $label): ?>
                      <form method="post" action="<?= e(url('/appointments/' . (int) $a['id'] . '/status')) ?>" style="display:inline">
                        <?= csrf_field() ?><input type="hidden" name="status" value="<?= e($to) ?>">
                        <button class="btn btn-ghost btn-sm" type="submit"><?= e($label) ?><span class="sr-only"> — <?= e($a['patient_first'] . ' ' . $a['patient_last']) ?></span></button>
                      </form>
                    <?php endforeach; ?>
                  </td>
                <?php endif; ?>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  <?php else: ?>
    <?php
    $byDay = [];
    foreach ($rows as $a) {
        $byDay[utc_to_local($a['starts_at'])->format('Y-m-d')][] = $a;
    }
    ?>
    <div class="week-grid">
      <?php for ($i = 0; $i < 7; $i++): $d = $from->modify("+$i day"); $key = $d->format('Y-m-d'); $items = $byDay[$key] ?? []; ?>
        <section class="week-day <?= $key === $today ? 'is-today' : '' ?>" aria-label="<?= e($d->format('l j F')) ?>">
          <h3><a href="<?= e($link(['view' => 'day', 'date' => $key])) ?>"><?= e($d->format('D')) ?> <span><?= e($d->format('j M')) ?></span></a></h3>
          <?php if (!$items): ?><p class="muted small">—</p><?php endif; ?>
          <?php foreach ($items as $a): ?>
            <a class="week-chip status-<?= e($a['status']) ?>" href="<?= e(url('/appointments/' . (int) $a['id'])) ?>">
              <strong><?= e(fmt_time($a['starts_at'])) ?></strong> <?= e($a['patient_last'] . ', ' . mb_substr($a['patient_first'], 0, 1) . '.') ?>
              <span class="small">Dr <?= e($a['doctor_last']) ?></span>
              <?php View::partial('appt_status', ['status' => $a['status']]); ?>
            </a>
          <?php endforeach; ?>
        </section>
      <?php endfor; ?>
    </div>
  <?php endif; ?>
</section>
