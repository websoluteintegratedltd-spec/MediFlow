<?php
use MediFlow\Clinical\LabService;
use MediFlow\Core\View;
$pid = (int) $p['id'];
?>
<div class="page-head">
  <div><h1>Request laboratory tests</h1><p><?= $consultation ? 'For consultation <span class="mono">' . e($consultation['ref']) . '</span>' : 'Not linked to a consultation' ?></p></div>
  <a class="btn btn-ghost" href="<?= e(url($consultation ? '/consultations/' . (int) $consultation['id'] : '/patients/' . $pid . '/clinical')) ?>">Cancel</a>
</div>
<?php View::partial('patient_strip', ['p' => $p]); ?>
<?php if (!$tests): ?>
  <div class="alert alert-warning"><?= icon('alert') ?><div>The laboratory test catalogue is empty. Ask laboratory or administrative staff to add tests<?= can('lab.catalogue') ? ' in <a href="' . e(url('/lab/tests')) . '">Test catalogue</a>' : '' ?>.</div></div>
<?php else: ?>
  <form method="post" action="<?= e(url('/patients/' . $pid . '/lab')) ?>" novalidate>
    <?= csrf_field() ?>
    <?php if ($consultation): ?><input type="hidden" name="consultation_id" value="<?= (int) $consultation['id'] ?>"><?php endif; ?>
    <section class="card">
      <?= field_error('tests') ?>
      <?php foreach ($tests as $cat => $list): ?>
        <fieldset class="perm-group">
          <legend><?= e($cat) ?></legend>
          <div class="perm-grid">
            <?php foreach ($list as $t): ?>
              <div class="check"><input type="checkbox" id="t<?= (int) $t['id'] ?>" name="tests[]" value="<?= (int) $t['id'] ?>">
                <label for="t<?= (int) $t['id'] ?>"><?= e($t['name']) ?> <span class="muted small mono">(<?= e($t['code']) ?>)</span><?= $t['specimen'] ? '<br><span class="small muted">' . e($t['specimen']) . '</span>' : '' ?></label></div>
            <?php endforeach; ?>
          </div>
        </fieldset>
      <?php endforeach; ?>
      <div class="form-grid">
        <?php View::partial('select', ['name' => 'priority', 'label' => 'Priority', 'options' => LabService::PRIORITIES, 'value' => 'routine', 'required' => true]); ?>
        <?php View::partial('field', ['name' => 'clinical_info', 'label' => 'Clinical information for the lab', 'hint' => 'Brief, e.g. "Fever 3 days, ?malaria". Visible to laboratory staff.', 'attrs' => 'maxlength="255"']); ?>
      </div>
      <div class="form-actions"><button class="btn btn-primary" type="submit"><?= icon('flask') ?> Send request</button></div>
    </section>
  </form>
<?php endif; ?>
