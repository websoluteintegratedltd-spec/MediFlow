<div class="page-head"><div><h1>Database update</h1><p>MediFlow v<?= e($version) ?> includes database changes that must be applied before the system can be used.</p></div></div>
<section class="card" style="max-width:760px">
  <?php if (!$pending): ?>
    <div class="alert alert-success"><?= icon('check') ?><div>The database is up to date (<?= count($applied) ?> migrations applied).</div></div>
    <a class="btn btn-primary" href="<?= e(url('/dashboard')) ?>">Go to dashboard</a>
  <?php else: ?>
    <div class="alert alert-warning"><?= icon('alert') ?><div><strong>Take a database backup first</strong> (cPanel → Backup → Download a MySQL Database Backup, or phpMyAdmin → Export). Staff cannot use MediFlow until this update is applied.</div></div>
    <h2>Pending changes</h2>
    <ul class="list">
      <?php foreach ($pending as $version => $file): ?>
        <li><span class="mono"><?= e(basename($file)) ?></span><span class="badge badge-warn">Pending</span></li>
      <?php endforeach; ?>
    </ul>
    <form method="post" action="<?= e(url('/system/update')) ?>" style="margin-top:1rem" data-confirm="Apply the database update now? Make sure the backup has completed.">
      <?= csrf_field() ?>
      <div class="check">
        <input type="checkbox" id="backup_confirmed" name="backup_confirmed" value="1" required<?= aria_err('backup_confirmed') ?>>
        <label for="backup_confirmed">I have a current backup of this hospital's database.</label>
      </div>
      <?= field_error('backup_confirmed') ?>
      <div class="form-actions">
        <button type="submit" class="btn btn-primary" data-loading="Updating…"><span class="spinner" aria-hidden="true"></span><span data-label>Apply database update</span></button>
      </div>
    </form>
  <?php endif; ?>
</section>
