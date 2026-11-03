<?php /** Public legal page. $p, $html (already-escaped safe Markdown), $preview */ ?>
<?php if ($preview): ?>
  <div class="alert alert-warning" role="status"><?= icon('alert') ?><div><strong>Draft preview.</strong> This page is not published, so only staff who manage privacy can see it. <a href="<?= e(url('/privacy/legal/' . $p['slug'])) ?>">Edit page</a></div></div>
<?php endif; ?>
<article class="card prose">
  <h1><?= e($p['title']) ?></h1>
  <?php if ($p['updated_at']): ?><p class="small muted">Version <?= (int) $p['version'] ?> · last updated <?= e(fmt_datetime($p['updated_at'], false)) ?></p><?php endif; ?>
  <?= $html ?>
</article>
