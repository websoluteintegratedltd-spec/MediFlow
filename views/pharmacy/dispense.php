<?php
use MediFlow\Clinical\PrescriptionService;
use MediFlow\Core\View;

$open = in_array($rx['status'], ['active', 'partially_dispensed'], true);
/** Suggest the catalogue item whose generic name matches the prescribed drug. */
$suggest = static function (array $item) use ($medicines): ?int {
    if ($item['medicine_id']) {
        return (int) $item['medicine_id'];
    }
    $drug = mb_strtolower($item['drug_name']);
    foreach ($medicines as $m) {
        if (str_contains($drug, mb_strtolower($m['generic_name'])) && (!$item['strength'] || !$m['strength'] || mb_strtolower(str_replace(' ', '', $m['strength'])) === mb_strtolower(str_replace(' ', '', $item['strength'])))) {
            return (int) $m['id'];
        }
    }
    return null;
};
?>
<div class="page-head">
  <div><h1>Dispense <span class="mono"><?= e($rx['ref']) ?></span></h1>
    <p>Prescribed by Dr <?= e($rx['prescriber_first'] . ' ' . $rx['prescriber_last']) ?> · <?= e(fmt_datetime($rx['created_at'])) ?> · status: <strong><?= e(str_replace('_', ' ', $rx['status'])) ?></strong></p></div>
  <div style="display:flex;gap:.5rem;flex-wrap:wrap">
    <a class="btn btn-ghost" href="<?= e(url('/prescriptions/' . (int) $rx['id'], ['print' => 1])) ?>" target="_blank" rel="noopener"><?= icon('file') ?> Prescription</a>
    <a class="btn btn-ghost" href="<?= e(url('/pharmacy')) ?>">Queue</a>
  </div>
</div>
<?php View::partial('patient_strip', ['p' => $rx]); ?>
<?php View::partial('allergy_banner', ['allergies' => $allergies]); ?>
<?php if ($rx['allergy_override_reason']): ?><div class="alert alert-warning"><?= icon('alert') ?><div><strong>Prescribed despite an allergy alert.</strong> Prescriber's reason: <?= e($rx['allergy_override_reason']) ?>. Confirm with the prescriber if in doubt.</div></div><?php endif; ?>
<?php if ($rx['status'] === 'cancelled'): ?><div class="alert alert-error"><?= icon('x') ?><div><strong>Cancelled — do not dispense.</strong> <?= e($rx['cancel_reason']) ?></div></div><?php endif; ?>
<?php if ($rx['notes']): ?><div class="alert alert-info"><?= icon('info') ?><div>Note from prescriber: <?= e($rx['notes']) ?></div></div><?php endif; ?>

<?php if ($open): ?>
  <form method="post" action="<?= e(url('/pharmacy/dispense/' . (int) $rx['id'])) ?>" novalidate>
    <?= csrf_field() ?>
    <section class="card">
      <h2>Medicines</h2>
      <?php if (!$medicines): ?><div class="alert alert-warning"><?= icon('alert') ?><div>The medicine catalogue is empty. Add medicines and receive stock first.</div></div><?php endif; ?>
      <?php foreach ($rx['items'] as $it): $iid = (int) $it['id']; $done = (int) ($dispensed[$iid] ?? 0); $sel = $suggest($it); ?>
        <fieldset class="rx-row">
          <legend><?= e($it['drug_name']) ?> <?= e($it['strength'] ?? '') ?></legend>
          <p class="small"><?= e($it['dose']) ?> · <?= e(PrescriptionService::ROUTES[$it['route']] ?? $it['route']) ?> · <?= e($it['frequency']) ?><?= $it['duration'] ? ' · ' . e($it['duration']) : '' ?><?= $it['quantity'] ? ' · <strong>Qty prescribed: ' . e($it['quantity']) . '</strong>' : '' ?><?= $it['instructions'] ? '<br>' . e($it['instructions']) : '' ?></p>
          <?php if ($done): ?><p class="small"><span class="badge badge-info">Already dispensed: <?= $done ?></span></p><?php endif; ?>
          <div class="rx-grid">
            <div class="field span-2"><label for="m<?= $iid ?>">Stock item</label>
              <select class="input" id="m<?= $iid ?>" name="lines[<?= $iid ?>][medicine_id]"><option value="">Select…</option>
                <?php foreach ($medicines as $m): $u = (int) $usable[(int) $m['id']]; ?>
                  <option value="<?= (int) $m['id'] ?>" <?= $sel === (int) $m['id'] ? 'selected' : '' ?> <?= $u === 0 ? 'disabled' : '' ?>><?= e($m['generic_name'] . ' ' . ($m['strength'] ?? '') . ' ' . ($m['dosage_form'] ?? '')) ?> — <?= $u ?> <?= e($m['unit']) ?> in date · <?= e(money($m['price_minor'])) ?></option>
                <?php endforeach; ?>
              </select></div>
            <div class="field"><label for="q<?= $iid ?>">Quantity to dispense now</label><input class="input" type="number" id="q<?= $iid ?>" name="lines[<?= $iid ?>][quantity]" min="0" max="10000" inputmode="numeric" placeholder="0 = skip"></div>
          </div>
        </fieldset>
      <?php endforeach; ?>
      <div class="field"><label for="f-notes">Counselling / notes</label><input class="input" id="f-notes" name="notes" maxlength="255" value="<?= e(old('notes')) ?>" placeholder="e.g. Counselled on dosing; take after meals"></div>
      <div class="check" style="margin-top:1rem"><input type="checkbox" id="f-complete" name="complete" value="1"><label for="f-complete">This completes the prescription (nothing more will be dispensed against it)</label></div>
      <p class="hint">Stock is taken from the batch that expires first. Expired, quarantined and recalled batches are never used.</p>
      <div class="form-actions"><button class="btn btn-primary" type="submit" data-loading="Dispensing…"><span class="spinner" aria-hidden="true"></span><span data-label><?= icon('pill') ?> Dispense</span></button></div>
    </section>
  </form>
<?php endif; ?>

<section class="card" style="margin-top:1rem">
  <h2>Dispensing history</h2>
  <?php if (!$history): ?><p class="muted">Nothing dispensed yet.</p><?php else: ?>
    <?php foreach ($history as $d): ?>
      <article class="note">
        <header class="small muted"><span class="mono"><?= e($d['ref']) ?></span> · <?= e(fmt_datetime($d['created_at'])) ?> · <?= e($d['dispensed_by_name']) ?><?= $d['notes'] ? ' · ' . e($d['notes']) : '' ?></header>
        <ul class="small" style="margin:.4rem 0 0">
          <?php foreach ($d['items'] as $i): ?><li><?= (int) $i['quantity'] ?> × <?= e($i['generic_name'] . ' ' . ($i['strength'] ?? '')) ?> — batch <span class="mono"><?= e($i['batch_no']) ?></span>, exp <?= e($i['expiry_date']) ?></li><?php endforeach; ?>
        </ul>
      </article>
    <?php endforeach; ?>
  <?php endif; ?>
</section>
