<?php
use MediFlow\Clinical\ClinicalService as CS;
use MediFlow\Clinical\LabService;
use MediFlow\Core\View;

$pid = (int) $p['id'];
$writable = $p['status'] !== 'archived';
$canWrite = can('clinical.write') && $writable;
$canNurse = (can('vitals.record') || can('clinical.write')) && $writable;
$labStatus = ['requested' => 'badge-info', 'collected' => 'badge-info', 'in_progress' => 'badge-warn', 'completed' => 'badge-ok', 'cancelled' => 'badge-muted'];
?>
<div class="page-head">
  <div><h1>Clinical record</h1><p><a href="<?= e(url('/patients/' . $pid)) ?>">Patient profile</a> · Access to this record is logged.</p></div>
  <div style="display:flex;gap:.5rem;flex-wrap:wrap">
    <?php if ($canWrite && $p['status'] === 'active'): ?>
      <form method="post" action="<?= e(url('/patients/' . $pid . '/consultations')) ?>">
        <?= csrf_field() ?>
        <?php if ($openVisit): ?><input type="hidden" name="appointment_id" value="<?= (int) $openVisit['id'] ?>"><?php endif; ?>
        <button class="btn btn-primary" type="submit"><?= icon('stethoscope') ?> <?= $openVisit ? 'Start consultation (' . e(fmt_time($openVisit['starts_at'])) . ' visit)' : 'New consultation' ?></button>
      </form>
    <?php endif; ?>
    <?php if (can('lab.request') && $p['status'] === 'active'): ?><a class="btn btn-ghost" href="<?= e(url('/patients/' . $pid . '/lab/new')) ?>"><?= icon('flask') ?> Request lab test</a><?php endif; ?>
    <?php if (can('clinical.prescribe') && $p['status'] === 'active'): ?><a class="btn btn-ghost" href="<?= e(url('/patients/' . $pid . '/prescriptions/new')) ?>"><?= icon('pill') ?> Prescribe</a><?php endif; ?>
  </div>
</div>

<?php View::partial('patient_strip', ['p' => $p]); ?>
<?php View::partial('allergy_banner', ['allergies' => $allergies]); ?>
<?php if (!$writable): ?><div class="alert alert-warning"><?= icon('archive') ?><div>This record is archived and read-only.</div></div><?php endif; ?>

<nav class="chart-nav" aria-label="Sections of the clinical record">
  <a href="#allergies">Allergies</a><a href="#problems">Problems</a><a href="#history">History</a><a href="#vitals">Vitals</a>
  <a href="#consultations">Consultations</a><a href="#prescriptions">Prescriptions</a><a href="#lab">Lab</a><a href="#plans">Plans</a><a href="#notes">Notes</a>
</nav>

<div class="grid grid-2">
  <section class="card" id="allergies" aria-labelledby="h-all">
    <h2 id="h-all">Allergies &amp; intolerances</h2>
    <?php if (!$allergies): ?><p class="muted">None recorded.</p><?php else: ?>
      <ul class="list">
        <?php foreach ($allergies as $a): $inactive = $a['status'] !== 'active'; ?>
          <li class="<?= $inactive ? 'is-error' : '' ?>">
            <span><strong><?= e($a['allergen']) ?></strong> <span class="badge <?= in_array($a['severity'], ['severe', 'life_threatening'], true) ? 'badge-err' : 'badge-warn' ?>"><?= e(CS::SEVERITY[$a['severity']]) ?></span>
              <span class="muted small"> · <?= e(CS::ALLERGY_CATEGORIES[$a['category']]) ?><?= $a['reaction'] ? ' · ' . e($a['reaction']) : '' ?></span>
              <?php if ($inactive): ?><br><span class="badge badge-muted"><?= $a['status'] === 'inactive' ? 'Inactive' : 'Entered in error' ?></span> <span class="small muted"><?= e($a['status_reason']) ?></span><?php endif; ?>
              <br><span class="small muted">Recorded <?= e(fmt_datetime($a['created_at'], false)) ?> by <?= e($a['recorded_by_name'] ?? '—') ?></span></span>
            <?php if (!$inactive && $canNurse): View::partial('entry_status', ['patientId' => $pid, 'kind' => 'allergy', 'entryId' => $a['id'], 'options' => ['inactive' => 'No longer applies', 'entered_in_error' => 'Entered in error'], 'label' => 'Update']); endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <?php if ($canNurse): ?>
      <details class="add-panel"><summary><?= icon('plus') ?> Record allergy</summary>
        <form method="post" action="<?= e(url('/patients/' . $pid . '/allergies')) ?>" novalidate>
          <?= csrf_field() ?>
          <div class="form-grid">
            <?php View::partial('field', ['name' => 'allergen', 'label' => 'Allergen', 'required' => true, 'hint' => 'e.g. Penicillin, Groundnut', 'attrs' => 'maxlength="150"']); ?>
            <?php View::partial('select', ['name' => 'category', 'label' => 'Type', 'options' => CS::ALLERGY_CATEGORIES, 'value' => 'drug', 'required' => true]); ?>
            <?php View::partial('select', ['name' => 'severity', 'label' => 'Severity', 'options' => CS::SEVERITY, 'value' => 'unknown', 'required' => true]); ?>
            <?php View::partial('field', ['name' => 'reaction', 'label' => 'Reaction', 'hint' => 'e.g. rash, anaphylaxis', 'attrs' => 'maxlength="255"']); ?>
          </div>
          <div class="form-actions"><button class="btn btn-primary" type="submit">Save allergy</button></div>
        </form>
      </details>
    <?php endif; ?>
  </section>

  <section class="card" id="problems" aria-labelledby="h-prob">
    <h2 id="h-prob">Problem list</h2>
    <p class="hint" style="margin-top:-.4rem">Active diagnoses from consultations.</p>
    <?php if (!$problems): ?><p class="muted">No active diagnoses.</p><?php else: ?>
      <ul class="list">
        <?php foreach ($problems as $d): ?>
          <li><span><?= $d['code'] ? '<span class="mono">' . e($d['code']) . '</span> ' : '' ?><strong><?= e($d['description']) ?></strong>
            <span class="badge <?= $d['certainty'] === 'confirmed' ? 'badge-info' : 'badge-muted' ?>"><?= e(ucfirst($d['certainty'])) ?></span>
            <br><span class="small muted"><a href="<?= e(url('/consultations/' . (int) $d['consultation_id'])) ?>"><?= e($d['consultation_ref']) ?></a> · <?= e(fmt_datetime($d['started_at'], false)) ?></span></span>
            <?php if ($canWrite): View::partial('entry_status', ['patientId' => $pid, 'kind' => 'diagnosis', 'entryId' => $d['id'], 'options' => ['resolved' => 'Resolved', 'entered_in_error' => 'Entered in error'], 'label' => 'Update']); endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>
</div>

<section class="card" id="history" style="margin-top:1rem" aria-labelledby="h-hist">
  <h2 id="h-hist">Medical history</h2>
  <?php if (!$history): ?><p class="muted">No history recorded.</p><?php else: ?>
    <div class="table-wrap"><table class="table">
      <thead><tr><th scope="col">Category</th><th scope="col">Description</th><th scope="col">Since</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
      <tbody>
        <?php foreach ($history as $h): $err = $h['status'] === 'entered_in_error'; ?>
          <tr class="<?= $err ? 'is-error' : '' ?>">
            <td><?= e(CS::HISTORY_CATEGORIES[$h['category']]) ?></td>
            <td><?= e($h['description']) ?><div class="small muted"><?= e($h['recorded_by_name'] ?? '') ?> · <?= e(fmt_datetime($h['created_at'], false)) ?></div></td>
            <td><?= e($h['onset'] ?? '—') ?></td>
            <td><span class="badge <?= $h['status'] === 'active' ? 'badge-info' : 'badge-muted' ?>"><?= e(str_replace('_', ' ', ucfirst($h['status']))) ?></span><?= $h['status_reason'] ? '<div class="small muted">' . e($h['status_reason']) . '</div>' : '' ?></td>
            <td><?php if (!$err && $canWrite): View::partial('entry_status', ['patientId' => $pid, 'kind' => 'history', 'entryId' => $h['id'], 'options' => $h['status'] === 'active' ? ['resolved' => 'Resolved', 'entered_in_error' => 'Entered in error'] : ['active' => 'Active again', 'entered_in_error' => 'Entered in error'], 'label' => 'Update']); endif; ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
  <?php if ($canWrite): ?>
    <details class="add-panel"><summary><?= icon('plus') ?> Add history</summary>
      <form method="post" action="<?= e(url('/patients/' . $pid . '/history')) ?>" novalidate>
        <?= csrf_field() ?>
        <div class="form-grid">
          <?php View::partial('select', ['name' => 'category', 'label' => 'Category', 'options' => CS::HISTORY_CATEGORIES, 'value' => 'condition', 'required' => true]); ?>
          <?php View::partial('field', ['name' => 'onset', 'label' => 'Since / when', 'hint' => 'e.g. 2019, childhood', 'attrs' => 'maxlength="60"']); ?>
          <?php View::partial('field', ['name' => 'description', 'label' => 'Description', 'required' => true, 'class' => 'span-2', 'attrs' => 'maxlength="500"']); ?>
        </div>
        <div class="form-actions"><button class="btn btn-primary" type="submit">Save</button></div>
      </form>
    </details>
  <?php endif; ?>
</section>

<section class="card" id="vitals" style="margin-top:1rem" aria-labelledby="h-vit">
  <h2 id="h-vit">Vital signs</h2>
  <?php View::partial('vitals_table', ['vitals' => $vitals, 'patientId' => $pid]); ?>
  <?php if (can('vitals.record') && $writable): ?>
    <details class="add-panel" <?= isset(errors()['vitals']) ? 'open' : '' ?>><summary><?= icon('plus') ?> Record vital signs</summary>
      <?php View::partial('vitals_form', ['patientId' => $pid]); ?>
    </details>
  <?php endif; ?>
</section>

<section class="card" id="consultations" style="margin-top:1rem" aria-labelledby="h-con">
  <h2 id="h-con">Consultations</h2>
  <?php if (!$consultations): ?><p class="muted">No consultations yet.</p><?php else: ?>
    <div class="table-wrap"><table class="table">
      <thead><tr><th scope="col">Date</th><th scope="col">Ref</th><th scope="col">Clinician</th><th scope="col">Presenting complaint</th><th scope="col">Status</th></tr></thead>
      <tbody>
        <?php foreach ($consultations as $c): ?>
          <tr>
            <td style="white-space:nowrap"><?= e(fmt_datetime($c['started_at'])) ?></td>
            <td class="mono"><a href="<?= e(url('/consultations/' . (int) $c['id'])) ?>"><?= e($c['ref']) ?></a></td>
            <td>Dr <?= e($c['doctor_first'] . ' ' . $c['doctor_last']) ?></td>
            <td><?= e(mb_strimwidth((string) $c['presenting_complaint'], 0, 90, '…')) ?></td>
            <td><?= $c['status'] === 'draft' ? '<span class="badge badge-warn">Draft</span>' : '<span class="badge badge-ok">Signed</span>' ?><?= $c['amendment_count'] ? ' <span class="badge badge-info">Amended</span>' : '' ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
</section>

<section class="card" id="prescriptions" style="margin-top:1rem" aria-labelledby="h-rx">
  <h2 id="h-rx">Prescriptions</h2>
  <?php View::partial('rx_list', ['prescriptions' => $prescriptions]); ?>
</section>

<section class="card" id="lab" style="margin-top:1rem" aria-labelledby="h-lab">
  <h2 id="h-lab">Laboratory</h2>
  <?php if (!$labOrders): ?><p class="muted">No laboratory requests.</p><?php else: ?>
    <div class="table-wrap"><table class="table">
      <thead><tr><th scope="col">Requested</th><th scope="col">Ref</th><th scope="col">Tests</th><th scope="col">Priority</th><th scope="col">Status</th></tr></thead>
      <tbody>
        <?php foreach ($labOrders as $o): ?>
          <tr>
            <td style="white-space:nowrap"><?= e(fmt_datetime($o['created_at'])) ?></td>
            <td class="mono"><a href="<?= e(url('/lab/orders/' . (int) $o['id'])) ?>"><?= e($o['ref']) ?></a></td>
            <td><?= e($o['test_names']) ?></td>
            <td><?= e(LabService::PRIORITIES[$o['priority']]) ?></td>
            <td><span class="badge <?= $labStatus[$o['status']] ?>"><?= e(ucfirst(str_replace('_', ' ', $o['status']))) ?></span>
              <span class="small muted"><?= (int) $o['verified_count'] ?>/<?= (int) $o['test_count'] ?> verified</span></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
</section>

<section class="card" id="plans" style="margin-top:1rem" aria-labelledby="h-plan">
  <h2 id="h-plan">Treatment plans</h2>
  <?php View::partial('plan_list', ['plans' => $plans, 'patientId' => $pid, 'canWrite' => $canWrite]); ?>
  <?php if ($canWrite): ?>
    <details class="add-panel"><summary><?= icon('plus') ?> Add treatment plan</summary>
      <?php View::partial('plan_form', ['patientId' => $pid]); ?>
    </details>
  <?php endif; ?>
</section>

<section class="card" id="notes" style="margin-top:1rem" aria-labelledby="h-notes">
  <h2 id="h-notes">Clinical notes</h2>
  <?php View::partial('note_list', ['notes' => $notes, 'patientId' => $pid]); ?>
  <?php if ($canNurse): ?>
    <details class="add-panel"><summary><?= icon('plus') ?> Add note</summary>
      <?php View::partial('note_form', ['patientId' => $pid]); ?>
    </details>
  <?php endif; ?>
</section>
