<?php
use MediFlow\Core\View;
$supplierOpts = [];
foreach ($suppliers as $s) {
    $supplierOpts[(int) $s['id']] = $s['name'];
}
$row = static function (int $n, array $v) use ($medicines): string {
    $opts = '<option value="">Select…</option>';
    foreach ($medicines as $m) {
        $opts .= '<option value="' . (int) $m['id'] . '"' . ((string) ($v['medicine_id'] ?? '') === (string) $m['id'] ? ' selected' : '') . '>' . e($m['generic_name'] . ' ' . ($m['strength'] ?? '') . ' (' . $m['unit'] . ')') . '</option>';
    }
    $f = static fn (string $k, string $label, string $type = 'text', string $extra = '') => '<div class="field"><label for="g' . $n . $k . '">' . $label . '</label><input class="input" type="' . $type . '" id="g' . $n . $k . '" name="lines[' . $n . '][' . $k . ']" value="' . e($v[$k] ?? '') . '" ' . $extra . '></div>';
    return '<fieldset class="rx-row" data-row><legend>Line ' . ($n + 1) . '</legend><div class="rx-grid">'
        . '<div class="field span-2"><label for="g' . $n . 'm">Medicine</label><select class="input" id="g' . $n . 'm" name="lines[' . $n . '][medicine_id]">' . $opts . '</select></div>'
        . $f('batch_no', 'Batch / lot no.', 'text', 'maxlength="60"')
        . $f('expiry_date', 'Expiry date', 'date', 'min="' . e(local_now()->modify('+1 day')->format('Y-m-d')) . '"')
        . $f('quantity', 'Quantity (units)', 'number', 'min="1"')
        . $f('unit_cost', 'Unit cost', 'text', 'inputmode="decimal" placeholder="0.00"')
        . '</div></fieldset>';
};
?>
<div class="page-head">
  <div><h1>Receive stock</h1><p>Record a delivery batch by batch, exactly as printed on the packs. Already-expired stock is refused.</p></div>
  <a class="btn btn-ghost" href="<?= e(url('/pharmacy/stock')) ?>">Medicines &amp; stock</a>
</div>
<?php if (!$medicines): ?>
  <div class="alert alert-warning"><?= icon('alert') ?><div>Add medicines to the catalogue first: <a href="<?= e(url('/pharmacy/medicines/new')) ?>">New medicine</a>.</div></div>
<?php else: ?>
  <form method="post" action="<?= e(url('/pharmacy/receive')) ?>" novalidate>
    <?= csrf_field() ?>
    <section class="card">
      <div class="form-grid">
        <?php View::partial('select', ['name' => 'supplier_id', 'label' => 'Supplier', 'options' => $supplierOpts, 'value' => old('supplier_id'), 'placeholder' => 'Not recorded']); ?>
        <?php View::partial('field', ['name' => 'supplier_invoice', 'label' => 'Supplier invoice / delivery note', 'value' => old('supplier_invoice'), 'attrs' => 'maxlength="60"']); ?>
        <?php View::partial('field', ['name' => 'received_on', 'label' => 'Date received', 'type' => 'date', 'value' => old('received_on', local_now()->format('Y-m-d')), 'required' => true, 'attrs' => 'max="' . e(local_now()->format('Y-m-d')) . '"']); ?>
        <?php View::partial('field', ['name' => 'notes', 'label' => 'Notes', 'value' => old('notes'), 'attrs' => 'maxlength="255"']); ?>
      </div>
    </section>
    <section class="card" style="margin-top:1rem">
      <div id="grn-rows"><?php foreach ($lines as $i => $l): ?><?= $row($i, is_array($l) ? $l : []) ?><?php endforeach; ?></div>
      <button type="button" class="btn btn-ghost btn-sm" data-add-row="grn-template" data-target="grn-rows"><?= icon('plus') ?> Add line</button>
      <template id="grn-template"><?= $row(999, []) ?></template>
      <div class="form-actions"><button class="btn btn-primary" type="submit" data-loading="Saving…"><span class="spinner" aria-hidden="true"></span><span data-label>Receive into stock</span></button></div>
    </section>
  </form>
  <script nonce="<?= e(nonce()) ?>">(function () { var t = document.getElementById('grn-template'); t.innerHTML = t.innerHTML.replace(/999/g, '__N__').replace(/Line 1000/g, 'Line __NUM__'); })();</script>
<?php endif; ?>

<section class="card" style="margin-top:1rem">
  <h2>Recent deliveries</h2>
  <?php if (!$receipts): ?><p class="muted">None yet.</p><?php else: ?>
    <div class="table-wrap"><table class="table">
      <thead><tr><th scope="col">Ref</th><th scope="col">Received</th><th scope="col">Supplier</th><th scope="col" class="num">Batches</th><th scope="col" class="num">Cost</th><th scope="col">By</th></tr></thead>
      <tbody><?php foreach ($receipts as $r): ?>
        <tr><td class="mono"><?= e($r['ref']) ?></td><td><?= e($r['received_on']) ?></td><td><?= e($r['supplier_name'] ?? '—') ?><?= $r['supplier_invoice'] ? '<div class="small muted">' . e($r['supplier_invoice']) . '</div>' : '' ?></td>
          <td class="num"><?= (int) $r['batch_count'] ?></td><td class="num"><?= e(money($r['total_cost_minor'])) ?></td><td class="small"><?= e($r['received_by_name']) ?></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
  <?php endif; ?>
</section>
