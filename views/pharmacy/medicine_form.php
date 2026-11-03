<?php
/** Medicine form body. Var: $m (null for new) */
use MediFlow\Core\View;
$v = static fn (string $k, string $d = '') => old($k, $m !== null && $m[$k] !== null ? (string) $m[$k] : $d);
?>
<?php if (empty($embedded)): ?>
  <div class="page-head"><div><h1>New medicine</h1><p>Catalogue entry. Stock is added separately with “Receive stock”, batch by batch with expiry dates.</p></div>
    <a class="btn btn-ghost" href="<?= e(url('/pharmacy/stock')) ?>">Cancel</a></div>
  <section class="card" style="max-width:900px">
<?php endif; ?>
<form method="post" action="<?= e(url($m ? '/pharmacy/medicines/' . (int) $m['id'] : '/pharmacy/medicines')) ?>" novalidate>
  <?= csrf_field() ?>
  <div class="form-grid">
    <?php View::partial('field', ['name' => 'code', 'label' => 'Code', 'value' => $v('code'), 'required' => true, 'attrs' => 'maxlength="30"']); ?>
    <?php View::partial('field', ['name' => 'generic_name', 'label' => 'Generic name', 'value' => $v('generic_name'), 'required' => true, 'hint' => 'e.g. Paracetamol', 'attrs' => 'maxlength="150"']); ?>
    <?php View::partial('field', ['name' => 'brand_name', 'label' => 'Brand name', 'value' => $v('brand_name'), 'attrs' => 'maxlength="150"']); ?>
    <?php View::partial('field', ['name' => 'strength', 'label' => 'Strength', 'value' => $v('strength'), 'hint' => 'e.g. 500 mg', 'attrs' => 'maxlength="60"']); ?>
    <?php View::partial('field', ['name' => 'dosage_form', 'label' => 'Dosage form', 'value' => $v('dosage_form'), 'hint' => 'tablet, syrup, injection…', 'attrs' => 'maxlength="40"']); ?>
    <?php View::partial('field', ['name' => 'unit', 'label' => 'Dispensing unit', 'value' => $v('unit', 'tablet'), 'required' => true, 'hint' => 'The unit stock is counted in: tablet, bottle, vial…', 'attrs' => 'maxlength="30"']); ?>
    <?php View::partial('field', ['name' => 'category', 'label' => 'Category', 'value' => $v('category'), 'hint' => 'e.g. Analgesic, Antimalarial', 'attrs' => 'maxlength="60"']); ?>
    <?php View::partial('field', ['name' => 'reorder_level', 'label' => 'Re-order level', 'type' => 'number', 'value' => $v('reorder_level', '0'), 'required' => true, 'attrs' => 'min="0"']); ?>
    <?php View::partial('field', ['name' => 'price', 'label' => 'Selling price per unit', 'value' => old('price', $m ? minor_to_input($m['price_minor']) : ''), 'required' => true, 'attrs' => 'inputmode="decimal" placeholder="0.00"']); ?>
    <?php if ($m): ?><div class="check span-2"><input type="checkbox" id="f-active" name="is_active" value="1" <?= $m['is_active'] ? 'checked' : '' ?>><label for="f-active">Active (can be dispensed and received)</label></div><?php endif; ?>
  </div>
  <div class="form-actions"><button class="btn btn-primary" type="submit">Save medicine</button></div>
</form>
<?php if (empty($embedded)): ?></section><?php endif; ?>
