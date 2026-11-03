<div class="page-head">
  <div><h1><?= e($role['name']) ?></h1><p><?= e($role['description']) ?></p></div>
  <a class="btn btn-ghost" href="<?= e(url('/roles')) ?>">Back to roles</a>
</div>
<?php if (!$role['is_staff']): ?>
  <div class="alert alert-info"><?= icon('info') ?><div>This is a patient-portal role. It can only hold the patient portal permission; staff permissions are ignored.</div></div>
<?php endif; ?>
<form method="post" action="<?= e(url('/roles/' . (int) $role['id'])) ?>" data-confirm="Save permission changes for <?= e($role['name']) ?>? Users with this role are affected immediately.">
  <?= csrf_field() ?>
  <?php foreach ($permissions as $module => $perms): ?>
    <fieldset class="perm-group card">
      <legend><?= e($module) ?></legend>
      <div class="perm-grid">
        <?php foreach ($perms as $p): $id = 'p' . (int) $p['id']; ?>
          <div class="check">
            <input type="checkbox" id="<?= $id ?>" name="permissions[]" value="<?= (int) $p['id'] ?>" <?= isset($granted[(int) $p['id']]) ? 'checked' : '' ?>>
            <label for="<?= $id ?>"><?= e($p['description']) ?> <span class="muted mono">(<?= e($p['slug']) ?>)</span></label>
          </div>
        <?php endforeach; ?>
      </div>
    </fieldset>
  <?php endforeach; ?>
  <div class="form-actions">
    <a class="btn btn-ghost" href="<?= e(url('/roles')) ?>">Cancel</a>
    <button type="submit" class="btn btn-primary">Save permissions</button>
  </div>
</form>
