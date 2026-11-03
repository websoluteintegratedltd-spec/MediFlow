<?php
use MediFlow\Core\View;
/** Form value: old input, else the saved value (decimals without trailing zeros), else a default. */
$v = static function (string $k, string $default = '') use ($t): string {
    $saved = $t[$k] ?? null;
    if ($saved !== null && in_array($k, ['ref_low', 'ref_high', 'critical_low', 'critical_high'], true)) {
        $saved = (string) (float) $saved;
    }
    return old($k, $saved === null ? $default : (string) $saved);
};
?>
<div class="page-head">
  <div><h1><?= $t ? 'Edit test' : 'New test' ?></h1></div>
  <a class="btn btn-ghost" href="<?= e(url('/lab/tests')) ?>">Cancel</a>
</div>
<section class="card" style="max-width:900px">
  <form method="post" action="<?= e(url($t ? '/lab/tests/' . (int) $t['id'] : '/lab/tests')) ?>" novalidate>
    <?= csrf_field() ?>
    <div class="form-grid">
      <?php View::partial('field', ['name' => 'code', 'label' => 'Code', 'value' => $v('code'), 'required' => true, 'attrs' => 'maxlength="20"']); ?>
      <?php View::partial('field', ['name' => 'name', 'label' => 'Test name', 'value' => $v('name'), 'required' => true, 'attrs' => 'maxlength="150"']); ?>
      <?php View::partial('field', ['name' => 'category', 'label' => 'Category', 'value' => $v('category', 'General'), 'required' => true, 'hint' => 'e.g. Haematology, Chemistry', 'attrs' => 'maxlength="60"']); ?>
      <?php View::partial('field', ['name' => 'specimen', 'label' => 'Specimen', 'value' => $v('specimen'), 'attrs' => 'maxlength="60"']); ?>
      <?php View::partial('select', ['name' => 'result_type', 'label' => 'Result type', 'options' => ['numeric' => 'Numeric', 'text' => 'Free text', 'choice' => 'Choice list'], 'value' => $v('result_type', 'numeric'), 'required' => true]); ?>
      <?php View::partial('field', ['name' => 'choices', 'label' => 'Choices (for choice list)', 'value' => $v('choices'), 'hint' => 'Comma-separated, e.g. Positive,Negative,Invalid', 'attrs' => 'maxlength="255"']); ?>
      <?php View::partial('field', ['name' => 'unit', 'label' => 'Unit', 'value' => $v('unit'), 'hint' => 'e.g. g/dL, mmol/L', 'attrs' => 'maxlength="30"']); ?>
      <?php View::partial('field', ['name' => 'price', 'label' => 'Price', 'value' => old('price', minor_to_input($t['price_minor'] ?? null)), 'hint' => 'Charged to the patient\'s bill when requested. Leave blank if not billed.', 'attrs' => 'inputmode="decimal"']); ?>
      <?php View::partial('field', ['name' => 'turnaround_hours', 'label' => 'Target turnaround (hours)', 'type' => 'number', 'value' => $v('turnaround_hours'), 'attrs' => 'min="0" max="2000"']); ?>
      <?php View::partial('field', ['name' => 'ref_low', 'label' => 'Reference range — low', 'value' => $v('ref_low'), 'attrs' => 'inputmode="decimal"']); ?>
      <?php View::partial('field', ['name' => 'ref_high', 'label' => 'Reference range — high', 'value' => $v('ref_high'), 'attrs' => 'inputmode="decimal"']); ?>
      <?php View::partial('field', ['name' => 'critical_low', 'label' => 'Critical low (alert)', 'value' => $v('critical_low'), 'attrs' => 'inputmode="decimal"']); ?>
      <?php View::partial('field', ['name' => 'critical_high', 'label' => 'Critical high (alert)', 'value' => $v('critical_high'), 'attrs' => 'inputmode="decimal"']); ?>
      <?php View::partial('field', ['name' => 'reference_text', 'label' => 'Reference text', 'value' => $v('reference_text'), 'class' => 'span-2', 'hint' => 'For non-numeric or sex/age-specific ranges, e.g. "Male 13–17; Female 12–15"', 'attrs' => 'maxlength="255"']); ?>
      <div class="check span-2"><input type="checkbox" id="f-active" name="is_active" value="1" <?= ($t === null || $t['is_active']) ? 'checked' : '' ?>><label for="f-active">Active (can be requested)</label></div>
    </div>
    <div class="form-actions"><button class="btn btn-primary" type="submit">Save test</button></div>
  </form>
</section>
