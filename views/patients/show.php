<?php
use MediFlow\Core\View;
use MediFlow\Services\AppointmentService;
use MediFlow\Services\DocumentService;
use MediFlow\Services\PatientService;

$age = age_from_dob($p['date_of_birth']);
$statusBadge = ['active' => 'badge-ok', 'deceased' => 'badge-muted', 'archived' => 'badge-warn'];
$fmtDate = static fn (?string $d) => $d ? (new DateTimeImmutable($d))->format((string) setting('locale.date_format', 'd M Y')) : '—';
$id = (int) $p['id'];
?>
<div class="page-head">
  <div>
    <h1><?= e(trim($p['first_name'] . ' ' . ($p['middle_name'] ?? '') . ' ' . $p['last_name'])) ?></h1>
    <p><span class="mono"><?= e($p['patient_no']) ?></span> · <?= e(PatientService::SEX[$p['sex']]) ?><?= $age !== null ? ' · ' . ($p['dob_estimated'] ? 'about ' : '') . $age . ' yrs' : '' ?>
      · <span class="badge <?= $statusBadge[$p['status']] ?>"><?= e(PatientService::STATUS[$p['status']]) ?></span></p>
  </div>
  <div style="display:flex;gap:.5rem;flex-wrap:wrap">
    <?php if (can('clinical.view')): ?>
      <a class="btn btn-primary" href="<?= e(url('/patients/' . $id . '/clinical')) ?>"><?= icon('stethoscope') ?> Clinical record</a>
    <?php endif; ?>
    <?php if ($p['status'] === 'active' && can('appointments.manage')): ?>
      <a class="btn btn-primary" href="<?= e(url('/appointments/new', ['patient' => $id])) ?>"><?= icon('calendar') ?> Book appointment</a>
    <?php endif; ?>
    <?php if ($p['status'] === 'active' && can('inpatient.admit') && empty($admission)): ?>
      <a class="btn btn-ghost" href="<?= e(url('/patients/' . $id . '/admit')) ?>"><?= icon('bed') ?> Admit</a>
    <?php endif; ?>
    <?php if (can('documents.issue')): ?>
      <a class="btn btn-ghost" href="<?= e(url('/patients/' . $id . '/letters/new')) ?>"><?= icon('file') ?> Letters &amp; certificates</a>
    <?php endif; ?>
    <?php if ($p['status'] !== 'archived' && can('patients.edit')): ?>
      <a class="btn btn-ghost" href="<?= e(url('/patients/' . $id . '/edit')) ?>"><?= icon('edit') ?> Edit</a>
    <?php endif; ?>
  </div>
</div>

<?php if (!empty($admission)): ?>
  <div class="alert alert-info" role="status"><?= icon('bed') ?><div><strong>Currently admitted</strong> — <?= e($admission['ward_name']) ?><?= $admission['bed_label'] ? ', bed ' . e($admission['bed_label']) : '' ?> since <?= e(fmt_datetime($admission['admitted_at'])) ?>. <a href="<?= e(url('/inpatients/' . (int) $admission['id'])) ?>">Open admission <?= e($admission['ref']) ?></a></div></div>
<?php endif; ?>
<?php if (\MediFlow\Portal\PatientLink::pending($p)): ?>
  <section class="card" style="margin-bottom:1rem;border:1px solid var(--warn)" id="identity" aria-labelledby="h-identity">
    <h2 id="h-identity" style="margin-top:0"><?= icon('alert') ?> Online registration — identity not yet confirmed</h2>
    <p>This person created their own account on <?= e(fmt_datetime($p['created_at'])) ?>. Check photo ID in person before relying on these details.</p>
    <?php if (can('patients.edit')): ?>
      <div class="grid grid-2">
        <form method="post" action="<?= e(url('/patients/' . $id . '/identity/confirm')) ?>">
          <?= csrf_field() ?>
          <h3 style="font-size:.95rem">New patient</h3>
          <div class="field"><label for="f-ev1">Photo ID checked</label><input class="input" id="f-ev1" name="evidence" maxlength="80" required placeholder="e.g. National ID card"></div>
          <button class="btn btn-primary" type="submit">Confirm identity</button>
        </form>
        <form method="post" action="<?= e(url('/patients/' . $id . '/identity/link')) ?>" data-confirm="Move this online account to the existing record and archive this duplicate?">
          <?= csrf_field() ?>
          <h3 style="font-size:.95rem">Already a patient here</h3>
          <div class="field"><label for="f-exno">Their existing patient number</label><input class="input mono" id="f-exno" name="existing_no" maxlength="30" required placeholder="e.g. MF-000123"></div>
          <div class="field"><label for="f-ev2">Photo ID checked</label><input class="input" id="f-ev2" name="evidence" maxlength="80" required placeholder="e.g. Driver's licence"></div>
          <button class="btn btn-ghost" type="submit">Link to existing record</button>
        </form>
      </div>
    <?php endif; ?>
  </section>
<?php endif; ?>
<?php if ($p['status'] === 'archived'): ?>
  <div class="alert alert-warning"><?= icon('archive') ?><div>Archived <?= e(fmt_datetime($p['archived_at'])) ?> by <?= e($p['archived_by_name'] ?? 'unknown') ?>. Reason: <?= e($p['archive_reason']) ?>. The record is retained and hidden from normal searches.</div></div>
<?php endif; ?>

<div class="grid grid-2">
  <section class="card" aria-labelledby="h-demo">
    <h2 id="h-demo">Demographics</h2>
    <dl class="kv">
      <dt>Date of birth</dt><dd><?= e($fmtDate($p['date_of_birth'])) ?><?= $p['dob_estimated'] ? ' <span class="badge badge-muted">estimated</span>' : '' ?></dd>
      <dt>Phone</dt><dd><?= e($p['phone'] ?? '—') ?></dd>
      <dt>Email</dt><dd><?= e($p['email'] ?? '—') ?></dd>
      <dt>Address</dt><dd><?= e(implode(', ', array_filter([$p['address'], $p['city'], $p['state']]))) ?: '—' ?></dd>
      <dt>Registered</dt><dd><?= e(fmt_datetime($p['created_at'])) ?><?= $p['registered_by_name'] ? ' by ' . e($p['registered_by_name']) : '' ?></dd>
    </dl>
  </section>
  <section class="card" aria-labelledby="h-contacts">
    <h2 id="h-contacts">Next of kin &amp; emergency contact</h2>
    <?php if (!$contacts): ?>
      <p class="muted">No contacts recorded.<?= can('patients.edit') && $p['status'] !== 'archived' ? ' <a href="' . e(url('/patients/' . $id . '/edit')) . '">Add contacts</a>' : '' ?></p>
    <?php else: ?>
      <ul class="list">
        <?php foreach (['next_of_kin' => 'Next of kin', 'emergency' => 'Emergency contact'] as $type => $label): if (empty($contacts[$type])) { continue; } $c = $contacts[$type]; ?>
          <li><span><span class="muted small"><?= $label ?></span><br><strong><?= e($c['name']) ?></strong><?= $c['relationship'] ? ' <span class="muted">(' . e($c['relationship']) . ')</span>' : '' ?></span>
            <a href="tel:<?= e(preg_replace('/[^\d+]/', '', $c['phone'])) ?>"><?= icon('phone') ?> <?= e($c['phone']) ?></a></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>
</div>

<?php if ($appointments !== null): ?>
  <section class="card" style="margin-top:1rem" aria-labelledby="h-appts">
    <div class="card-head"><h2 id="h-appts"><?= icon('calendar') ?> Appointments &amp; visits</h2></div>
    <?php if (!$appointments): ?>
      <div class="empty"><?= icon('calendar') ?><p>No appointments yet.</p></div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th scope="col">Date</th><th scope="col">Doctor</th><th scope="col">Department</th><th scope="col">Type</th><th scope="col">Status</th></tr></thead>
          <tbody>
            <?php foreach ($appointments as $a): ?>
              <tr>
                <td><a href="<?= e(url('/appointments/' . (int) $a['id'])) ?>"><?= e(fmt_datetime($a['starts_at'])) ?></a></td>
                <td>Dr <?= e($a['doctor_first'] . ' ' . $a['doctor_last']) ?></td>
                <td><?= e($a['department_name'] ?? '—') ?></td>
                <td><?= e(AppointmentService::TYPES[$a['type']]) ?></td>
                <td><?php View::partial('appt_status', ['status' => $a['status']]); ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
<?php endif; ?>

<?php if ($invoices !== null): ?>
  <section class="card" style="margin-top:1rem" id="billing" aria-labelledby="h-bill">
    <div class="card-head"><h2 id="h-bill"><?= icon('billing') ?> Billing</h2>
      <?php if (can('billing.manage') && $p['status'] !== 'archived'): ?>
        <form method="post" action="<?= e(url('/patients/' . $id . '/invoices')) ?>"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit">Open current bill</button></form>
      <?php endif; ?></div>
    <?php if (!$invoices): ?><p class="muted">No invoices.</p><?php else:
        $owing = array_sum(array_map(static fn ($i) => in_array($i['status'], ['issued', 'partially_paid'], true) ? (int) $i['balance_minor'] : 0, $invoices)); ?>
      <?php if ($owing > 0): ?><div class="alert alert-warning"><?= icon('alert') ?><div>Outstanding balance: <strong><?= e(money($owing)) ?></strong></div></div><?php endif; ?>
      <div class="table-wrap"><table class="table">
        <thead><tr><th scope="col">Invoice</th><th scope="col">Date</th><th scope="col" class="num">Total</th><th scope="col" class="num">Balance</th><th scope="col">Status</th></tr></thead>
        <tbody><?php foreach ($invoices as $i): ?>
          <tr><td class="mono"><a href="<?= e(url('/billing/invoices/' . (int) $i['id'])) ?>"><?= e($i['invoice_no']) ?></a></td>
            <td class="small"><?= e(fmt_datetime($i['issued_at'] ?? $i['created_at'], false)) ?></td>
            <td class="num"><?= e(money($i['total_minor'])) ?></td>
            <td class="num"><?= e(money($i['status'] === 'cancelled' ? 0 : $i['balance_minor'])) ?></td>
            <td><?= e(MediFlow\Billing\BillingService::STATUS[$i['status']]) ?></td></tr>
        <?php endforeach; ?></tbody>
      </table></div>
    <?php endif; ?>
  </section>
<?php endif; ?>

<?php if ($records !== null): ?>
  <section class="card" style="margin-top:1rem" id="records" aria-labelledby="h-records">
    <div class="card-head"><h2 id="h-records"><?= icon('file') ?> Records department</h2>
      <span style="display:flex;gap:.5rem;flex-wrap:wrap">
        <?php if ($records['total'] > count($records['rows'])): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('/records', ['patient' => $id])) ?>">All <?= (int) $records['total'] ?></a><?php endif; ?>
        <?php if (can('records.manage') && $p['status'] !== 'archived'): ?><a class="btn btn-primary btn-sm" href="<?= e(url('/records/new', ['patient' => $id])) ?>"><?= icon('plus') ?> Add record</a><?php endif; ?>
      </span></div>
    <?php if (!$records['rows']): ?>
      <p class="muted">No records filed for this patient.</p>
    <?php else: ?>
      <ul class="list"><?php foreach ($records['rows'] as $rec): ?>
        <li><span><a href="<?= e(url('/records/' . (int) $rec['id'])) ?>"><strong><?= e($rec['title']) ?></strong></a><?= $rec['confidentiality'] === 'restricted' ? ' <span class="badge badge-warn">Restricted</span>' : '' ?><br>
          <span class="small muted"><span class="mono"><?= e($rec['ref']) ?></span> · <?= e($rec['type_name']) ?> · <?= e($rec['record_date'] ?: fmt_datetime($rec['created_at'], false)) ?><?= (int) $rec['file_count'] ? ' · ' . (int) $rec['file_count'] . ' file' . ((int) $rec['file_count'] === 1 ? '' : 's') : '' ?></span></span></li>
      <?php endforeach; ?></ul>
    <?php endif; ?>
  </section>
<?php endif; ?>

<?php if ($documents !== null): ?>
  <section class="card" style="margin-top:1rem" id="documents" aria-labelledby="h-docs">
    <h2 id="h-docs"><?= icon('file') ?> Documents</h2>
    <?php if (!$documents): ?>
      <p class="muted">No documents uploaded.</p>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th scope="col">Title</th><th scope="col">Category</th><th scope="col">Size</th><th scope="col">Uploaded</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
          <tbody>
            <?php foreach ($documents as $d): $base = '/patients/' . $id . '/documents/' . (int) $d['id']; ?>
              <tr>
                <td><strong><?= e($d['title']) ?></strong><div class="muted small"><?= e($d['original_name']) ?></div></td>
                <td><?= e(DocumentService::CATEGORIES[$d['category']] ?? $d['category']) ?></td>
                <td class="small"><?= e(number_format($d['size_bytes'] / 1024, 0)) ?> KB</td>
                <td class="small"><?= e(fmt_datetime($d['created_at'])) ?><div class="muted"><?= e($d['uploaded_by_name'] ?? '') ?></div></td>
                <td style="white-space:nowrap">
                  <a class="btn btn-ghost btn-sm" href="<?= e(url($base, ['view' => 1])) ?>" target="_blank" rel="noopener">View<span class="sr-only"> <?= e($d['title']) ?></span></a>
                  <a class="btn btn-ghost btn-sm" href="<?= e(url($base)) ?>"><?= icon('download') ?><span class="sr-only">Download <?= e($d['title']) ?></span></a>
                  <form method="post" action="<?= e(url($base . '/delete')) ?>" style="display:inline" data-confirm="Remove “<?= e($d['title']) ?>” from this record?">
                    <?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit">Remove<span class="sr-only"> <?= e($d['title']) ?></span></button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
    <?php if ($p['status'] !== 'archived'): ?>
      <form method="post" action="<?= e(url('/patients/' . $id . '/documents')) ?>" enctype="multipart/form-data" style="margin-top:1rem">
        <?= csrf_field() ?>
        <h3>Upload document</h3>
        <div class="form-grid">
          <div class="field">
            <label for="f-document">File <span class="req" aria-hidden="true">*</span></label>
            <input class="input" type="file" id="f-document" name="document" required accept="application/pdf,image/jpeg,image/png,image/webp" aria-describedby="f-document-hint">
            <p class="hint" id="f-document-hint">PDF, JPEG, PNG or WebP · max <?= (int) round($maxUpload / 1048576) ?> MB</p>
          </div>
          <?php View::partial('select', ['name' => 'category', 'label' => 'Category', 'options' => DocumentService::CATEGORIES, 'value' => 'other', 'required' => true]); ?>
          <?php View::partial('field', ['name' => 'title', 'label' => 'Title', 'hint' => 'Optional — defaults to the file name', 'attrs' => 'maxlength="150"']); ?>
        </div>
        <div class="form-actions"><button class="btn btn-primary" type="submit" data-loading="Uploading…"><span class="spinner" aria-hidden="true"></span><span data-label>Upload</span></button></div>
      </form>
    <?php endif; ?>
  </section>
<?php endif; ?>

<?php if ($portal !== false && \MediFlow\Portal\PortalAuth::enabled()): $pstat = $portal['status'] ?? null; ?>
  <section class="card" style="margin-top:1rem" id="portal" aria-labelledby="h-portal">
    <h2 id="h-portal"><?= icon('user') ?> Patient portal</h2>
    <p><?= match ($pstat) {
        null => 'No portal account.',
        'invited' => '<span class="badge badge-warn">Invited</span> Activation code issued' . ($portal['activation_expires'] ? '; expires ' . e(fmt_datetime($portal['activation_expires'])) : '') . '.',
        'active' => '<span class="badge badge-ok">Active</span> Last sign-in: ' . e(fmt_datetime($portal['last_login_at'])) . '.',
        'disabled' => '<span class="badge badge-muted">Disabled</span> ' . e($portal['disabled_reason'] ?? ''),
    } ?></p>
    <?php if ($p['status'] === 'active'): ?>
      <div class="form-actions" style="justify-content:flex-start">
        <form method="post" action="<?= e(url('/patients/' . $id . '/portal/invite')) ?>" <?= $pstat === 'active' ? 'data-confirm="Issue a new activation code? The patient\'s current password will stop working and they will be signed out."' : '' ?>>
          <?= csrf_field() ?><button class="btn btn-primary" type="submit"><?= $pstat === null ? 'Give portal access' : ($pstat === 'active' ? 'Reset access (new code)' : 'Issue new activation code') ?></button>
        </form>
        <?php if (in_array($pstat, ['invited', 'active'], true)): ?>
          <details class="entry-status"><summary>Disable access</summary>
            <form method="post" action="<?= e(url('/patients/' . $id . '/portal/disable')) ?>" data-confirm="Disable this patient's portal access?">
              <?= csrf_field() ?><label class="sr-only" for="pdr">Reason</label><input class="input" id="pdr" name="reason" required minlength="3" maxlength="255" placeholder="Reason">
              <button class="btn btn-ghost btn-sm" type="submit">Disable</button>
            </form>
          </details>
        <?php endif; ?>
      </div>
      <p class="small muted">Confirm the patient's identity before issuing a code. The code is shown once, on a printable slip.</p>
    <?php endif; ?>
  </section>
<?php endif; ?>

<?php if ($coverages !== null): ?>
  <section class="card" style="margin-top:1rem" id="insurance" aria-labelledby="h-insc">
    <h2 id="h-insc"><?= icon('umbrella') ?> Insurance / HMO cover</h2>
    <?php if (!$coverages): ?><p class="muted">No insurance recorded — the patient pays directly.</p><?php else: ?>
      <ul class="list"><?php foreach ($coverages as $c): ?>
        <li><span><strong><?= e($c['payer_name']) ?></strong> · <span class="mono"><?= e($c['member_no']) ?></span><?= $c['plan_name'] ? ' · ' . e($c['plan_name']) : '' ?> · <?= (int) $c['coverage_percent'] ?>%</span>
          <span class="small"><?= e(($c['valid_from'] ?: '…') . ' to ' . ($c['valid_to'] ?: '…')) ?> · <?= $c['status'] === 'active' ? '<span class="badge badge-ok">Active</span>' : '<span class="badge badge-muted">Ended</span>' ?>
          <?php if ($c['status'] === 'active' && can('insurance.manage')): ?><form method="post" action="<?= e(url('/coverage/' . (int) $c['id'] . '/end')) ?>" style="display:inline" data-confirm="End this cover?"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit">End</button></form><?php endif; ?></span></li>
      <?php endforeach; ?></ul>
    <?php endif; ?>
    <?php if (can('insurance.manage') && ($payersList = \MediFlow\Billing\InsuranceService::payers(true))): ?>
      <details class="add-panel"><summary><?= icon('plus') ?> Add cover</summary>
        <form method="post" action="<?= e(url('/patients/' . $id . '/coverage')) ?>">
          <?= csrf_field() ?>
          <div class="form-grid">
            <div class="field"><label for="f-cov-payer">Insurer</label><select class="input" id="f-cov-payer" name="payer_id" required><?php foreach ($payersList as $y): ?><option value="<?= (int) $y['id'] ?>"><?= e($y['name']) ?> (<?= (int) $y['default_coverage_percent'] ?>%)</option><?php endforeach; ?></select></div>
            <div class="field"><label for="f-cov-no">Membership / enrolee number</label><input class="input mono" id="f-cov-no" name="member_no" maxlength="60" required></div>
            <div class="field"><label for="f-cov-plan">Plan</label><input class="input" id="f-cov-plan" name="plan_name" maxlength="120"></div>
            <div class="field"><label for="f-cov-pct">Coverage % (blank = insurer default)</label><input class="input" id="f-cov-pct" name="coverage_percent" type="number" min="1" max="100"></div>
            <div class="field"><label for="f-cov-from">Valid from</label><input class="input" id="f-cov-from" name="valid_from" type="date"></div>
            <div class="field"><label for="f-cov-to">Valid until</label><input class="input" id="f-cov-to" name="valid_to" type="date"></div>
          </div>
          <div class="form-actions"><button class="btn btn-primary" type="submit">Add cover</button></div>
        </form>
      </details>
    <?php elseif (can('insurance.manage')): ?><p class="small muted">Add insurers under <a href="<?= e(url('/insurance')) ?>">Insurance and HMOs</a> first.</p><?php endif; ?>
  </section>
<?php endif; ?>

<?php if (!empty($admissions)): ?>
  <section class="card" style="margin-top:1rem" aria-labelledby="h-adm">
    <h2 id="h-adm"><?= icon('bed') ?> Admissions</h2>
    <ul class="list"><?php foreach ($admissions as $ad): ?>
      <li><span><a class="mono" href="<?= e(url('/inpatients/' . (int) $ad['id'])) ?>"><?= e($ad['ref']) ?></a> · <?= e($ad['ward_name']) ?> · <?= e($ad['reason']) ?></span>
        <span class="small"><?= e(fmt_datetime($ad['admitted_at'], false)) ?><?= $ad['discharged_at'] ? ' → ' . e(fmt_datetime($ad['discharged_at'], false)) : '' ?> · <?= e($ad['status']) ?></span></li>
    <?php endforeach; ?></ul>
  </section>
<?php endif; ?>

<?php if ($dataRequests !== null): ?>
  <section class="card" style="margin-top:1rem" id="privacy" aria-labelledby="h-priv">
    <h2 id="h-priv"><?= icon('shield') ?> Information requests</h2>
    <?php if ($dataRequests): ?>
      <ul class="list"><?php foreach ($dataRequests as $r): ?>
        <li><span><a class="mono" href="<?= e(url('/privacy/requests/' . (int) $r['id'])) ?>"><?= e($r['ref']) ?></a> · <?= e(\MediFlow\Portal\PortalService::REQUEST_TYPES[$r['type']]) ?></span><span class="small"><?= e(str_replace('_', ' ', $r['status'])) ?> · due <?= e($r['due_date']) ?></span></li>
      <?php endforeach; ?></ul>
    <?php else: ?><p class="muted">None.</p><?php endif; ?>
    <?php if (can('clinical.view')): ?>
      <details class="add-panel"><summary><?= icon('download') ?> Export this patient's information (JSON)</summary>
        <form method="post" action="<?= e(url('/patients/' . $id . '/export')) ?>">
          <?= csrf_field() ?>
          <p class="small muted">A complete machine-readable copy including clinical records, for an access or portability request. Verify the requester's identity first. The export is recorded in the audit log.</p>
          <div class="field"><label for="f-exp-reason">Request reference / reason <span class="req" aria-hidden="true">*</span></label><input class="input" id="f-exp-reason" name="reason" required minlength="5" maxlength="120" placeholder="e.g. DSR-00012 — ID checked in person"></div>
          <div class="form-actions"><button class="btn btn-primary" type="submit">Download export</button></div>
        </form>
      </details>
    <?php endif; ?>
    <details class="add-panel"><summary><?= icon('plus') ?> Log a request made in person, by phone or letter</summary>
      <form method="post" action="<?= e(url('/patients/' . $id . '/data-requests')) ?>" novalidate>
        <?= csrf_field() ?>
        <div class="form-grid">
          <?php View::partial('select', ['name' => 'type', 'label' => 'Type', 'options' => \MediFlow\Portal\PortalService::REQUEST_TYPES, 'required' => true]); ?>
          <?php View::partial('select', ['name' => 'channel', 'label' => 'Received by', 'options' => ['in_person' => 'In person', 'phone' => 'Phone', 'email' => 'Email', 'letter' => 'Letter']]); ?>
          <div class="field span-2"><label for="f-dr-details">Details</label><textarea class="input" id="f-dr-details" name="details" rows="3" maxlength="5000" required></textarea></div>
        </div>
        <div class="form-actions"><button class="btn btn-primary" type="submit">Log request</button></div>
      </form>
    </details>
  </section>
<?php endif; ?>

<?php if ($consents !== null): ?>
  <section class="card" style="margin-top:1rem" id="consents" aria-labelledby="h-cons">
    <h2 id="h-cons"><?= icon('check') ?> Communication consents</h2>
    <p class="small muted">Optional uses only. Treatment never depends on these choices.</p>
    <form method="post" action="<?= e(url('/patients/' . $id . '/consents')) ?>">
      <?= csrf_field() ?>
      <?php foreach (\MediFlow\Privacy\Consents::PURPOSES as $key => [$label, $desc]): $c = $consents[$key]; ?>
        <div class="check"><input type="checkbox" id="c-<?= e($key) ?>" name="consent_<?= e($key) ?>" value="1" <?= $c['granted'] ? 'checked' : '' ?>>
          <label for="c-<?= e($key) ?>"><strong><?= e($label) ?></strong><br><span class="small muted"><?= e($desc) ?> <?= $c['at'] ? '(' . ($c['granted'] ? 'given' : 'withdrawn') . ' ' . e(fmt_datetime($c['at'], false)) . ' via ' . e(str_replace('_', ' ', (string) $c['method'])) . ')' : '(never asked)' ?></span></label></div>
      <?php endforeach; ?>
      <div class="form-grid" style="margin-top:.75rem">
        <?php View::partial('select', ['name' => 'method', 'label' => 'How the patient told us', 'options' => ['in_person' => 'In person', 'paper' => 'Signed paper form', 'phone' => 'Phone']]); ?>
        <div class="field"><label for="f-cons-notes">Note (optional)</label><input class="input" id="f-cons-notes" name="notes" maxlength="255"></div>
      </div>
      <div class="form-actions"><button class="btn btn-primary" type="submit">Record choices</button></div>
    </form>
    <?php if ($consentLog): ?>
      <details style="margin-top:.75rem"><summary>Consent history (<?= count($consentLog) ?>)</summary>
        <ul class="list"><?php foreach ($consentLog as $l): ?>
          <li><span><?= e(\MediFlow\Privacy\Consents::PURPOSES[$l['purpose']][0] ?? $l['purpose']) ?>: <strong><?= $l['granted'] ? 'given' : 'withdrawn' ?></strong></span><span class="small"><?= e(fmt_datetime($l['created_at'])) ?> · <?= e(str_replace('_', ' ', $l['method'])) ?><?= $l['recorded_by_name'] ? ' · ' . e($l['recorded_by_name']) : '' ?></span></li>
        <?php endforeach; ?></ul>
      </details>
    <?php endif; ?>
  </section>
<?php endif; ?>

<?php if (can('patients.archive')): ?>
  <section class="card" style="margin-top:1rem" aria-labelledby="h-rec">
    <h2 id="h-rec">Record management</h2>
    <p class="muted small">Patient records are never deleted from MediFlow. Archiving hides a record (e.g. a duplicate) while retaining it for medical-records retention obligations.</p>
    <?php if ($p['status'] === 'archived'): ?>
      <form method="post" action="<?= e(url('/patients/' . $id . '/restore')) ?>" data-confirm="Restore this patient record?">
        <?= csrf_field() ?><button class="btn btn-ghost" type="submit"><?= icon('refresh') ?> Restore record</button>
      </form>
    <?php else: ?>
      <div class="grid grid-2">
        <form method="post" action="<?= e(url('/patients/' . $id . '/archive')) ?>" data-confirm="Archive this patient record? It will be hidden from normal searches.">
          <?= csrf_field() ?>
          <?php View::partial('field', ['name' => 'reason', 'label' => 'Reason for archiving', 'required' => true, 'hint' => 'e.g. Duplicate of MF-000123', 'attrs' => 'maxlength="255"']); ?>
          <div class="form-actions" style="justify-content:flex-start"><button class="btn btn-ghost" type="submit"><?= icon('archive') ?> Archive record</button></div>
        </form>
        <?php if ($p['status'] === 'active'): ?>
          <form method="post" action="<?= e(url('/patients/' . $id . '/deceased')) ?>" data-confirm="Mark this patient as deceased? This prevents new appointments.">
            <?= csrf_field() ?><input type="hidden" name="confirm" value="1">
            <p class="small muted">Record a death so that reminders and future bookings stop.</p>
            <button class="btn btn-ghost" type="submit">Mark as deceased</button>
          </form>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </section>
<?php endif; ?>
