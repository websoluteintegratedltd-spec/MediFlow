<?php use MediFlow\Records\RecordService; /** $r, $files, $history */
$fmtSize = static fn ($b) => $b >= 1048576 ? round($b / 1048576, 1) . ' MB' : max(1, (int) round($b / 1024)) . ' KB';
$status = ['draft' => '<span class="badge badge-warn">Draft</span>', 'active' => '<span class="badge badge-ok">Filed</span>', 'deleted' => '<span class="badge badge-err">In trash</span>'];
$actions = ['created' => 'Created', 'edit' => 'Edited', 'delete' => 'Moved to trash', 'restore' => 'Restored']; ?>
<div class="page-head">
  <div><h1><?= e($r['title']) ?></h1>
    <p><span class="mono"><?= e($r['ref']) ?></span> · <?= e($r['type_name']) ?> · <?= $status[$r['status']] ?><?= $r['confidentiality'] === 'restricted' ? ' <span class="badge badge-warn">Restricted</span>' : '' ?> · version <?= (int) $r['version'] ?></p></div>
  <div style="display:flex;gap:.5rem;flex-wrap:wrap">
    <a class="btn btn-ghost" href="<?= e(url('/records')) ?>">All records</a>
    <?php if (can('records.manage') && $r['status'] !== 'deleted'): ?><a class="btn btn-primary" href="<?= e(url('/records/' . (int) $r['id'] . '/edit')) ?>"><?= icon('edit') ?> <?= $r['status'] === 'draft' ? 'Continue draft' : 'Edit' ?></a><?php endif; ?>
  </div>
</div>

<?php if ($r['status'] === 'deleted'): ?>
  <div class="alert alert-warning" role="status"><?= icon('alert') ?><div>Moved to the trash <?= e(fmt_datetime($r['deleted_at'])) ?> by <?= e($r['deleted_by_name'] ?? '') ?>. Reason: <?= e($r['delete_reason']) ?></div></div>
<?php endif; ?>

<div class="grid grid-2">
  <section class="card">
    <h2>Details</h2>
    <dl class="kv">
      <dt>Patient</dt><dd><?= $r['patient_id'] ? '<a href="' . e(url('/patients/' . (int) $r['patient_id'])) . '">' . e($r['last_name'] . ', ' . $r['first_name']) . '</a> <span class="mono small">' . e($r['patient_no']) . '</span>' : '—' ?></dd>
      <dt>Date of the record</dt><dd><?= e($r['record_date'] ?: '—') ?></dd>
      <dt>External reference</dt><dd><?= e($r['reference_no'] ?: '—') ?></dd>
      <dt>Created</dt><dd><?= e(fmt_datetime($r['created_at'])) ?> by <?= e($r['created_by_name'] ?? '—') ?></dd>
      <dt>Last updated</dt><dd><?= e(fmt_datetime($r['updated_at'])) ?> by <?= e($r['updated_by_name'] ?? '—') ?></dd>
      <?php if ($r['retention_years']): ?><dt>Retention</dt><dd><?= (int) $r['retention_years'] ?> years (hospital policy for this type)</dd><?php endif; ?>
    </dl>
    <?php if ($r['details']): ?><h3 style="font-size:.95rem;margin-top:1rem">Details</h3><p style="white-space:pre-wrap"><?= e($r['details']) ?></p><?php endif; ?>
  </section>
  <section class="card" id="files">
    <h2>Files</h2>
    <?php if (!$files): ?><p class="muted">No files attached.</p><?php else: ?>
      <ul class="list"><?php foreach ($files as $f): ?>
        <li><span><strong><?= e($f['original_name']) ?></strong><br><span class="small muted"><?= e($fmtSize((int) $f['size_bytes'])) ?> · <?= e(fmt_datetime($f['created_at'])) ?> · <?= e($f['uploaded_by_name'] ?? '') ?></span></span>
          <span style="display:flex;gap:.35rem;flex-wrap:wrap">
            <?php if (RecordService::inline($f['mime'])): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('/records/' . (int) $r['id'] . '/files/' . (int) $f['id'], ['view' => 1])) ?>" target="_blank" rel="noopener">View</a><?php endif; ?>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('/records/' . (int) $r['id'] . '/files/' . (int) $f['id'])) ?>"><?= icon('download') ?> Download</a>
            <?php if (can('records.manage') && $r['status'] !== 'deleted'): ?>
              <form method="post" action="<?= e(url('/records/' . (int) $r['id'] . '/files/' . (int) $f['id'] . '/delete')) ?>" data-confirm="Remove <?= e($f['original_name']) ?> from this record?"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit">Remove</button></form>
            <?php endif; ?>
          </span></li>
      <?php endforeach; ?></ul>
    <?php endif; ?>
    <?php if (can('records.manage') && $r['status'] !== 'deleted'): ?><p class="small" style="margin-top:.75rem"><a href="<?= e(url('/records/' . (int) $r['id'] . '/edit')) ?>">Add files</a></p><?php endif; ?>
  </section>
</div>

<section class="card" style="margin-top:1rem">
  <h2>History</h2>
  <?php if (!$history): ?><p class="muted">No changes since it was created.</p><?php else: ?>
    <ul class="list"><?php foreach ($history as $h): $snap = json_decode($h['snapshot'], true) ?: []; ?>
      <li style="display:block"><strong><?= e($actions[$h['action']] ?? $h['action']) ?></strong> — <?= e(fmt_datetime($h['created_at'])) ?> by <?= e($h['changed_by_name'] ?? '—') ?><?= $h['client_uuid'] ? ' <span class="badge badge-info">uploaded from an offline draft</span>' : '' ?>
        <details><summary class="small">Version <?= (int) $h['version'] ?> before this change</summary>
          <dl class="kv small" style="margin-top:.4rem"><dt>Title</dt><dd><?= e($snap['title'] ?? '') ?></dd><dt>Date</dt><dd><?= e($snap['record_date'] ?? '—') ?></dd>
            <dt>External ref</dt><dd><?= e($snap['reference_no'] ?? '—') ?></dd><dt>Access</dt><dd><?= e($snap['confidentiality'] ?? '') ?></dd><dt>Details</dt><dd style="white-space:pre-wrap"><?= e($snap['details'] ?? '') ?></dd></dl></details></li>
    <?php endforeach; ?></ul>
  <?php endif; ?>
</section>

<?php if (can('records.manage')): ?>
  <section class="card" style="margin-top:1rem">
    <?php if ($r['status'] !== 'deleted'): ?>
      <details><summary>Delete this record</summary>
        <form method="post" action="<?= e(url('/records/' . (int) $r['id'] . '/delete')) ?>" class="filters" style="margin-top:.6rem" data-confirm="Move this record to the trash? It can be restored later.">
          <?= csrf_field() ?>
          <div class="field" style="flex:2 1 240px"><label for="f-del">Reason</label><input class="input" id="f-del" name="reason" maxlength="255" required minlength="5"></div>
          <div><button class="btn btn-ghost" type="submit">Move to trash</button></div>
        </form></details>
    <?php else: ?>
      <form method="post" action="<?= e(url('/records/' . (int) $r['id'] . '/restore')) ?>" style="display:inline"><?= csrf_field() ?><button class="btn btn-primary" type="submit">Restore record</button></form>
      <?php if (can('records.purge')): ?>
        <details style="margin-top:1rem"><summary>Delete permanently</summary>
          <p class="small">This removes the record, its files and its history for good. Only do this for records created by mistake or past their retention period. The audit log keeps a note that it happened.</p>
          <form method="post" action="<?= e(url('/records/' . (int) $r['id'] . '/purge')) ?>" class="filters" data-confirm="Permanently delete <?= e($r['ref']) ?>? This cannot be undone.">
            <?= csrf_field() ?>
            <div class="field"><label for="f-purge">Type <span class="mono"><?= e($r['ref']) ?></span> to confirm</label><input class="input mono" id="f-purge" name="confirm_ref" required autocomplete="off"></div>
            <div><button class="btn btn-ghost" type="submit">Delete permanently</button></div>
          </form></details>
      <?php endif; ?>
    <?php endif; ?>
  </section>
<?php endif; ?>
