<div class="page-head">
  <div><h1>Reminder call list</h1><p>Scheduled appointments for <?= e((new DateTimeImmutable($date))->format('l j F Y')) ?>. Call or text each patient to confirm.</p></div>
  <form method="get" action="<?= e(url('/appointments/reminders')) ?>" class="filters" style="margin:0">
    <div class="field"><label for="rd">Date</label><input class="input" type="date" id="rd" name="date" value="<?= e($date) ?>"></div>
    <div><button class="btn btn-ghost" type="submit">Show</button></div>
  </form>
</div>
<div class="alert alert-info"><?= icon('info') ?><div>Automatic SMS/email reminders need a messaging provider (e.g. an SMS gateway or SMTP account) configured for this hospital. Until then, use this list for phone reminders. Print it with your browser's print command.</div></div>
<section class="card">
  <?php if (!$rows): ?>
    <div class="empty"><?= icon('calendar') ?><p>No scheduled appointments on this date.</p></div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <caption><?= count($rows) ?> patient<?= count($rows) === 1 ? '' : 's' ?> to remind</caption>
        <thead><tr><th scope="col">Time</th><th scope="col">Patient</th><th scope="col">Phone</th><th scope="col">Doctor</th><th scope="col">Called</th></tr></thead>
        <tbody>
          <?php foreach ($rows as $a): ?>
            <tr>
              <td><strong><?= e(fmt_time($a['starts_at'])) ?></strong></td>
              <td><?= e($a['patient_first'] . ' ' . $a['patient_last']) ?> <span class="mono muted small"><?= e($a['patient_no']) ?></span></td>
              <td><?= $a['patient_phone'] ? '<a href="tel:' . e(preg_replace('/[^\d+]/', '', $a['patient_phone'])) . '">' . e($a['patient_phone']) . '</a>' : '<span class="muted">No phone</span>' ?></td>
              <td>Dr <?= e($a['doctor_last']) ?></td>
              <td><span aria-hidden="true">☐</span><span class="sr-only">Tick when called</span></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
