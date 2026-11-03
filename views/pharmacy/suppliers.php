<?php use MediFlow\Core\View; ?>
<div class="page-head">
  <div><h1>Suppliers</h1></div>
  <a class="btn btn-ghost" href="<?= e(url('/pharmacy/stock')) ?>">Medicines &amp; stock</a>
</div>
<div class="grid grid-2">
  <section class="card">
    <h2>Suppliers</h2>
    <?php if (!$suppliers): ?><p class="muted">No suppliers yet.</p><?php endif; ?>
    <?php foreach ($suppliers as $s): ?>
      <details class="add-panel" style="margin-top:.5rem">
        <summary><strong><?= e($s['name']) ?></strong> <?= $s['is_active'] ? '' : '<span class="badge badge-muted">Inactive</span>' ?> <span class="small muted"><?= e(implode(' · ', array_filter([$s['contact_person'], $s['phone'], $s['email']]))) ?></span></summary>
        <form method="post" action="<?= e(url('/pharmacy/suppliers/' . (int) $s['id'])) ?>" novalidate>
          <?= csrf_field() ?>
          <div class="form-grid">
            <?php foreach (['name' => 'Name', 'contact_person' => 'Contact person', 'phone' => 'Phone', 'email' => 'Email', 'address' => 'Address'] as $k => $l): ?>
              <div class="field"><label for="s<?= (int) $s['id'] . $k ?>"><?= $l ?></label><input class="input" id="s<?= (int) $s['id'] . $k ?>" name="<?= $k ?>" value="<?= e($s[$k] ?? '') ?>"></div>
            <?php endforeach; ?>
            <div class="check span-2"><input type="checkbox" id="sa<?= (int) $s['id'] ?>" name="is_active" value="1" <?= $s['is_active'] ? 'checked' : '' ?>><label for="sa<?= (int) $s['id'] ?>">Active</label></div>
          </div>
          <div class="form-actions"><button class="btn btn-primary btn-sm" type="submit">Save</button></div>
        </form>
      </details>
    <?php endforeach; ?>
  </section>
  <section class="card">
    <h2>Add supplier</h2>
    <form method="post" action="<?= e(url('/pharmacy/suppliers')) ?>" novalidate>
      <?= csrf_field() ?>
      <div class="form-grid">
        <?php View::partial('field', ['name' => 'name', 'label' => 'Name', 'required' => true, 'value' => old('name'), 'class' => 'span-2', 'attrs' => 'maxlength="150"']); ?>
        <?php View::partial('field', ['name' => 'contact_person', 'label' => 'Contact person', 'value' => old('contact_person')]); ?>
        <?php View::partial('field', ['name' => 'phone', 'label' => 'Phone', 'type' => 'tel', 'value' => old('phone')]); ?>
        <?php View::partial('field', ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'value' => old('email')]); ?>
        <?php View::partial('field', ['name' => 'address', 'label' => 'Address', 'value' => old('address')]); ?>
      </div>
      <div class="form-actions"><button class="btn btn-primary" type="submit"><?= icon('plus') ?> Add supplier</button></div>
    </form>
  </section>
</div>
