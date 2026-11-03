<?php /** Vars: $patientId, $consultationId (optional) */ use MediFlow\Core\View; ?>
<form method="post" action="<?= e(url('/patients/' . (int) $patientId . '/plans')) ?>" novalidate>
  <?= csrf_field() ?>
  <?php if (!empty($consultationId)): ?><input type="hidden" name="consultation_id" value="<?= (int) $consultationId ?>"><?php endif; ?>
  <div class="form-grid">
    <?php View::partial('field', ['name' => 'title', 'label' => 'Title', 'required' => true, 'class' => 'span-2', 'hint' => 'e.g. Hypertension management', 'attrs' => 'maxlength="150"']); ?>
    <div class="field span-2"><label for="f-goals">Goals</label><textarea class="input" id="f-goals" name="goals" rows="2" maxlength="5000"><?= e(old('goals')) ?></textarea></div>
    <div class="field span-2"><label for="f-interventions">Planned care <span class="req" aria-hidden="true">*</span></label><textarea class="input" id="f-interventions" name="interventions" rows="3" required maxlength="10000"<?= aria_err('interventions') ?>><?= e(old('interventions')) ?></textarea><?= field_error('interventions') ?></div>
    <?php View::partial('field', ['name' => 'start_date', 'label' => 'Start date', 'type' => 'date', 'value' => old('start_date', local_now()->format('Y-m-d')), 'required' => true]); ?>
    <?php View::partial('field', ['name' => 'review_date', 'label' => 'Review date', 'type' => 'date', 'value' => old('review_date')]); ?>
  </div>
  <div class="form-actions"><button class="btn btn-primary" type="submit">Save plan</button></div>
</form>
