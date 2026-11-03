<?php
use MediFlow\Clinical\PrescriptionService;
use MediFlow\Core\View;

$printing = ($_GET['print'] ?? '') === '1';
$badge = ['active' => 'badge-info', 'partially_dispensed' => 'badge-warn', 'dispensed' => 'badge-ok', 'cancelled' => 'badge-muted'];
?>
<?php if (!$printing): ?>
  <div class="page-head">
    <div><h1>Prescription <span class="mono"><?= e($rx['ref']) ?></span></h1>
      <p><span class="badge <?= $badge[$rx['status']] ?>"><?= e(ucfirst(str_replace('_', ' ', $rx['status']))) ?></span> · issued <?= e(fmt_datetime($rx['created_at'])) ?>
        <?= $rx['consultation_ref'] ? ' · <a class="mono" href="' . e(url('/consultations/' . (int) $rx['consultation_id'])) . '">' . e($rx['consultation_ref']) . '</a>' : '' ?></p></div>
    <?php if ($rx['status'] !== 'cancelled'): ?><a class="btn btn-ghost" href="<?= e(url('/prescriptions/' . (int) $rx['id'], ['print' => 1])) ?>" target="_blank" rel="noopener"><?= icon('file') ?> Print</a><?php endif; ?>
  </div>
  <?php View::partial('patient_strip', ['p' => $rx]); ?>
  <?php View::partial('allergy_banner', ['allergies' => $allergies]); ?>
<?php else: ?>
  <?php View::partial('print_header', ['title' => 'Prescription', 'ref' => $rx['ref'], 'date' => $rx['created_at']]); ?>
  <dl class="kv print-kv">
    <dt>Patient</dt><dd><?= e($rx['patient_first'] . ' ' . $rx['patient_last']) ?> (<?= e($rx['patient_no']) ?>)</dd>
    <dt>Sex / age</dt><dd><?= e(MediFlow\Services\PatientService::SEX[$rx['patient_sex']]) ?><?= $rx['patient_dob'] ? ' · ' . age_from_dob($rx['patient_dob']) . ' yrs' : '' ?></dd>
    <dt>Allergies</dt><dd><?= $allergies ? e(implode(', ', array_column(array_filter($allergies, static fn ($a) => $a['status'] === 'active'), 'allergen'))) : 'None recorded' ?></dd>
  </dl>
<?php endif; ?>

<?php if ($rx['status'] === 'cancelled'): ?>
  <div class="alert alert-warning"><?= icon('x') ?><div>Cancelled <?= e(fmt_datetime($rx['cancelled_at'])) ?>: <?= e($rx['cancel_reason']) ?>. Do not dispense.</div></div>
<?php endif; ?>
<?php if ($rx['allergy_override_reason']): ?>
  <div class="alert alert-warning"><?= icon('alert') ?><div><strong>Issued despite an allergy alert.</strong> Prescriber's reason: <?= e($rx['allergy_override_reason']) ?></div></div>
<?php endif; ?>

<section class="<?= $printing ? '' : 'card' ?>">
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th scope="col">#</th><th scope="col">Medicine</th><th scope="col">Dose</th><th scope="col">Route</th><th scope="col">Frequency</th><th scope="col">Duration</th><th scope="col">Qty</th></tr></thead>
      <tbody>
        <?php foreach ($rx['items'] as $i => $it): ?>
          <tr>
            <td><?= $i + 1 ?></td>
            <td><strong><?= e($it['drug_name']) ?></strong> <?= e(trim(($it['strength'] ?? '') . ' ' . ($it['dosage_form'] ?? ''))) ?><?= $it['instructions'] ? '<div class="small muted">' . e($it['instructions']) . '</div>' : '' ?></td>
            <td><?= e($it['dose']) ?></td>
            <td><?= e(PrescriptionService::ROUTES[$it['route']] ?? $it['route']) ?></td>
            <td><?= e($it['frequency']) ?></td>
            <td><?= e($it['duration'] ?? '—') ?></td>
            <td><?= e($it['quantity'] ?? '—') ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php if ($rx['notes']): ?><p class="small" style="margin-top:.75rem"><strong>Notes:</strong> <?= e($rx['notes']) ?></p><?php endif; ?>
  <p class="small" style="margin-top:1rem">Prescriber: <strong>Dr <?= e($rx['prescriber_first'] . ' ' . $rx['prescriber_last']) ?></strong><?= $rx['prescriber_license'] ? ' · Licence ' . e($rx['prescriber_license']) : '' ?></p>
  <?php if ($printing): ?><p class="signature-line">Signature: ______________________________</p><?php endif; ?>
</section>

<?php if (!$printing && $rx['status'] === 'active' && can('clinical.prescribe')): ?>
  <section class="card" style="margin-top:1rem">
    <h2>Cancel prescription</h2>
    <form method="post" action="<?= e(url('/prescriptions/' . (int) $rx['id'] . '/cancel')) ?>" data-confirm="Cancel this prescription? It will be marked do-not-dispense.">
      <?= csrf_field() ?>
      <div class="form-grid"><?php View::partial('field', ['name' => 'reason', 'label' => 'Reason', 'required' => true, 'class' => 'span-2', 'attrs' => 'maxlength="255" minlength="3"']); ?></div>
      <div class="form-actions"><button class="btn btn-ghost" type="submit">Cancel prescription</button></div>
    </form>
  </section>
<?php endif; ?>
