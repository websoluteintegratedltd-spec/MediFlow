<div class="page-head">
  <div><h1><?= $dept ? 'Edit department' : 'New department' ?></h1></div>
  <a class="btn btn-ghost" href="<?= e(url('/departments')) ?>">Back to departments</a>
</div>
<section class="card" style="max-width:760px">
  <form method="post" action="<?= e(url($dept ? '/departments/' . (int) $dept['id'] : '/departments')) ?>" novalidate>
    <?= csrf_field() ?>
    <div class="form-grid">
      <?php MediFlow\Core\View::partial('field', ['name' => 'name', 'label' => 'Name', 'value' => old('name', $dept['name'] ?? ''), 'required' => true, 'attrs' => 'maxlength="120"']); ?>
      <?php MediFlow\Core\View::partial('field', ['name' => 'code', 'label' => 'Short code', 'value' => old('code', $dept['code'] ?? ''), 'hint' => 'Optional, e.g. OPD, PAED, LAB', 'attrs' => 'maxlength="20"']); ?>
      <?php MediFlow\Core\View::partial('field', ['name' => 'description', 'label' => 'Description', 'value' => old('description', $dept['description'] ?? ''), 'class' => 'span-2', 'attrs' => 'maxlength="255"']); ?>
    </div>
    <div class="form-actions">
      <a class="btn btn-ghost" href="<?= e(url('/departments')) ?>">Cancel</a>
      <button type="submit" class="btn btn-primary"><?= $dept ? 'Save changes' : 'Create department' ?></button>
    </div>
  </form>
</section>
