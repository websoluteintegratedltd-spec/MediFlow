<?php /** Vars: $patientId, $consultationId (optional) */ use MediFlow\Clinical\ClinicalService; ?>
<form method="post" action="<?= e(url('/patients/' . (int) $patientId . '/notes')) ?>" novalidate>
  <?= csrf_field() ?>
  <?php if (!empty($consultationId)): ?><input type="hidden" name="consultation_id" value="<?= (int) $consultationId ?>"><?php endif; ?>
  <div class="form-grid">
    <?php if (can('clinical.write')): ?>
      <?php MediFlow\Core\View::partial('select', ['name' => 'note_type', 'label' => 'Type', 'options' => ClinicalService::NOTE_TYPES, 'value' => !empty($consultationId) ? 'addendum' : 'progress']); ?>
    <?php else: ?>
      <input type="hidden" name="note_type" value="nursing"><p class="small muted span-2">This will be saved as a nursing note.</p>
    <?php endif; ?>
    <div class="field span-2"><label for="f-body">Note <span class="req" aria-hidden="true">*</span></label>
      <textarea class="input" id="f-body" name="body" rows="4" required maxlength="20000"<?= aria_err('body') ?>><?= e(old('body')) ?></textarea><?= field_error('body') ?></div>
  </div>
  <p class="hint">Notes are signed with your name and time when saved and cannot be edited afterwards.</p>
  <div class="form-actions"><button class="btn btn-primary" type="submit">Sign &amp; save note</button></div>
</form>
