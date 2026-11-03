<?php
use MediFlow\Clinical\LabService;
use MediFlow\Services\PatientService;
$range = static function (array $r): string {
    if ($r['ref_low'] !== null || $r['ref_high'] !== null) {
        $fmt = static fn ($v) => $v === null ? '' : rtrim(rtrim((string) $v, '0'), '.');
        return trim($fmt($r['ref_low']) . ' – ' . $fmt($r['ref_high']));
    }
    return (string) ($r['reference_text'] ?? '');
};
$pending = array_filter($results, static fn ($r) => in_array($r['status'], ['pending', 'entered'], true));
?>
<?php MediFlow\Core\View::partial('print_header', ['title' => 'Laboratory report', 'ref' => $o['ref'], 'date' => $o['created_at']]); ?>
<dl class="kv print-kv">
  <dt>Patient</dt><dd><?= e($o['patient_first'] . ' ' . $o['patient_last']) ?> (<?= e($o['patient_no']) ?>)</dd>
  <dt>Sex / age</dt><dd><?= e(PatientService::SEX[$o['patient_sex']]) ?><?= $o['patient_dob'] ? ' · ' . age_from_dob($o['patient_dob']) . ' yrs' : '' ?></dd>
  <dt>Requested by</dt><dd>Dr <?= e($o['requester_first'] . ' ' . $o['requester_last']) ?> · <?= e(LabService::PRIORITIES[$o['priority']]) ?></dd>
  <dt>Sample collected</dt><dd><?= e(fmt_datetime($o['collected_at'])) ?></dd>
</dl>
<?php if ($pending): ?><p class="alert alert-warning">Interim report: <?= count($pending) ?> test(s) not yet verified are not shown.</p><?php endif; ?>
<table class="table">
  <thead><tr><th scope="col">Test</th><th scope="col">Result</th><th scope="col">Unit</th><th scope="col">Reference</th><th scope="col">Flag</th></tr></thead>
  <tbody>
    <?php foreach ($results as $r): if ($r['status'] !== 'verified') { continue; } ?>
      <tr>
        <td><?= e($r['test_name']) ?><?= $r['amended'] ? ' <em>(amended)</em>' : '' ?><?= $r['comment'] ? '<div class="small">' . e($r['comment']) . '</div>' : '' ?></td>
        <td><strong><?= e($r['result_value']) ?></strong></td>
        <td><?= e($r['unit'] ?? '') ?></td>
        <td><?= e($range($r)) ?></td>
        <td><?= $r['flag'] && $r['flag'] !== 'normal' ? '<strong>' . e(LabService::FLAG_LABELS[$r['flag']]) . '</strong>' : '' ?></td>
      </tr>
    <?php endforeach; ?>
  </tbody>
</table>
<p class="small" style="margin-top:1rem">Verified by: <?= e(implode(', ', array_unique(array_filter(array_column(array_filter($results, static fn ($r) => $r['status'] === 'verified'), 'verified_by_name'))))) ?></p>
<p class="signature-line">Laboratory scientist: ______________________________</p>
