<?php /** Report a suspected personal-data incident (any signed-in staff member). */ ?>
<form method="post" action="<?= e(url('/privacy/incidents')) ?>">
  <?= csrf_field() ?>
  <?php MediFlow\Core\View::partial('field', ['name' => 'title', 'label' => 'What happened (short summary)', 'value' => old('title'), 'required' => true, 'attrs' => 'maxlength="190"', 'hint' => 'For example: "Lab report emailed to the wrong patient".']); ?>
  <div class="field">
    <label for="f-description">Details <span class="req" aria-hidden="true">*</span></label>
    <textarea class="input" id="f-description" name="description" rows="4" maxlength="5000" required aria-describedby="f-description-hint"<?= aria_err('description') ?>><?= e(old('description')) ?></textarea>
    <p class="hint" id="f-description-hint">What data, whose, how it happened and what you have done so far. Do not paste patient records here.</p>
    <?= field_error('description') ?>
  </div>
  <div class="grid grid-2">
    <?php MediFlow\Core\View::partial('field', ['name' => 'discovered_date', 'label' => 'Date discovered', 'type' => 'date', 'required' => true, 'value' => old('discovered_date', local_now()->format('Y-m-d'))]); ?>
    <?php MediFlow\Core\View::partial('field', ['name' => 'discovered_time', 'label' => 'Time discovered', 'type' => 'time', 'required' => true, 'value' => old('discovered_time', local_now()->format('H:i'))]); ?>
  </div>
  <div class="form-actions" style="justify-content:flex-start"><button class="btn btn-primary" type="submit">Record incident</button></div>
</form>
