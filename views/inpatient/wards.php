<?php use MediFlow\Core\View; use MediFlow\Inpatient\InpatientService; /** $wards, $departments */
$fields = static function (?array $w, string $pfx) use ($departments): void { ?>
  <div class="form-grid">
    <div class="field"><label for="<?= $pfx ?>-name">Name <span class="req" aria-hidden="true">*</span></label><input class="input" id="<?= $pfx ?>-name" name="name" required maxlength="100" value="<?= e($w['name'] ?? '') ?>"></div>
    <div class="field"><label for="<?= $pfx ?>-code">Code</label><input class="input" id="<?= $pfx ?>-code" name="code" maxlength="20" value="<?= e($w['code'] ?? '') ?>"></div>
    <div class="field"><label for="<?= $pfx ?>-type">Type</label><select class="input" id="<?= $pfx ?>-type" name="type"><?php foreach (InpatientService::WARD_TYPES as $k => $l): ?><option value="<?= $k ?>" <?= ($w['type'] ?? 'general') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label for="<?= $pfx ?>-gender">Patients</label><select class="input" id="<?= $pfx ?>-gender" name="gender"><?php foreach (InpatientService::GENDERS as $k => $l): ?><option value="<?= $k ?>" <?= ($w['gender'] ?? 'mixed') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label for="<?= $pfx ?>-dept">Department</label><select class="input" id="<?= $pfx ?>-dept" name="department_id"><option value="">—</option><?php foreach ($departments as $k => $l): ?><option value="<?= (int) $k ?>" <?= (int) ($w['department_id'] ?? 0) === (int) $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label for="<?= $pfx ?>-rate">Nightly bed rate (<?= e(currency_code()) ?>)</label><input class="input" id="<?= $pfx ?>-rate" name="rate" inputmode="decimal" value="<?= e(isset($w['daily_rate_minor']) ? minor_to_input($w['daily_rate_minor']) : '') ?>" placeholder="0 = not billed"></div>
  </div>
<?php }; ?>
<div class="page-head">
  <div><h1>Wards and beds</h1><p>Set up wards, their beds and the nightly rate billed to patients.</p></div>
  <a class="btn btn-ghost" href="<?= e(url('/inpatients')) ?>">Ward board</a>
</div>
<?php foreach ($wards as $w): ?>
  <section class="card" id="w<?= (int) $w['id'] ?>" style="margin-bottom:1rem">
    <div class="card-head"><h2><?= e($w['name']) ?> <?= $w['is_active'] ? '' : '<span class="badge badge-muted">Closed</span>' ?></h2>
      <span class="small muted"><?= (int) $w['beds_total'] ?> beds · <?= $w['daily_rate_minor'] ? e(money($w['daily_rate_minor'])) . ' per night' : 'not billed' ?></span></div>
    <details><summary>Edit ward</summary>
      <form method="post" action="<?= e(url('/inpatients/wards/' . (int) $w['id'])) ?>" style="margin-top:.75rem">
        <?= csrf_field() ?>
        <?php $fields($w, 'w' . (int) $w['id']); ?>
        <div class="check"><input type="checkbox" id="act<?= (int) $w['id'] ?>" name="is_active" value="1" <?= $w['is_active'] ? 'checked' : '' ?>><label for="act<?= (int) $w['id'] ?>">Open (accepting patients)</label></div>
        <div class="form-actions" style="justify-content:flex-start"><button class="btn btn-primary" type="submit">Save ward</button></div>
      </form>
    </details>
    <form method="post" action="<?= e(url('/inpatients/wards/' . (int) $w['id'] . '/beds')) ?>" class="filters" style="margin-top:.75rem">
      <?= csrf_field() ?>
      <div class="field"><label for="bc<?= (int) $w['id'] ?>">Add beds</label><input class="input" id="bc<?= (int) $w['id'] ?>" name="count" type="number" min="1" max="200" value="1" required></div>
      <div class="field"><label for="bp<?= (int) $w['id'] ?>">Label prefix</label><input class="input" id="bp<?= (int) $w['id'] ?>" name="prefix" maxlength="20" placeholder="e.g. A-"></div>
      <div><button class="btn btn-ghost" type="submit">Add beds</button></div>
    </form>
  </section>
<?php endforeach; ?>
<section class="card">
  <h2>New ward</h2>
  <form method="post" action="<?= e(url('/inpatients/wards')) ?>">
    <?= csrf_field() ?>
    <?php $fields(null, 'new'); ?>
    <div class="form-grid">
      <div class="field"><label for="new-beds">Number of beds</label><input class="input" id="new-beds" name="beds" type="number" min="0" max="200" value="10"></div>
      <div class="field"><label for="new-prefix">Bed label prefix</label><input class="input" id="new-prefix" name="prefix" maxlength="20" placeholder="e.g. A- gives A-1, A-2…"></div>
    </div>
    <div class="form-actions" style="justify-content:flex-start"><button class="btn btn-primary" type="submit">Create ward</button></div>
  </form>
</section>
