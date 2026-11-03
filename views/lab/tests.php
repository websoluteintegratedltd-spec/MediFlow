<?php $fmt = static fn ($v) => $v === null ? '' : rtrim(rtrim((string) $v, '0'), '.'); ?>
<div class="page-head">
  <div><h1>Laboratory test catalogue</h1><p>Units and reference ranges must be your laboratory's own validated values. Edits apply to new requests only.</p></div>
  <div style="display:flex;gap:.5rem;flex-wrap:wrap">
    <form method="post" action="<?= e(url('/lab/tests/import')) ?>" data-confirm="Add common test names (no units or ranges) that are not already in the catalogue?">
      <?= csrf_field() ?><button class="btn btn-ghost" type="submit">Add common test names</button>
    </form>
    <a class="btn btn-primary" href="<?= e(url('/lab/tests/new')) ?>"><?= icon('plus') ?> New test</a>
  </div>
</div>
<section class="card">
  <?php if (!$tests): ?>
    <div class="empty"><?= icon('flask') ?><p>No tests yet. Add your tests, or start from the list of common test names and fill in your own ranges.</p></div>
  <?php else: ?>
    <div class="table-wrap"><table class="table">
      <thead><tr><th scope="col">Code</th><th scope="col">Test</th><th scope="col">Category</th><th scope="col">Type</th><th scope="col">Reference</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
      <tbody>
        <?php foreach ($tests as $t): $noRange = $t['result_type'] === 'numeric' && $t['ref_low'] === null && $t['ref_high'] === null && !$t['reference_text']; ?>
          <tr>
            <td class="mono"><?= e($t['code']) ?></td>
            <td><strong><?= e($t['name']) ?></strong><?= $t['specimen'] ? '<div class="small muted">' . e($t['specimen']) . '</div>' : '' ?></td>
            <td><?= e($t['category']) ?></td>
            <td><?= e(ucfirst($t['result_type'])) ?><?= $t['result_type'] === 'choice' ? '<div class="small muted">' . e($t['choices']) . '</div>' : '' ?></td>
            <td><?php if ($noRange): ?><span class="badge badge-warn">Range not set</span><?php else: ?><?= e(trim(($t['ref_low'] !== null || $t['ref_high'] !== null ? $fmt($t['ref_low']) . ' – ' . $fmt($t['ref_high']) . ' ' : '') . ($t['unit'] ?? '') . ' ' . ($t['reference_text'] ?? ''))) ?><?php endif; ?></td>
            <td><?= $t['is_active'] ? '<span class="badge badge-ok">Active</span>' : '<span class="badge badge-muted">Inactive</span>' ?></td>
            <td><a class="btn btn-ghost btn-sm" href="<?= e(url('/lab/tests/' . (int) $t['id'] . '/edit')) ?>">Edit<span class="sr-only"> <?= e($t['name']) ?></span></a></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
</section>
