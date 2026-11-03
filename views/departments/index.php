<div class="page-head">
  <div><h1>Departments</h1><p>Clinical and administrative units. Departments are deactivated rather than deleted, so history stays intact.</p></div>
  <a class="btn btn-primary" href="<?= e(url('/departments/new')) ?>"><?= icon('plus') ?> New department</a>
</div>
<section class="card">
  <?php if (!$departments): ?>
    <div class="empty"><?= icon('building') ?><p>No departments yet. Create your first one — for example General Outpatient, Paediatrics or Laboratory.</p>
      <a class="btn btn-primary" href="<?= e(url('/departments/new')) ?>"><?= icon('plus') ?> New department</a></div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th scope="col">Department</th><th scope="col">Code</th><th scope="col">Description</th><th scope="col" class="num">Active staff</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
        <tbody>
          <?php foreach ($departments as $d): ?>
            <tr>
              <td><strong><?= e($d['name']) ?></strong></td>
              <td class="mono"><?= e($d['code'] ?? '—') ?></td>
              <td class="muted"><?= e($d['description'] ?? '') ?></td>
              <td class="num"><?= (int) $d['staff_count'] ?></td>
              <td><?= $d['is_active'] ? '<span class="badge badge-ok">Active</span>' : '<span class="badge badge-muted">Inactive</span>' ?></td>
              <td style="white-space:nowrap">
                <a class="btn btn-ghost btn-sm" href="<?= e(url('/departments/' . (int) $d['id'] . '/edit')) ?>">Edit<span class="sr-only"> <?= e($d['name']) ?></span></a>
                <form method="post" action="<?= e(url('/departments/' . (int) $d['id'] . '/toggle')) ?>" style="display:inline" data-confirm="<?= $d['is_active'] ? 'Deactivate ' . e($d['name']) . '? It will no longer be offered for new staff or appointments.' : 'Reactivate ' . e($d['name']) . '?' ?>">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-ghost btn-sm"><?= $d['is_active'] ? 'Deactivate' : 'Reactivate' ?><span class="sr-only"> <?= e($d['name']) ?></span></button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
