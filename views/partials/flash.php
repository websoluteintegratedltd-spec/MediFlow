<?php
/** Inline alerts for the current page. $flashStyle = 'alert' (inline) or 'toast'. */
$items = \MediFlow\Core\Session::flashes();
if (!$items) {
    return;
}
$iconFor = ['success' => 'check', 'error' => 'alert', 'warning' => 'alert', 'info' => 'info'];
if (($flashStyle ?? 'toast') === 'toast'): ?>
<div class="toasts" role="region" aria-label="Notifications">
  <?php foreach ($items as $f): ?>
    <div class="toast toast-<?= e($f['type']) ?>" role="<?= $f['type'] === 'error' ? 'alert' : 'status' ?>">
      <?= e($f['message']) ?>
      <button type="button" aria-label="Dismiss notification"><?= icon('x', 'icon') ?></button>
    </div>
  <?php endforeach; ?>
</div>
<?php else: ?>
  <?php foreach ($items as $f): ?>
    <div class="alert alert-<?= e($f['type']) ?>" role="<?= $f['type'] === 'error' ? 'alert' : 'status' ?>">
      <?= icon($iconFor[$f['type']] ?? 'info') ?><div><?= e($f['message']) ?></div>
    </div>
  <?php endforeach; ?>
<?php endif; ?>
