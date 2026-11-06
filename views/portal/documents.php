<?php use MediFlow\Clinical\DocumentService; /** $docs */ ?>
<h1 class="portal-h1">Documents</h1>
<p class="muted">Letters, certificates and discharge summaries the hospital has shared with you.</p>
<?php if (!$docs): ?>
  <div class="card empty"><?= icon('file') ?><p>No documents yet.</p></div>
<?php else: ?>
  <ul class="list card"><?php foreach ($docs as $d): ?>
    <li><span><strong><?= e(DocumentService::TYPES[$d['type']]) ?></strong><br><span class="small muted"><?= e(fmt_datetime($d['issued_at'], false)) ?> · <?= e($d['author_name']) ?></span></span>
      <a class="btn btn-ghost btn-sm" href="<?= e(url('/portal/documents/' . (int) $d['id'])) ?>">View / print</a></li>
  <?php endforeach; ?></ul>
<?php endif; ?>
