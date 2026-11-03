<?php
use MediFlow\Clinical\ConsultationRepository as CR;
use MediFlow\Core\View;
$cid = (int) $c['id'];
?>
<div class="page-head">
  <div><h1>Amend consultation <span class="mono"><?= e($c['ref']) ?></span></h1>
    <p>Signed <?= e(fmt_datetime($c['completed_at'])) ?> by Dr <?= e($c['doctor_first'] . ' ' . $c['doctor_last']) ?>.</p></div>
  <a class="btn btn-ghost" href="<?= e(url('/consultations/' . $cid)) ?>">Cancel</a>
</div>
<?php View::partial('patient_strip', ['p' => $c]); ?>
<div class="alert alert-warning"><?= icon('alert') ?><div>Amendments never overwrite history. For every section you change, the previous text, the new text, your name, the time and your reason are recorded and shown with the consultation.</div></div>
<section class="card">
  <form method="post" action="<?= e(url('/consultations/' . $cid . '/amend')) ?>" novalidate data-confirm="Record this amendment?">
    <?= csrf_field() ?>
    <?php foreach (CR::SECTIONS as $k => $label): ?>
      <div class="field" style="margin-bottom:1rem">
        <label for="a-<?= $k ?>"><?= e($label) ?></label>
        <textarea class="input" id="a-<?= $k ?>" name="<?= $k ?>" rows="<?= in_array($k, ['history', 'examination'], true) ? 5 : 3 ?>" maxlength="20000"><?= e($values[$k]) ?></textarea>
      </div>
    <?php endforeach; ?>
    <div class="form-grid">
      <?php View::partial('field', ['name' => 'follow_up_date', 'label' => 'Follow-up date', 'type' => 'date', 'value' => $values['follow_up_date']]); ?>
      <?php View::partial('field', ['name' => 'reason', 'label' => 'Reason for amendment', 'required' => true, 'class' => 'span-2', 'value' => old('reason'), 'hint' => 'e.g. Examination findings recorded against wrong side; corrected.', 'attrs' => 'maxlength="255" minlength="5"']); ?>
    </div>
    <div class="form-actions"><button class="btn btn-primary" type="submit">Record amendment</button></div>
  </form>
</section>
