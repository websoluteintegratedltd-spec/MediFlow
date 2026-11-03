<?php
use MediFlow\Clinical\ClinicalService;
use MediFlow\Clinical\PrescriptionService;
use MediFlow\Core\View;

$pid = (int) $p['id'];
$row = static function (int $n, array $v): string {
    $routes = '';
    foreach (PrescriptionService::ROUTES as $k => $l) {
        $routes .= '<option value="' . e($k) . '"' . (($v['route'] ?? 'oral') === $k ? ' selected' : '') . '>' . e($l) . '</option>';
    }
    $f = static fn (string $k, string $label, string $ph = '', string $extra = '') =>
        '<div class="field"><label for="rx-' . $n . '-' . $k . '">' . $label . '</label><input class="input" id="rx-' . $n . '-' . $k . '" name="items[' . $n . '][' . $k . ']" value="' . e($v[$k] ?? '') . '" placeholder="' . e($ph) . '" ' . $extra . '></div>';
    return '<fieldset class="rx-row" data-row><legend>Medicine ' . ($n + 1) . '</legend><div class="rx-grid">'
        . $f('drug_name', 'Medicine <span class="req" aria-hidden="true">*</span>', 'Generic name', 'maxlength="150" autocomplete="off"')
        . $f('strength', 'Strength', 'e.g. 500 mg', 'maxlength="60"')
        . $f('dosage_form', 'Form', 'tablet, syrup…', 'maxlength="40"')
        . $f('dose', 'Dose <span class="req" aria-hidden="true">*</span>', 'e.g. 1 tablet', 'maxlength="60"')
        . '<div class="field"><label for="rx-' . $n . '-route">Route <span class="req" aria-hidden="true">*</span></label><select class="input" id="rx-' . $n . '-route" name="items[' . $n . '][route]">' . $routes . '</select></div>'
        . $f('frequency', 'Frequency <span class="req" aria-hidden="true">*</span>', 'e.g. 8-hourly', 'maxlength="60"')
        . $f('duration', 'Duration', 'e.g. 5 days', 'maxlength="60"')
        . $f('quantity', 'Quantity', 'e.g. 15 tablets', 'maxlength="40"')
        . '<div class="field span-2">' . substr($f('instructions', 'Instructions', 'e.g. after meals', 'maxlength="255"'), strlen('<div class="field">'))
        . '</div></fieldset>';
};
?>
<div class="page-head">
  <div><h1>New prescription</h1><p><?= $consultation ? 'For consultation <a class="mono" href="' . e(url('/consultations/' . (int) $consultation['id'])) . '">' . e($consultation['ref']) . '</a>' : 'Not linked to a consultation' ?></p></div>
  <a class="btn btn-ghost" href="<?= e(url($consultation ? '/consultations/' . (int) $consultation['id'] : '/patients/' . $pid . '/clinical')) ?>">Cancel</a>
</div>
<?php View::partial('patient_strip', ['p' => $p]); ?>
<?php View::partial('allergy_banner', ['allergies' => $allergies]); ?>

<form method="post" action="<?= e(url('/patients/' . $pid . '/prescriptions')) ?>" novalidate>
  <?= csrf_field() ?>
  <?php if ($consultation): ?><input type="hidden" name="consultation_id" value="<?= (int) $consultation['id'] ?>"><?php endif; ?>

  <?php if ($conflict): ?>
    <section class="card allergy-conflict" role="alert" aria-labelledby="h-conf">
      <h2 id="h-conf"><?= icon('alert') ?> Allergy alert</h2>
      <ul>
        <?php foreach ($conflict as $m): ?>
          <li><strong><?= e($m['drug']) ?></strong> matches recorded allergy <strong><?= e($m['allergen']) ?></strong> (<?= e(ClinicalService::SEVERITY[$m['severity']] ?? $m['severity']) ?><?= $m['reaction'] ? ' — ' . e($m['reaction']) : '' ?>).</li>
        <?php endforeach; ?>
      </ul>
      <p class="small">Change the medicine, or give a clinical reason to prescribe anyway. The override is recorded on the prescription and in the audit log.</p>
      <div class="field"><label for="f-override">Reason to prescribe despite the alert</label><input class="input" id="f-override" name="override_reason" maxlength="255" minlength="5" placeholder="e.g. Allergy history reviewed with patient; tolerated previously"></div>
    </section>
  <?php endif; ?>

  <section class="card" style="margin-top:1rem">
    <div id="rx-rows">
      <?php foreach ($items as $i => $it): ?><?= $row($i, is_array($it) ? $it : []) ?><?php endforeach; ?>
    </div>
    <button type="button" class="btn btn-ghost btn-sm" data-add-row="rx-template" data-target="rx-rows"><?= icon('plus') ?> Add another medicine</button>
    <template id="rx-template"><?= $row(999, []) ?></template>
    <div class="field" style="margin-top:1rem"><label for="f-notes">Notes to pharmacist</label><input class="input" id="f-notes" name="notes" maxlength="255" value="<?= e($notes) ?>"></div>
    <p class="hint">The allergy check matches medicine names against recorded allergies only. It does not detect drug classes, cross-sensitivity or interactions — clinical judgement is still required.</p>
    <div class="form-actions"><button class="btn btn-primary" type="submit"><?= icon('pill') ?> Issue prescription</button></div>
  </section>
</form>
<script nonce="<?= e(nonce()) ?>">
  // Template rows use index 999 server-side; app.js swaps it for the next index.
  (function () { var t = document.getElementById('rx-template'); t.innerHTML = t.innerHTML.replace(/999/g, '__N__').replace(/Medicine 1000/g, 'Medicine __NUM__'); })();
</script>
