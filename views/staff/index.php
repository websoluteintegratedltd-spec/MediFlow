<?php $statusBadge = ['active' => 'badge-ok', 'inactive' => 'badge-muted', 'suspended' => 'badge-err']; ?>
<div class="page-head">
  <div><h1>Staff</h1><p>Staff accounts, roles and departments.</p></div>
  <?php if ($canManage): ?><a class="btn btn-primary" href="<?= e(url('/staff/new')) ?>"><?= icon('plus') ?> Add staff member</a><?php endif; ?>
</div>
<section class="card">
  <form class="filters" method="get" action="<?= e(url('/staff')) ?>" role="search" aria-label="Filter staff">
    <div class="field"><label for="sq">Search</label><input class="input" id="sq" name="q" value="<?= e($filters['q']) ?>" placeholder="Name, email or staff no."></div>
    <div class="field"><label for="sr">Role</label>
      <select class="input" id="sr" name="role"><option value="">All roles</option>
        <?php foreach ($roles as $r): ?><option value="<?= e($r['slug']) ?>" <?= $filters['role'] === $r['slug'] ? 'selected' : '' ?>><?= e($r['name']) ?></option><?php endforeach; ?>
      </select></div>
    <div class="field"><label for="sd">Department</label>
      <select class="input" id="sd" name="department"><option value="">All departments</option>
        <?php foreach ($departments as $id => $n): ?><option value="<?= (int) $id ?>" <?= $filters['department'] === (string) $id ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?>
      </select></div>
    <div class="field"><label for="ss">Status</label>
      <select class="input" id="ss" name="status"><option value="">Any status</option>
        <?php foreach (['active' => 'Active', 'inactive' => 'Inactive', 'suspended' => 'Suspended'] as $v => $l): ?><option value="<?= $v ?>" <?= $filters['status'] === $v ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
      </select></div>
    <div><button class="btn btn-primary" type="submit"><?= icon('search') ?> Filter</button></div>
  </form>

  <?php if (!$rows): ?>
    <div class="empty"><?= icon('staff') ?><p>No staff match these filters.</p></div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th scope="col">Name</th><th scope="col">Staff no.</th><th scope="col">Role</th><th scope="col">Department</th><th scope="col">Status</th><th scope="col">Last sign-in</th></tr></thead>
        <tbody>
          <?php foreach ($rows as $s): ?>
            <tr>
              <td><a href="<?= e(url('/staff/' . (int) $s['id'])) ?>"><strong><?= e($s['first_name'] . ' ' . $s['last_name']) ?></strong></a><div class="muted small"><?= e($s['email']) ?></div></td>
              <td class="mono"><?= e($s['staff_no'] ?? '—') ?></td>
              <td><?= e($s['role_name']) ?><?php if ($s['job_title']): ?><div class="muted small"><?= e($s['job_title']) ?></div><?php endif; ?></td>
              <td><?= e($s['department_name'] ?? '—') ?></td>
              <td><span class="badge <?= $statusBadge[$s['status']] ?>"><?= e(ucfirst($s['status'])) ?></span><?php if ($s['must_change_password']): ?> <span class="badge badge-warn" title="Must set a new password at next sign-in">Temp. password</span><?php endif; ?></td>
              <td class="small"><?= e(fmt_datetime($s['last_login_at'])) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php MediFlow\Core\View::partial('pagination', ['path' => '/staff', 'query' => $filters, 'page' => $page, 'total' => $total, 'perPage' => $perPage, 'label' => 'Staff pages']); ?>
  <?php endif; ?>
</section>
