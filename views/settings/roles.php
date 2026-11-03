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

<?php if ($canEdit): ?>
<section class="card" style="margin-top:1rem" id="mfa" aria-labelledby="h-mfa">
  <h2 id="h-mfa"><?= icon('shield') ?> Required two-factor sign-in</h2>
  <p class="muted">Staff in the selected roles must set up an authenticator app before they can use MediFlow. Recommended for administrators and anyone with access to clinical or financial records.</p>
  <form method="post" action="<?= e(url('/roles/mfa')) ?>">
    <?= csrf_field() ?>
    <div class="grid grid-2" style="gap:.4rem 1rem">
      <?php foreach ($roles as $r): if (!$r['is_staff']) { continue; } ?>
        <div class="check"><input type="checkbox" id="mfa-<?= e($r['slug']) ?>" name="mfa_roles[]" value="<?= e($r['slug']) ?>" <?= in_array($r['slug'], $mfaRoles, true) ? 'checked' : '' ?>><label for="mfa-<?= e($r['slug']) ?>"><?= e($r['name']) ?></label></div>
      <?php endforeach; ?>
    </div>
    <div class="form-actions" style="justify-content:flex-start"><button class="btn btn-primary" type="submit">Save requirement</button></div>
  </form>
</section>
<?php endif; ?>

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
