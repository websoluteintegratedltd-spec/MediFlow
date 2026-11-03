<?php
/** Password input with show/hide toggle. Vars: $name, $label, $autocomplete, $meter (bool), $hint */
$id = 'f-' . $name;
?>
<div class="field">
  <label for="<?= e($id) ?>"><?= e($label) ?> <span class="req" aria-hidden="true">*</span></label>
  <div class="pw-wrap">
    <input class="input" type="password" id="<?= e($id) ?>" name="<?= e($name) ?>" required
           autocomplete="<?= e($autocomplete ?? 'current-password') ?>" maxlength="128"
           <?= !empty($meter) ? 'data-pw-meter="#' . e($id) . '-meter" aria-describedby="' . e($id) . '-hint ' . e($id) . '-meter-label"' : '' ?>
           <?= aria_err($name) ?>>
    <button type="button" class="pw-toggle" data-pw-toggle aria-controls="<?= e($id) ?>" aria-pressed="false">Show</button>
  </div>
  <?php if (!empty($meter)): ?>
    <div class="meter" id="<?= e($id) ?>-meter" aria-hidden="true"><span></span></div>
    <p class="hint" id="<?= e($id) ?>-meter-label" aria-live="polite"></p>
  <?php endif; ?>
  <?php if (!empty($hint)): ?><p class="hint" id="<?= e($id) ?>-hint"><?= e($hint) ?></p><?php endif; ?>
  <?= field_error($name) ?>
</div>
