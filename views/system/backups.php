<?php /** $configured, $rows, $lastOk, $lastCron, $due */
$freq = (string) setting('backup.frequency_hours', '24');
$fmtSize = static fn ($b) => $b === null ? '—' : ($b >= 1048576 ? round($b / 1048576, 1) . ' MB' : max(1, (int) round($b / 1024)) . ' KB');
?>
<div class="page-head">
  <div><h1>Backups</h1><p>Encrypted copies of the database, uploaded documents and configuration.</p></div>
  <?php if ($configured): ?>
    <form method="post" action="<?= e(url('/system/backups/run')) ?>"><?= csrf_field() ?><button class="btn btn-primary" type="submit" data-loading="Backing up…"><span class="spinner" aria-hidden="true"></span><span data-label><?= icon('database') ?> Back up now</span></button></form>
  <?php endif; ?>
</div>

<?php if (!$configured): ?>
  <div class="alert alert-warning" role="status"><?= icon('alert') ?><div><strong>Backups are not set up yet.</strong> Choose a backup passphrase below to start.</div></div>
<?php else: ?>
  <div class="alert <?= $lastOk && !$due ? 'alert-success' : 'alert-warning' ?>" role="status"><?= icon($lastOk && !$due ? 'check' : 'alert') ?><div>
    Last successful backup: <strong><?= $lastOk ? e(fmt_datetime($lastOk)) : 'never' ?></strong>.
    <?php if ($freq === '0'): ?>Scheduled backups are off.<?php else: ?>Scheduled every <?= (int) $freq ?> hours<?= $due ? ' — <strong>a backup is due</strong>' : '' ?>.<?php endif; ?>
    Scheduler last ran: <?= $lastCron ? e(fmt_datetime((string) $lastCron)) : '<strong>never</strong> — set up the cron job (see below)' ?>.
  </div></div>
<?php endif; ?>

<section class="card" style="margin-bottom:1rem">
  <h2>History</h2>
  <?php if (!$rows): ?>
    <p class="muted">No backups yet.</p>
  <?php else: ?>
    <div class="table-wrap"><table class="table">
      <caption class="sr-only">Backup history</caption>
      <thead><tr><th scope="col">Started</th><th scope="col">Type</th><th scope="col">Status</th><th scope="col" class="num">Size</th><th scope="col">Contents</th><th scope="col">Restore test</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $b): ?>
        <tr>
          <td><?= e(fmt_datetime($b['started_at'])) ?><?= $b['by_name'] ? '<br><span class="small muted">' . e($b['by_name']) . '</span>' : '' ?></td>
          <td><?= e(ucfirst($b['kind'])) ?></td>
          <td><?= match ($b['status']) { 'ok' => '<span class="badge badge-ok">OK</span>', 'failed' => '<span class="badge badge-err">Failed</span>', default => '<span class="badge badge-info">Running</span>' } ?>
            <?php if ($b['error']): ?><br><span class="small muted"><?= e($b['error']) ?></span><?php endif; ?></td>
          <td class="num"><?= e($fmtSize($b['size'] !== null ? (int) $b['size'] : null)) ?></td>
          <td class="small"><?= $b['status'] === 'ok' ? (int) $b['db_tables'] . ' tables, ' . number_format((int) $b['db_rows']) . ' rows, ' . (int) $b['files'] . ' files' : '—' ?></td>
          <td class="small"><?php if ($b['verified_at']): ?><?= $b['verify_ok'] ? '<span class="badge badge-ok">Passed</span>' : '<span class="badge badge-err">Failed</span>' ?> <?= e(fmt_datetime($b['verified_at'])) ?><br><span class="muted"><?= e((string) $b['verify_note']) ?></span><?php else: ?><span class="muted"><?= $b['file'] ? 'Not tested' : e((string) $b['verify_note'] ?: '—') ?></span><?php endif; ?></td>
          <td>
            <?php if ($b['status'] === 'ok' && $b['file']): ?>
              <details><summary class="small">Test / download</summary>
                <form method="post" action="<?= e(url('/system/backups/' . (int) $b['id'] . '/verify')) ?>" style="margin:.5rem 0">
                  <?= csrf_field() ?>
                  <label class="small" for="vp<?= (int) $b['id'] ?>">Backup passphrase (optional — proves it opens the file)</label>
                  <input class="input" type="password" id="vp<?= (int) $b['id'] ?>" name="passphrase" autocomplete="off">
                  <button class="btn btn-ghost btn-sm" type="submit" style="margin-top:.4rem">Run restore test</button>
                </form>
                <form method="post" action="<?= e(url('/system/backups/' . (int) $b['id'] . '/download')) ?>">
                  <?= csrf_field() ?>
                  <label class="small" for="dp<?= (int) $b['id'] ?>">Your account password</label>
                  <input class="input" type="password" id="dp<?= (int) $b['id'] ?>" name="password" autocomplete="current-password" required>
                  <button class="btn btn-ghost btn-sm" type="submit" style="margin-top:.4rem"><?= icon('download') ?> Download</button>
                </form>
              </details>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
</section>

<div class="grid grid-2">
  <section class="card">
    <h2><?= $configured ? 'Change backup passphrase' : 'Set backup passphrase' ?></h2>
    <p class="small">Backups are encrypted with AES-256-GCM using a key derived from this passphrase. <strong>Store it somewhere safe away from this server</strong> (for example a sealed envelope with the hospital director and a password manager). Without it, a backup cannot be restored onto a new server — neither MediFlow nor Web Solute can recover it.</p>
    <?php if ($configured): ?><p class="small muted">Set <?= e(fmt_datetime((string) setting('backup.passphrase_set_at'))) ?>. Changing it affects new backups only; older backups still need the old passphrase.</p><?php endif; ?>
    <form method="post" action="<?= e(url('/system/backups/passphrase')) ?>" novalidate>
      <?= csrf_field() ?>
      <?php MediFlow\Core\View::partial('password', ['name' => 'passphrase', 'label' => 'Backup passphrase', 'autocomplete' => 'new-password', 'meter' => true]); ?>
      <p class="hint">At least 12 characters, with upper- and lower-case letters and a number. A short sentence is easiest to keep.</p>
      <?php MediFlow\Core\View::partial('password', ['name' => 'passphrase_confirmation', 'label' => 'Repeat passphrase', 'autocomplete' => 'new-password']); ?>
      <?php if ($configured): ?><?php MediFlow\Core\View::partial('password', ['name' => 'password', 'label' => 'Your account password', 'autocomplete' => 'current-password']); ?><?php endif; ?>
      <div class="check" style="margin-top:.75rem"><input type="checkbox" id="f-understood" name="understood" value="1"><label for="f-understood">I have stored this passphrase safely and understand it cannot be recovered.</label></div>
      <?= field_error('understood') ?>
      <div class="form-actions" style="justify-content:flex-start"><button class="btn btn-primary" type="submit">Save passphrase</button></div>
    </form>
  </section>
  <section class="card">
    <h2>Schedule and retention</h2>
    <form method="post" action="<?= e(url('/system/backups/schedule')) ?>">
      <?= csrf_field() ?>
      <?php MediFlow\Core\View::partial('select', ['name' => 'frequency_hours', 'label' => 'Automatic backup', 'value' => $freq, 'options' => ['0' => 'Off (manual only)', '6' => 'Every 6 hours', '12' => 'Every 12 hours', '24' => 'Daily', '48' => 'Every 2 days', '168' => 'Weekly']]); ?>
      <?php MediFlow\Core\View::partial('field', ['name' => 'keep', 'label' => 'Backups to keep on this server', 'type' => 'number', 'value' => (string) setting('backup.keep', '14'), 'attrs' => 'min="1" max="365"', 'hint' => 'Older backup files are deleted automatically. Keep off-site copies separately.']); ?>
      <div class="form-actions" style="justify-content:flex-start"><button class="btn btn-primary" type="submit">Save schedule</button></div>
    </form>
    <h3 style="margin-top:1.25rem;font-size:.95rem">Scheduler (cron job)</h3>
    <p class="small">Automatic backups and housekeeping need one cron job. In cPanel → Cron Jobs, add (every 15 minutes):</p>
    <pre class="mono small" style="white-space:pre-wrap;overflow-wrap:anywhere;background:var(--surface-2);padding:.6rem;border-radius:8px">*/15 * * * * php <?= e(str_replace('\\', '/', MF_ROOT)) ?>/bin/cron.php &gt;/dev/null 2&gt;&amp;1</pre>
    <h3 style="margin-top:1.25rem;font-size:.95rem">Restoring</h3>
    <p class="small">Restores replace live data, so they are done from the server command line (<span class="mono">bin/restore.php</span>), never from the browser. See <span class="mono">docs/BACKUP_RESTORE.md</span>. Run a restore test regularly.</p>
  </section>
</div>
