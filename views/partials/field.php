<?php
/** Text input. Vars: $name, $label, $value, $type, $required, $hint, $autocomplete, $attrs, $class */
$id = 'f-' . $name;
$hintId = !empty($hint) ? $id . '-hint' : null;
?>
<div class="field <?= e($class ?? '') ?>">
  <label for="<?= e($id) ?>"><?= e($label) ?><?php if (!empty($required)): ?> <span class="req" aria-hidden="true">*</span><?php endif; ?></label>
  <input class="input" id="<?= e($id) ?>" name="<?= e($name) ?>" type="<?= e($type ?? 'text') ?>" value="<?= e($value ?? '') ?>"
         <?= !empty($required) ? 'required' : '' ?> <?= !empty($autocomplete) ? 'autocomplete="' . e($autocomplete) . '"' : '' ?>
         <?= $hintId && !isset(errors()[$name]) ? 'aria-describedby="' . e($hintId) . '"' : '' ?>
         <?= $attrs ?? '' ?><?= aria_err($name) ?>>
  <?php if ($hintId): ?><p class="hint" id="<?= e($hintId) ?>"><?= e($hint) ?></p><?php endif; ?>
  <?= field_error($name) ?>
</div>
