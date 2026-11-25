<?php /** $types */
$fields = static function (?array $t, string $pfx): void { ?>
  <div class="form-grid">
    <div class="field"><label for="<?= $pfx ?>-name">Name <span class="req" aria-hidden="true">*</span></label><input class="input" id="<?= $pfx ?>-name" name="name" required maxlength="120" value="<?= e($t['name'] ?? '') ?>"></div>
    <div class="field"><label for="<?= $pfx ?>-code">Code</label><input class="input" id="<?= $pfx ?>-code" name="code" maxlength="20" value="<?= e($t['code'] ?? '') ?>"></div>
    <div class="field span-2"><label for="<?= $pfx ?>-desc">Description</label><input class="input" id="<?= $pfx ?>-desc" name="description" maxlength="255" value="<?= e($t['description'] ?? '') ?>"></div>
    <div class="field"><label for="<?= $pfx ?>-ret">Keep for (years)</label><input class="input" id="<?= $pfx ?>-ret" name="retention_years" type="number" min="1" max="200" value="<?= e((string) ($t['retention_years'] ?? '')) ?>" placeholder="Hospital policy — leave empty if not set"></div>
  </div>
  <div class="check"><input type="checkbox" id="<?= $pfx ?>-rp" name="requires_patient" value="1" <?= !empty($t['requires_patient']) ? 'checked' : '' ?>><label for="<?= $pfx ?>-rp">Every record of this type belongs to a patient</label></div>
<?php }; ?>
<div class="page-head">
  <div><h1>Record types</h1><p>The kinds of records the records department keeps. Types in use can be renamed or retired, never removed.</p></div>
  <a class="btn btn-ghost" href="<?= e(url('/records')) ?>">Records</a>
</div>
<?php foreach ($types as $t): ?>
  <details class="card" id="t<?= (int) $t['id'] ?>" style="margin-bottom:.6rem">
    <summary><strong><?= e($t['name']) ?></strong> <span class="small muted">· <?= (int) $t['record_count'] ?> record<?= (int) $t['record_count'] === 1 ? '' : 's' ?><?= $t['requires_patient'] ? ' · patient records' : '' ?><?= $t['retention_years'] ? ' · keep ' . (int) $t['retention_years'] . ' years' : '' ?></span> <?= $t['is_active'] ? '' : '<span class="badge badge-muted">Retired</span>' ?></summary>
    <form method="post" action="<?= e(url('/records/types/' . (int) $t['id'])) ?>" style="margin-top:.75rem">
      <?= csrf_field() ?>
      <?php $fields($t, 't' . (int) $t['id']); ?>
      <div class="check"><input type="checkbox" id="ta<?= (int) $t['id'] ?>" name="is_active" value="1" <?= $t['is_active'] ? 'checked' : '' ?>><label for="ta<?= (int) $t['id'] ?>">In use (offered when creating records)</label></div>
      <div class="form-actions" style="justify-content:flex-start"><button class="btn btn-primary" type="submit">Save</button></div>
    </form>
  </details>
<?php endforeach; ?>
<section class="card" style="margin-top:1rem">
  <h2>Add a record type</h2>
  <form method="post" action="<?= e(url('/records/types')) ?>"><?= csrf_field() ?><?php $fields(null, 'new'); ?>
    <div class="form-actions" style="justify-content:flex-start"><button class="btn btn-primary" type="submit">Add type</button></div></form>
</section>
