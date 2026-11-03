<div class="page-head">
  <div><h1>Roles &amp; permissions</h1><p>What each role can do. Permissions are enforced on the server for every request.</p></div>
</div>

<section class="card" aria-labelledby="h-roles">
  <h2 id="h-roles">Roles</h2>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th scope="col">Role</th><th scope="col">Description</th><th scope="col" class="num">Users</th><th scope="col" class="num">Permissions</th><?php if ($canEdit): ?><th scope="col"><span class="sr-only">Actions</span></th><?php endif; ?></tr></thead>
      <tbody>
        <?php foreach ($roles as $r): ?>
          <tr>
            <td><strong><?= e($r['name']) ?></strong><?php if (!$r['is_staff']): ?> <span class="badge badge-muted">Portal</span><?php endif; ?></td>
            <td class="muted"><?= e($r['description']) ?></td>
            <td class="num"><?= (int) $r['user_count'] ?></td>
            <td class="num"><?= (int) $r['perm_count'] ?></td>
            <?php if ($canEdit): ?>
              <td><?php if ($r['slug'] === 'super_admin'): ?><span class="badge badge-muted" title="Protected so the hospital can never be locked out">Protected</span><?php else: ?><a class="btn btn-ghost btn-sm" href="<?= e(url('/roles/' . (int) $r['id'])) ?>">Edit<span class="sr-only"> <?= e($r['name']) ?></span></a><?php endif; ?></td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<section class="card" style="margin-top:1rem" aria-labelledby="h-matrix">
  <h2 id="h-matrix">Permission matrix</h2>
  <div class="table-wrap">
    <table class="table matrix">
      <caption>✓ = granted. Rows are permissions, columns are roles.</caption>
      <thead><tr><th scope="col">Permission</th><?php foreach ($roles as $r): ?><th scope="col" class="rot"><?= e($r['name']) ?></th><?php endforeach; ?></tr></thead>
      <tbody>
        <?php foreach ($permissions as $module => $perms): ?>
          <tr><th scope="rowgroup" colspan="<?= count($roles) + 1 ?>" style="text-transform:capitalize"><?= e($module) ?></th></tr>
          <?php foreach ($perms as $p): ?>
            <tr>
              <th scope="row" style="text-transform:none;font-weight:500;background:transparent;color:var(--text);white-space:normal;font-size:.85rem;letter-spacing:0"><?= e($p['description']) ?></th>
              <?php foreach ($roles as $r): $has = isset($matrix[(int) $r['id']][(int) $p['id']]); ?>
                <td style="text-align:center"><?= $has ? '<span class="tick" aria-label="Granted">✓</span>' : '<span class="muted" aria-label="Not granted">·</span>' ?></td>
              <?php endforeach; ?>
            </tr>
          <?php endforeach; ?>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
