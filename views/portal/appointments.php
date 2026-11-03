<?php
use MediFlow\Core\View;
$reqBadge = ['pending' => ['badge-warn', 'Waiting for the hospital'], 'booked' => ['badge-ok', 'Booked'], 'declined' => ['badge-muted', 'Not booked'], 'withdrawn' => ['badge-muted', 'Withdrawn']];
?>
<h1 class="portal-h1">Appointments</h1>

<section class="card">
  <h2>Upcoming</h2>
  <?php if (!$upcoming): ?><p class="muted">You have no upcoming appointments.</p><?php else: ?>
    <?php foreach ($upcoming as $a): ?>
      <article class="note">
        <strong><?= e(utc_to_local($a['starts_at'])->format('l j F Y, H:i')) ?></strong>
        <div class="small">Dr <?= e($a['doctor_first'] . ' ' . $a['doctor_last']) ?><?= $a['department_name'] ? ' · ' . e($a['department_name']) : '' ?> · ref <span class="mono"><?= e($a['ref']) ?></span></div>
        <?php if ($a['status'] === 'scheduled'): ?>
          <details class="entry-status"><summary>Cancel this appointment</summary>
            <form method="post" action="<?= e(url('/portal/appointments/' . (int) $a['id'] . '/cancel')) ?>" data-confirm="Cancel your appointment on <?= e(utc_to_local($a['starts_at'])->format('j M, H:i')) ?>?">
              <?= csrf_field() ?><label class="sr-only" for="cr<?= (int) $a['id'] ?>">Reason (optional)</label>
              <input class="input" id="cr<?= (int) $a['id'] ?>" name="reason" maxlength="200" placeholder="Reason (optional)">
              <button class="btn btn-ghost btn-sm" type="submit">Cancel appointment</button>
            </form>
          </details>
        <?php endif; ?>
      </article>
    <?php endforeach; ?>
  <?php endif; ?>
</section>

<section class="card" style="margin-top:1rem" id="request">
  <h2>Request an appointment</h2>
  <p class="small muted">This sends a request. The hospital will confirm the exact time with you — it is not booked until you see it under “Upcoming”.</p>
  <form method="post" action="<?= e(url('/portal/appointments/request')) ?>" novalidate>
    <?= csrf_field() ?>
    <div class="form-grid">
      <?php View::partial('select', ['name' => 'department_id', 'label' => 'Department', 'options' => $departments, 'value' => old('department_id'), 'placeholder' => 'Not sure / any']); ?>
      <?php View::partial('field', ['name' => 'preferred_date', 'label' => 'Preferred date', 'type' => 'date', 'value' => old('preferred_date'), 'required' => true, 'attrs' => 'min="' . e(local_now()->format('Y-m-d')) . '"']); ?>
      <?php View::partial('select', ['name' => 'preferred_time', 'label' => 'Preferred time', 'options' => ['any' => 'Any time', 'morning' => 'Morning', 'afternoon' => 'Afternoon'], 'value' => old('preferred_time', 'any')]); ?>
      <?php View::partial('field', ['name' => 'reason', 'label' => 'Reason (optional)', 'value' => old('reason'), 'class' => 'span-2', 'hint' => 'A few words, e.g. "Follow-up" or "Antenatal visit". Please do not include sensitive details.', 'attrs' => 'maxlength="255"']); ?>
    </div>
    <div class="form-actions"><button class="btn btn-primary" type="submit">Send request</button></div>
  </form>
  <?php if ($requests): ?>
    <h3 style="margin-top:1rem">Your requests</h3>
    <ul class="list">
      <?php foreach ($requests as $r): [$cls, $lbl] = $reqBadge[$r['status']]; ?>
        <li><span><?= e((new DateTimeImmutable($r['preferred_date']))->format('D j M Y')) ?> · <?= e($r['preferred_time']) ?><?= $r['department_name'] ? ' · ' . e($r['department_name']) : '' ?>
          <br><span class="badge <?= $cls ?>"><?= e($lbl) ?></span><?= $r['response'] ? ' <span class="small muted">' . e($r['response']) . '</span>' : '' ?></span>
          <?php if ($r['status'] === 'pending'): ?><form method="post" action="<?= e(url('/portal/appointments/requests/' . (int) $r['id'] . '/withdraw')) ?>"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit">Withdraw</button></form><?php endif; ?></li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>

<section class="card" style="margin-top:1rem">
  <h2>Past appointments</h2>
  <?php if (!$past): ?><p class="muted">None.</p><?php else: ?>
    <ul class="list">
      <?php foreach ($past as $a): ?>
        <li><span><?= e(utc_to_local($a['starts_at'])->format('j M Y, H:i')) ?> · Dr <?= e($a['doctor_last']) ?></span><?php View::partial('appt_status', ['status' => $a['status']]); ?></li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>
