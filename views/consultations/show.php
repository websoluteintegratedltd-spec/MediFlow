<?php
use MediFlow\Clinical\ConsultationRepository as CR;
use MediFlow\Clinical\ConsultationService as CSv;
use MediFlow\Clinical\LabService;
use MediFlow\Core\View;

$pid = (int) $c['patient_id'];
$cid = (int) $c['id'];
$signed = $c['status'] === 'completed';
$canAmend = $signed && can('clinical.amend');
$active = $c['patient_status'] === 'active';
$labStatus = ['requested' => 'badge-info', 'collected' => 'badge-info', 'in_progress' => 'badge-warn', 'completed' => 'badge-ok', 'cancelled' => 'badge-muted'];
?>
<div class="page-head">
  <div>
    <h1>Consultation <span class="mono"><?= e($c['ref']) ?></span></h1>
    <p>Dr <?= e($c['doctor_first'] . ' ' . $c['doctor_last']) ?><?= $c['department_name'] ? ' · ' . e($c['department_name']) : '' ?> · started <?= e(fmt_datetime($c['started_at'])) ?>
      <?= $c['appointment_ref'] ? ' · <a href="' . e(url('/appointments/' . (int) $c['appointment_id'])) . '">' . e($c['appointment_ref']) . '</a>' : '' ?>
      · <?= $signed ? '<span class="badge badge-ok">' . icon('check') . ' Signed ' . e(fmt_datetime($c['completed_at'])) . '</span>' : '<span class="badge badge-warn">Draft</span>' ?>
      <?= $c['amendment_count'] ? '<span class="badge badge-info">Amended ×' . (int) $c['amendment_count'] . '</span>' : '' ?></p>
  </div>
  <div style="display:flex;gap:.5rem;flex-wrap:wrap">
    <?php if ($active && can('inpatient.admit')): ?><a class="btn btn-ghost" href="<?= e(url('/patients/' . $pid . '/admit', ['consultation' => $cid])) ?>"><?= icon('bed') ?> Admit</a><?php endif; ?>
    <?php if (can('documents.issue')): ?><a class="btn btn-ghost" href="<?= e(url('/patients/' . $pid . '/letters/new')) ?>"><?= icon('file') ?> Letter / certificate</a><?php endif; ?>
    <?php if ($canAmend): ?><a class="btn btn-ghost" href="<?= e(url('/consultations/' . $cid . '/amend')) ?>"><?= icon('edit') ?> Amend</a><?php endif; ?>
  </div>
</div>

<?php View::partial('patient_strip', ['p' => $c]); ?>
<?php View::partial('allergy_banner', ['allergies' => $allergies]); ?>
<?php if (!$signed && !$editable): ?>
  <div class="alert alert-info"><?= icon('info') ?><div>This draft belongs to Dr <?= e($c['doctor_last']) ?>. Only they can edit or sign it.</div></div>
<?php endif; ?>

<div class="consult-layout">
  <div>
    <section class="card" aria-labelledby="h-notes">
      <h2 id="h-notes">Clinical notes</h2>
      <?= field_error('consultation') ?>
      <?php if ($editable): ?>
        <form method="post" action="<?= e(url('/consultations/' . $cid)) ?>" id="consult-form">
          <?= csrf_field() ?>
          <?php foreach (CR::SECTIONS as $k => $label): ?>
            <div class="field" style="margin-bottom:1rem">
              <label for="c-<?= $k ?>"><?= e($label) ?><?= $k === 'presenting_complaint' ? ' <span class="req" aria-hidden="true">*</span>' : '' ?></label>
              <textarea class="input" id="c-<?= $k ?>" name="<?= $k ?>" rows="<?= in_array($k, ['history', 'examination'], true) ? 5 : 3 ?>" maxlength="20000"><?= e($values[$k]) ?></textarea>
            </div>
          <?php endforeach; ?>
          <div class="form-grid">
            <?php View::partial('field', ['name' => 'follow_up_date', 'label' => 'Follow-up date', 'type' => 'date', 'value' => $values['follow_up_date'], 'attrs' => 'min="' . e(local_now()->format('Y-m-d')) . '"']); ?>
          </div>
          <div class="form-actions">
            <button class="btn btn-ghost" type="submit" name="action" value="save">Save draft</button>
            <button class="btn btn-primary" type="submit" name="action" value="complete" data-confirm-click="Complete and sign this consultation? It becomes read-only; later changes are recorded as amendments."><?= icon('check') ?> Complete &amp; sign</button>
          </div>
        </form>
      <?php else: ?>
        <?php foreach (CR::SECTIONS as $k => $label): ?>
          <div class="read-section"><h3><?= e($label) ?></h3><p><?= $c[$k] ? nl2br(e($c[$k])) : '<span class="muted">—</span>' ?></p></div>
        <?php endforeach; ?>
        <div class="read-section"><h3>Follow-up date</h3><p><?= $c['follow_up_date'] ? e((new DateTimeImmutable($c['follow_up_date']))->format('l j F Y')) : '<span class="muted">—</span>' ?></p></div>
      <?php endif; ?>
    </section>

    <section class="card" id="notes" style="margin-top:1rem" aria-labelledby="h-add">
      <h2 id="h-add"><?= $signed ? 'Addenda' : 'Additional notes' ?></h2>
      <?php View::partial('note_list', ['notes' => $notes, 'patientId' => $pid]); ?>
      <?php if (can('clinical.write') && $active): ?>
        <details class="add-panel"><summary><?= icon('plus') ?> Add <?= $signed ? 'addendum' : 'note' ?></summary><?php View::partial('note_form', ['patientId' => $pid, 'consultationId' => $cid]); ?></details>
      <?php endif; ?>
    </section>

    <?php if ($amendments): ?>
      <section class="card" id="amendments" style="margin-top:1rem" aria-labelledby="h-am">
        <h2 id="h-am">Amendment history</h2>
        <?php foreach ($amendments as $a): ?>
          <article class="note">
            <header class="small muted"><strong><?= e(CR::SECTIONS[$a['field']] ?? ucfirst(str_replace('_', ' ', $a['field']))) ?></strong> · <?= e($a['amended_by_name']) ?> · <?= e(fmt_datetime($a['amended_at'])) ?></header>
            <p class="small"><strong>Reason:</strong> <?= e($a['reason']) ?></p>
            <div class="diff">
              <div><span class="small muted">Before</span><p><?= $a['previous_value'] !== null ? nl2br(e($a['previous_value'])) : '<span class="muted">(empty)</span>' ?></p></div>
              <div><span class="small muted">After</span><p><?= $a['new_value'] !== null ? nl2br(e($a['new_value'])) : '<span class="muted">(empty)</span>' ?></p></div>
            </div>
          </article>
        <?php endforeach; ?>
      </section>
    <?php endif; ?>
  </div>

  <aside>
    <section class="card" id="diagnoses" aria-labelledby="h-dx">
      <h2 id="h-dx">Diagnoses</h2>
      <?php if (!$diagnoses): ?><p class="muted">None yet.</p><?php else: ?>
        <ul class="list">
          <?php foreach ($diagnoses as $d): $err = $d['status'] === 'entered_in_error'; ?>
            <li class="<?= $err ? 'is-error' : '' ?>"><span><?= $d['code'] ? '<span class="mono">' . e($d['code']) . '</span> ' : '' ?><strong><?= e($d['description']) ?></strong><br>
              <span class="small muted"><?= e(CSv::DX_TYPES[$d['type']]) ?> · <?= e(CSv::DX_CERTAINTY[$d['certainty']]) ?><?= $d['status'] !== 'active' ? ' · ' . e(str_replace('_', ' ', $d['status'])) : '' ?></span></span>
              <?php if (!$err && can('clinical.write')): View::partial('entry_status', ['patientId' => $pid, 'kind' => 'diagnosis', 'entryId' => $d['id'], 'options' => ['resolved' => 'Resolved', 'entered_in_error' => 'Entered in error'], 'label' => 'Update']); endif; ?></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <?php if ($editable || $canAmend): ?>
        <details class="add-panel" <?= isset(errors()['description']) || isset(errors()['code']) ? 'open' : '' ?>><summary><?= icon('plus') ?> Add diagnosis</summary>
          <form method="post" action="<?= e(url('/consultations/' . $cid . '/diagnoses')) ?>" novalidate>
            <?= csrf_field() ?>
            <div class="form-grid">
              <?php View::partial('field', ['name' => 'description', 'label' => 'Diagnosis', 'required' => true, 'value' => old('description'), 'class' => 'span-2', 'attrs' => 'maxlength="255"']); ?>
              <?php View::partial('field', ['name' => 'code', 'label' => 'ICD-10 code', 'value' => old('code'), 'hint' => 'Optional, e.g. B54', 'attrs' => 'maxlength="20"']); ?>
              <?php View::partial('select', ['name' => 'type', 'label' => 'Type', 'options' => CSv::DX_TYPES, 'value' => old('type', $diagnoses ? 'secondary' : 'primary')]); ?>
              <?php View::partial('select', ['name' => 'certainty', 'label' => 'Certainty', 'options' => CSv::DX_CERTAINTY, 'value' => old('certainty', 'provisional')]); ?>
              <?php if ($signed): ?><?php View::partial('field', ['name' => 'reason', 'label' => 'Reason for amendment', 'required' => true, 'class' => 'span-2', 'attrs' => 'maxlength="255" minlength="5"']); ?><?php endif; ?>
            </div>
            <div class="form-actions"><button class="btn btn-primary btn-sm" type="submit">Add</button></div>
          </form>
        </details>
      <?php endif; ?>
    </section>

    <section class="card" id="vitals" style="margin-top:1rem" aria-labelledby="h-vit">
      <h2 id="h-vit">Recent vital signs</h2>
      <?php View::partial('vitals_table', ['vitals' => $vitals, 'patientId' => $pid]); ?>
      <?php if (can('vitals.record') && $active): ?>
        <details class="add-panel" <?= isset(errors()['vitals']) ? 'open' : '' ?>><summary><?= icon('plus') ?> Record vital signs</summary><?php View::partial('vitals_form', ['patientId' => $pid, 'consultationId' => $cid]); ?></details>
      <?php endif; ?>
    </section>

    <section class="card" style="margin-top:1rem" aria-labelledby="h-orders">
      <h2 id="h-orders">Orders</h2>
      <div style="display:flex;gap:.5rem;flex-wrap:wrap;margin-bottom:.75rem">
        <?php if (can('clinical.prescribe') && $active): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('/patients/' . $pid . '/prescriptions/new', ['consultation' => $cid])) ?>"><?= icon('pill') ?> Prescribe</a><?php endif; ?>
        <?php if (can('lab.request') && $active): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('/patients/' . $pid . '/lab/new', ['consultation' => $cid])) ?>"><?= icon('flask') ?> Request lab</a><?php endif; ?>
      </div>
      <h3 class="small muted">Prescriptions</h3>
      <?php View::partial('rx_list', ['prescriptions' => $prescriptions]); ?>
      <h3 class="small muted" style="margin-top:.75rem">Laboratory</h3>
      <?php if (!$labOrders): ?><p class="muted">No requests.</p><?php else: ?>
        <ul class="list">
          <?php foreach ($labOrders as $o): ?>
            <li><span><a class="mono" href="<?= e(url('/lab/orders/' . (int) $o['id'])) ?>"><?= e($o['ref']) ?></a> <span class="small"><?= e($o['test_names']) ?></span></span>
              <span class="badge <?= $labStatus[$o['status']] ?>"><?= e(ucfirst(str_replace('_', ' ', $o['status']))) ?></span></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>

    <?php if (can('clinical.write') && $active): ?>
      <section class="card" style="margin-top:1rem" aria-labelledby="h-tp">
        <h2 id="h-tp">Treatment plan</h2>
        <details class="add-panel"><summary><?= icon('plus') ?> Add plan from this consultation</summary><?php View::partial('plan_form', ['patientId' => $pid, 'consultationId' => $cid]); ?></details>
        <p class="small"><a href="<?= e(url('/patients/' . $pid . '/clinical#plans')) ?>">View all plans</a></p>
      </section>
    <?php endif; ?>
  </aside>
</div>
