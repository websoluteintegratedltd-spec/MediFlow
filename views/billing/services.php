<?php
use MediFlow\Core\View;
$cats = ['consultation' => 'Consultation', 'procedure' => 'Procedure', 'admission' => 'Admission', 'nursing' => 'Nursing', 'registration' => 'Registration', 'other' => 'Other'];
$consultSvc = (string) setting('billing.consultation_service_id', '');
?>
<div class="page-head">
  <div><h1>Service price list</h1><p>Prices for services billed by MediFlow. Lab test prices are set on each test, and medicine prices in the pharmacy catalogue.</p></div>
  <a class="btn btn-ghost" href="<?= e(url('/billing')) ?>">Billing</a>
</div>
<div class="grid grid-2">
  <section class="card">
    <h2>Services</h2>
    <?php if (!$services): ?><p class="muted">No services yet.</p><?php else: ?>
      <?php foreach ($services as $s): ?>
        <details class="add-panel" style="margin-top:.5rem">
          <summary><span class="mono"><?= e($s['code']) ?></span> <?= e($s['name']) ?> — <strong><?= e(money($s['price_minor'])) ?></strong> <?= $s['is_active'] ? '' : '<span class="badge badge-muted">Inactive</span>' ?></summary>
          <form method="post" action="<?= e(url('/billing/services/' . (int) $s['id'])) ?>" novalidate>
            <?= csrf_field() ?>
            <div class="form-grid">
              <div class="field"><label for="c<?= (int) $s['id'] ?>">Code</label><input class="input" id="c<?= (int) $s['id'] ?>" name="code" value="<?= e($s['code']) ?>" maxlength="30" required></div>
              <div class="field"><label for="n<?= (int) $s['id'] ?>">Name</label><input class="input" id="n<?= (int) $s['id'] ?>" name="name" value="<?= e($s['name']) ?>" maxlength="150" required></div>
              <div class="field"><label for="k<?= (int) $s['id'] ?>">Category</label><select class="input" id="k<?= (int) $s['id'] ?>" name="category"><?php foreach ($cats as $k => $l): ?><option value="<?= $k ?>" <?= $s['category'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
              <div class="field"><label for="p<?= (int) $s['id'] ?>">Price</label><input class="input" id="p<?= (int) $s['id'] ?>" name="price" value="<?= e(minor_to_input($s['price_minor'])) ?>" inputmode="decimal" required></div>
              <div class="check span-2"><input type="checkbox" id="a<?= (int) $s['id'] ?>" name="is_active" value="1" <?= $s['is_active'] ? 'checked' : '' ?>><label for="a<?= (int) $s['id'] ?>">Active</label></div>
            </div>
            <div class="form-actions"><button class="btn btn-primary btn-sm" type="submit">Save</button></div>
          </form>
        </details>
      <?php endforeach; ?>
    <?php endif; ?>
    <h3 style="margin-top:1.25rem">Add service</h3>
    <form method="post" action="<?= e(url('/billing/services')) ?>" novalidate>
      <?= csrf_field() ?>
      <div class="form-grid">
        <?php View::partial('field', ['name' => 'code', 'label' => 'Code', 'required' => true, 'value' => old('code'), 'hint' => 'e.g. CONS-GP', 'attrs' => 'maxlength="30"']); ?>
        <?php View::partial('field', ['name' => 'name', 'label' => 'Name', 'required' => true, 'value' => old('name'), 'attrs' => 'maxlength="150"']); ?>
        <?php View::partial('select', ['name' => 'category', 'label' => 'Category', 'options' => $cats, 'value' => old('category', 'consultation')]); ?>
        <?php View::partial('field', ['name' => 'price', 'label' => 'Price', 'required' => true, 'value' => old('price'), 'attrs' => 'inputmode="decimal" placeholder="0.00"']); ?>
      </div>
      <div class="form-actions"><button class="btn btn-primary" type="submit"><?= icon('plus') ?> Add service</button></div>
    </form>
  </section>
  <section class="card">
    <h2>Automatic consultation charge</h2>
    <p class="small muted">When set, starting a consultation adds this service to the patient's bill once. Billing problems never block the consultation.</p>
    <form method="post" action="<?= e(url('/billing/services/consultation-fee')) ?>">
      <?= csrf_field() ?>
      <div class="field"><label for="f-cf">Service</label>
        <select class="input" id="f-cf" name="service_id"><option value="">Off — bill consultations manually</option>
          <?php foreach ($services as $s): if (!$s['is_active']) { continue; } ?><option value="<?= (int) $s['id'] ?>" <?= $consultSvc === (string) $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?> — <?= e(money($s['price_minor'])) ?></option><?php endforeach; ?>
        </select></div>
      <div class="form-actions"><button class="btn btn-ghost" type="submit">Save</button></div>
    </form>
  </section>
</div>
