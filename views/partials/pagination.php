<?php
/** Vars: $path, $query, $page, $total, $perPage, $label */
$pages = max(1, (int) ceil($total / $perPage));
if ($pages <= 1) {
    return;
}
?>
<nav class="pagination" aria-label="<?= e($label ?? 'Pages') ?>">
  <span class="muted small">Page <?= (int) $page ?> of <?= $pages ?> · <?= number_format($total) ?> records</span>
  <span style="display:flex;gap:.4rem">
    <?php if ($page > 1): ?><a class="btn btn-ghost btn-sm" href="<?= e(page_url($path, $query, $page - 1)) ?>" rel="prev">Previous</a><?php endif; ?>
    <?php if ($page < $pages): ?><a class="btn btn-ghost btn-sm" href="<?= e(page_url($path, $query, $page + 1)) ?>" rel="next">Next</a><?php endif; ?>
  </span>
</nav>
