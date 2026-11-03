<div class="card" style="text-align:center">
  <p class="muted mono">Error <?= (int) $status ?></p>
  <h1><?= e($title) ?></h1>
  <?php if (!empty($message)): ?><p class="muted"><?= e($message) ?></p><?php endif; ?>
  <div class="form-actions" style="justify-content:center">
    <a class="btn btn-primary" href="<?= e(url('/')) ?>">Go to start page</a>
  </div>
</div>
