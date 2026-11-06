<?php use MediFlow\Core\View; use MediFlow\Inpatient\InpatientService;
/** $a, $moves, $beds, $vitals, $notes, $charges, $nights, $summaryDoc */
$open = $a['status'] === 'admitted';
$los = max(1, (int) utc_to_local($a['admitted_at'])->setTime(0, 0)->diff(($a['discharged_at'] ? utc_to_local($a['discharged_at']) : local_now())->setTime(0, 0))->days + ($open ? 1 : 0)); ?>
<div class="page-head">
  <div><h1>Admission <span class="mono"><?= e($a['ref']) ?></span></h1>
    <p><?= $open ? '<span class="badge badge-info">Admitted</span>' : ($a['status'] === 'discharged' ? '<span class="badge badge-ok">Discharged</span>' : '<span class="badge badge-muted">Cancelled</span>') ?>
      · <?= e($a['ward_name']) ?><?= $a['bed_label'] ? ', bed ' . e($a['bed_label']) : '' ?> · <?= $los ?> day<?= $los === 1 ? '' : 's' ?></p></div>
  <div style="display:flex;gap:.5rem;flex-wrap:wrap">
    <a class="btn btn-ghost" href="<?= e(url('/inpatients')) ?>">Ward board</a>
    <?php if ($summaryDoc): ?><a class="btn btn-primary" href="<?= e(url('/letters/' . (int) $summaryDoc)) ?>"><?= icon('file') ?> Discharge summary</a><?php endif; ?>
  </div>
</div>
<?php View::partial('patient_strip', ['p' => $a]); ?>
<div class="grid grid-2" style="margin-top:1rem">
  <section class="card">
    <h2>Details</h2>
    <dl class="kv">
      <dt>Admitted</dt><dd><?= e(fmt_datetime($a['admitted_at'])) ?></dd>
      <dt>Admitting doctor</dt><dd><?= e($a['doctor_name']) ?><?= $a['department_name'] ? ' · ' . e($a['department_name']) : '' ?></dd>
      <dt>Reason</dt><dd><?= e($a['reason']) ?></dd>
      <dt>Provisional diagnosis</dt><dd><?= e($a['provisional_diagnosis'] ?: '—') ?></dd>
      <dt>Expected discharge</dt><dd><?= e($a['expected_discharge'] ?: '—') ?></dd>
      <?php if ($charges !== null): ?><dt>Bed charges so far</dt><dd><?= e(money($charges)) ?> (<?= (int) $nights ?> night<?= $nights === 1 ? '' : 's' ?> billed)</dd><?php endif; ?>
      <?php if (!$open && $a['status'] === 'discharged'): ?>
        <dt>Discharged</dt><dd><?= e(fmt_datetime($a['discharged_at'])) ?> by <?= e($a['discharged_by_name'] ?? '') ?></dd>
        <dt>Outcome</dt><dd><?= e(InpatientService::DISCHARGE_TYPES[$a['discharge_type']] ?? '') ?></dd>
        <dt>Follow-up</dt><dd><?= e($a['follow_up_date'] ?: '—') ?></dd>
      <?php elseif ($a['status'] === 'cancelled'): ?>
        <dt>Cancelled</dt><dd><?= e($a['cancel_reason']) ?></dd>
      <?php endif; ?>
    </dl>
    <h3 style="font-size:.95rem;margin-top:1rem">Bed history</h3>
    <ul class="list"><?php foreach ($moves as $m): ?>
      <li><span><?= e($m['to_ward']) ?><?= $m['to_bed'] ? ' · ' . e($m['to_bed']) : '' ?><?= $m['from_ward'] ? ' <span class="small muted">(from ' . e($m['from_ward']) . ($m['from_bed'] ? ' ' . e($m['from_bed']) : '') . ')</span>' : '' ?></span>
        <span class="small"><?= e(fmt_datetime($m['moved_at'])) ?> · <?= e($m['moved_by_name'] ?? '') ?><?= $m['reason'] ? ' · ' . e($m['reason']) : '' ?></span></li>
    <?php endforeach; ?></ul>
  </section>
  <section class="card">
    <div class="card-head"><h2>Care during this stay</h2><?php if (can('clinical.view')): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('/patients/' . (int) $a['patient_id'] . '/clinical')) ?>">Record notes / vitals</a><?php endif; ?></div>
    <?php if (!can('clinical.view')): ?><p class="muted">Clinical details need clinical access.</p><?php else: ?>
      <h3 style="font-size:.95rem">Vital signs</h3>
      <?php if (!$vitals): ?><p class="muted small">None recorded since admission.</p><?php else: ?>
        <div class="table-wrap"><table class="table"><caption class="sr-only">Vital signs during admission</caption>
          <thead><tr><th scope="col">When</th><th scope="col">Temp</th><th scope="col">Pulse</th><th scope="col">BP</th><th scope="col">SpO₂</th></tr></thead><tbody>
          <?php foreach ($vitals as $v): ?><tr><td class="small"><?= e(fmt_datetime($v['recorded_at'])) ?></td><td><?= e((string) ($v['temperature_c'] ?? '—')) ?></td><td><?= e((string) ($v['pulse_bpm'] ?? '—')) ?></td><td><?= $v['bp_systolic'] ? (int) $v['bp_systolic'] . '/' . (int) $v['bp_diastolic'] : '—' ?></td><td><?= e((string) ($v['spo2'] ?? '—')) ?></td></tr><?php endforeach; ?>
        </tbody></table></div>
      <?php endif; ?>
      <h3 style="font-size:.95rem;margin-top:1rem">Notes</h3>
      <?php if (!$notes): ?><p class="muted small">No notes since admission.</p><?php else: ?>
        <ul class="list"><?php foreach ($notes as $n): ?><li style="display:block"><span class="small muted"><?= e(fmt_datetime($n['created_at'])) ?> · <?= e($n['by_name'] ?? '') ?> · <?= e(str_replace('_', ' ', $n['note_type'])) ?></span><br><?= nl2br(e($n['body'])) ?></li><?php endforeach; ?></ul>
      <?php endif; ?>
    <?php endif; ?>
  </section>
</div>

<?php if ($open): ?>
  <div class="grid grid-2" style="margin-top:1rem">
    <?php if (can('inpatient.manage')): ?>
      <section class="card" id="move">
        <h2>Move to another bed</h2>
        <?php if (!$beds): ?><p class="muted">No beds are available.</p><?php else: ?>
          <form method="post" action="<?= e(url('/inpatients/' . (int) $a['id'] . '/move')) ?>">
            <?= csrf_field() ?>
            <div class="field"><label for="f-move-bed">Bed</label><select class="input" id="f-move-bed" name="bed_id" required><option value="">Choose…</option>
              <?php $last = null; foreach ($beds as $b): if ($last !== $b['ward_name']): if ($last !== null): ?></optgroup><?php endif; $last = $b['ward_name']; ?><optgroup label="<?= e($b['ward_name']) ?>"><?php endif; ?>
                <option value="<?= (int) $b['id'] ?>"><?= e($b['label']) ?></option><?php endforeach; ?></optgroup></select></div>
            <div class="field"><label for="f-move-reason">Reason</label><input class="input" id="f-move-reason" name="reason" maxlength="255" placeholder="e.g. step-down from ICU"></div>
            <div class="field"><label for="f-move-go">Single-sex ward override (if needed)</label><input class="input" id="f-move-go" name="gender_override" maxlength="255"></div>
            <button class="btn btn-ghost" type="submit">Move patient</button>
          </form>
        <?php endif; ?>
      </section>
    <?php endif; ?>
    <?php if (can('inpatient.admit')): ?>
      <section class="card" id="discharge">
        <h2>Discharge</h2>
        <form method="post" action="<?= e(url('/inpatients/' . (int) $a['id'] . '/discharge')) ?>" data-confirm="Discharge this patient? Remaining bed nights are billed and the bed goes for cleaning." novalidate>
          <?= csrf_field() ?>
          <?php View::partial('select', ['name' => 'type', 'label' => 'Outcome', 'required' => true, 'options' => InpatientService::DISCHARGE_TYPES, 'value' => old('type', 'home')]); ?>
          <div class="field"><label for="f-summary">Discharge summary <span class="req" aria-hidden="true">*</span></label>
            <textarea class="input" id="f-summary" name="summary" rows="6" maxlength="10000" required placeholder="Final diagnosis, treatment given, procedures, condition on discharge"<?= aria_err('summary') ?>><?= e(old('summary')) ?></textarea><?= field_error('summary') ?></div>
          <div class="field"><label for="f-instr">Instructions for the patient</label><textarea class="input" id="f-instr" name="instructions" rows="3" maxlength="5000" placeholder="Medicines, wound care, warning signs, activity"><?= e(old('instructions')) ?></textarea></div>
          <?php View::partial('field', ['name' => 'follow_up_date', 'label' => 'Follow-up date', 'type' => 'date', 'value' => old('follow_up_date')]); ?>
          <p class="small muted">The summary and instructions become a printable discharge summary, also shown in the patient's portal (except for deaths).</p>
          <button class="btn btn-primary" type="submit">Discharge patient</button>
        </form>
        <details style="margin-top:1rem"><summary class="small">Admitted in error?</summary>
          <form method="post" action="<?= e(url('/inpatients/' . (int) $a['id'] . '/cancel')) ?>" style="margin-top:.5rem" data-confirm="Cancel this admission and release the bed?">
            <?= csrf_field() ?>
            <div class="field"><label for="f-cancel">Reason</label><input class="input" id="f-cancel" name="reason" maxlength="255" required></div>
            <button class="btn btn-ghost btn-sm" type="submit">Cancel admission</button>
          </form>
        </details>
      </section>
    <?php endif; ?>
  </div>
<?php elseif ($a['status'] === 'discharged'): ?>
  <section class="card" style="margin-top:1rem"><h2>Discharge summary</h2><p><?= nl2br(e($a['discharge_summary'])) ?></p>
    <?php if ($a['discharge_instructions']): ?><h3 style="font-size:.95rem">Instructions</h3><p><?= nl2br(e($a['discharge_instructions'])) ?></p><?php endif; ?></section>
<?php endif; ?>
