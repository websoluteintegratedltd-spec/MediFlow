<?php
/** Hospital profile fields shared by the installer and the settings page. Vars: $values, $hasLogo, $logoRemovable */
use MediFlow\Services\SettingsService;
?>
<div class="form-grid">
  <?php MediFlow\Core\View::partial('field', ['name' => 'hospital_name', 'label' => 'Hospital name', 'value' => $values['hospital_name'], 'required' => true, 'class' => 'span-2', 'autocomplete' => 'organization', 'attrs' => 'maxlength="150"']); ?>
  <?php MediFlow\Core\View::partial('field', ['name' => 'hospital_address', 'label' => 'Address', 'value' => $values['hospital_address'], 'required' => true, 'class' => 'span-2', 'autocomplete' => 'street-address', 'attrs' => 'maxlength="255"']); ?>
  <?php MediFlow\Core\View::partial('field', ['name' => 'hospital_phone', 'label' => 'Telephone', 'value' => $values['hospital_phone'], 'required' => true, 'type' => 'tel', 'autocomplete' => 'tel']); ?>
  <?php MediFlow\Core\View::partial('field', ['name' => 'hospital_email', 'label' => 'Email address', 'value' => $values['hospital_email'], 'required' => true, 'type' => 'email', 'autocomplete' => 'email']); ?>
  <?php MediFlow\Core\View::partial('field', ['name' => 'hospital_website', 'label' => 'Website', 'value' => $values['hospital_website'], 'type' => 'url', 'hint' => 'Optional, e.g. https://yourhospital.com', 'autocomplete' => 'url']); ?>
  <?php MediFlow\Core\View::partial('field', ['name' => 'hospital_reg_no', 'label' => 'Registration details', 'value' => $values['hospital_reg_no'], 'hint' => 'Optional — e.g. CAC or facility licence number']); ?>

  <div class="field">
    <label for="f-currency">Currency <span class="req" aria-hidden="true">*</span></label>
    <select class="input" id="f-currency" name="currency" required<?= aria_err('currency') ?>>
      <?php foreach (SettingsService::CURRENCIES as $code => $label): ?>
        <option value="<?= e($code) ?>" <?= $values['currency'] === $code ? 'selected' : '' ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select>
    <?= field_error('currency') ?>
  </div>
  <div class="field">
    <label for="f-timezone">Time zone <span class="req" aria-hidden="true">*</span></label>
    <select class="input" id="f-timezone" name="timezone" required<?= aria_err('timezone') ?>>
      <?php foreach (DateTimeZone::listIdentifiers() as $tz): ?>
        <option value="<?= e($tz) ?>" <?= $values['timezone'] === $tz ? 'selected' : '' ?>><?= e($tz) ?></option>
      <?php endforeach; ?>
    </select>
    <?= field_error('timezone') ?>
  </div>
  <div class="field">
    <label for="f-date_format">Date format <span class="req" aria-hidden="true">*</span></label>
    <select class="input" id="f-date_format" name="date_format" required<?= aria_err('date_format') ?>>
      <?php foreach (SettingsService::DATE_FORMATS as $fmt => $example): ?>
        <option value="<?= e($fmt) ?>" <?= $values['date_format'] === $fmt ? 'selected' : '' ?>><?= e($example) ?></option>
      <?php endforeach; ?>
    </select>
    <?= field_error('date_format') ?>
  </div>
  <div class="field">
    <label for="f-logo">Hospital logo</label>
    <input class="input" type="file" id="f-logo" name="logo" accept="image/png,image/jpeg,image/webp" aria-describedby="f-logo-hint"<?= aria_err('logo') ?>>
    <p class="hint" id="f-logo-hint">PNG, JPEG or WebP, max 2 MB.<?= !empty($hasLogo) ? ' A logo is already saved; uploading replaces it.' : '' ?></p>
    <?= field_error('logo') ?>
  </div>
</div>
