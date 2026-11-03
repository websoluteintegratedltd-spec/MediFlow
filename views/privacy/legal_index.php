<?php /** $pages */ ?>
<div class="page-head">
  <div><h1>Legal pages</h1><p>Public policies shown in the footer of every page once published.</p></div>
  <a class="btn btn-ghost" href="<?= e(url('/privacy')) ?>">Data protection</a>
</div>
<div class="alert alert-info" role="note"><?= icon('info') ?><div>The defaults are <strong>draft templates</strong>. They describe how MediFlow works, but the hospital's legal positions (lawful bases, retention periods, refund rules, contacts) are left as <strong>[bracketed items]</strong>. Have them completed and reviewed by your Data Protection Officer or lawyer before publishing. Publishing these pages does not by itself make the hospital compliant with the NDPA or any other law.</div></div>
<div class="table-wrap">
  <table class="table">
    <caption class="sr-only">Legal pages</caption>
    <thead><tr><th scope="col">Page</th><th scope="col">Status</th><th scope="col">Version</th><th scope="col">Last updated</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
    <tbody>
    <?php foreach ($pages as $slug => $p): ?>
      <tr>
        <td><strong><?= e($p['title']) ?></strong><br><span class="small muted mono">/legal/<?= e($slug) ?></span></td>
        <td><?php if ($p['is_published']): ?><span class="badge badge-ok">Published</span><?php elseif ($p['version']): ?><span class="badge badge-warn">Draft</span><?php else: ?><span class="badge badge-muted">Template</span><?php endif; ?></td>
        <td><?= $p['version'] ? (int) $p['version'] : '—' ?></td>
        <td><?= $p['updated_at'] ? e(fmt_datetime($p['updated_at'])) : '—' ?></td>
        <td style="text-align:right"><a class="btn btn-ghost btn-sm" href="<?= e(url('/privacy/legal/' . $slug)) ?>">Edit</a> <a class="btn btn-ghost btn-sm" href="<?= e(url('/legal/' . $slug)) ?>" target="_blank" rel="noopener">View</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
