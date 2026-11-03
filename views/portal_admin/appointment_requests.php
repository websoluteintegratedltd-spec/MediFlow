<div class="page-head">
  <div><h1>Appointment requests</h1><p>Requests from the patient portal. Book them through the normal booking screen so working hours and clashes are checked.</p></div>
  <a class="btn btn-ghost" href="<?= e(url('/appointments')) ?>">Appointments</a>
</div>
<section class="card">
  <?php if (!$rows): ?>
    <div class="empty"><?= icon('calendar') ?><p>No requests waiting.</p></div>
  <?php else: ?>
    <?php foreach ($rows as $r): ?>
      <article class="note">
        <div style="display:flex;justify-content:space-between;gap:1rem;flex-wrap:wrap">
          <div><strong><?= e($r['last_name'] . ', ' . $r['first_name']) ?></strong> <span class="mono muted small"><?= e($r['patient_no']) ?></span> · <?= e($r['phone'] ?? 'no phone') ?>
            <div class="small">Prefers <strong><?= e((new DateTimeImmutable($r['preferred_date']))->format('D j M Y')) ?></strong> (<?= e($r['preferred_time']) ?>)<?= $r['department_name'] ? ' · ' . e($r['department_name']) : '' ?> · sent <?= e(fmt_datetime($r['created_at'])) ?></div>
            <?php if ($r['reason']): ?><div class="small muted">“<?= e($r['reason']) ?>”</div><?php endif; ?></div>
          <a class="btn btn-primary btn-sm" href="<?= e(url('/appointments/new', ['patient' => (int) $r['patient_id'], 'date' => $r['preferred_date'], 'request' => (int) $r['id']])) ?>">Book</a>
        </div>
        <details class="entry-status"><summary>Decline</summary>
          <form method="post" action="<?= e(url('/appointments/requests/' . (int) $r['id'] . '/decline')) ?>">
            <?= csrf_field() ?><label class="sr-only" for="dr<?= (int) $r['id'] ?>">Message to patient</label>
            <input class="input" id="dr<?= (int) $r['id'] ?>" name="response" required minlength="5" maxlength="255" placeholder="Message to the patient (they will see this)">
            <button class="btn btn-ghost btn-sm" type="submit">Decline</button>
          </form>
        </details>
      </article>
    <?php endforeach; ?>
  <?php endif; ?>
</section>
