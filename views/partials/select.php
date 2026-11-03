<?php
/** Select box. Vars: $name, $label, $options (value => label), $value, $required, $placeholder, $hint, $class, $attrs */
$id = 'f-' . $name;
?>
<div class="field <?= e($class ?? '') ?>">
  <label for="<?= e($id) ?>"><?= e($label) ?><?php if (!empty($required)): ?> <span class="req" aria-hidden="true">*</span><?php endif; ?></label>
  <select class="input" id="<?= e($id) ?>" name="<?= e($name) ?>" <?= !empty($required) ? 'required' : '' ?> <?= $attrs ?? '' ?><?= aria_err($name) ?>>
    <?php if (isset($placeholder)): ?><option value=""><?= e($placeholder) ?></option><?php endif; ?>
    <?php foreach ($options as $v => $l): ?>
      <option value="<?= e($v) ?>" <?= (string) ($value ?? '') === (string) $v ? 'selected' : '' ?>><?= e($l) ?></option>
    <?php endforeach; ?>
  </select>
  <?php if (!empty($hint)): ?><p class="hint"><?= e($hint) ?></p><?php endif; ?>
  <?= field_error($name) ?>
</div>
