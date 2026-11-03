<?php
$statusBadge = ['running' => 'badge-warn', 'succeeded' => 'badge-ok', 'failed_rolled_back' => 'badge-err', 'failed_rollback_error' => 'badge-err', 'rolled_back' => 'badge-info'];
$latestSucceeded = null;
foreach ($history as $h) {
    if ($h['status'] === 'succeeded') { $latestSucceeded = (int) $h['id']; break; }
}
?>
<div class="page-head">
  <div><h1>Software updates</h1><p>Installed version <strong><?= e($current) ?></strong>. Updates are signed by Web Solute and verified before anything changes; your configuration, uploads and patient data are never overwritten.</p></div>
  <a class="btn btn-ghost" href="<?= e(url('/system/licence')) ?>">Licence: <?= e($licence['label']) ?></a>
</div>

<?php if ($maintenance): ?><div class="alert alert-warning"><?= icon('alert') ?><div>Maintenance mode is ON (since <?= e(fmt_datetime($maintenance['since'] ?? null)) ?>). Staff cannot use MediFlow until it ends.</div></div><?php endif; ?>
<?php if ($result): ?>
  <section class="card" style="margin-bottom:1rem">
    <h2>Update log — <span class="badge <?= $statusBadge[$result['status']] ?? 'badge-muted' ?>"><?= e(str_replace('_', ' ', $result['status'])) ?></span></h2>
    <pre class="mono small" style="white-space:pre-wrap;overflow-wrap:anywhere"><?= e(implode("\n", $result['log'])) ?></pre>
  </section>
<?php endif; ?>

<div class="grid grid-2">
  <section class="card">
    <h2>Get an update</h2>
    <?php if ($licence['state'] === 'no_key'): ?>
      <p class="muted">The Web Solute verification key is not installed in this copy, so updates cannot be verified.</p>
    <?php else: ?>
      <form method="post" action="<?= e(url('/system/updates/check')) ?>"><?= csrf_field() ?>
        <button class="btn btn-primary" type="submit" data-loading="Checking…"><span class="spinner" aria-hidden="true"></span><span data-label><?= icon('refresh') ?> Check for updates online</span></button></form>
      <h3 style="margin-top:1.25rem">Or upload a package</h3>
      <p class="small muted">For servers without internet access: upload the <code>.tar.gz</code> file and paste the signed manifest from Web Solute.</p>
      <form method="post" action="<?= e(url('/system/updates/upload')) ?>" enctype="multipart/form-data" novalidate>
        <?= csrf_field() ?>
        <div class="field"><label for="f-pkg">Package (.tar.gz)</label><input class="input" type="file" id="f-pkg" name="package" accept=".gz,application/gzip" required></div>
        <div class="field" style="margin-top:.75rem"><label for="f-man">Signed manifest</label><textarea class="input mono" id="f-man" name="manifest" rows="3" spellcheck="false" required></textarea></div>
        <div class="form-actions"><button class="btn btn-ghost" type="submit">Verify package</button></div>
      </form>
    <?php endif; ?>
  </section>

  <section class="card">
    <h2>Ready to install</h2>
    <?php if (!$staged): ?><p class="muted">No verified packages waiting.</p><?php endif; ?>
    <?php foreach ($staged as $v => $s): $m = $s['manifest']; ?>
      <article class="note">
        <strong>Version <?= e($v) ?></strong> <span class="small muted">released <?= e($m['released_on'] ?? '—') ?> · <?= e(number_format((int) $m['size'] / 1024)) ?> KB</span>
        <?php if (!empty($m['notes'])): ?><p class="small" style="white-space:pre-wrap"><?= e($m['notes']) ?></p><?php endif; ?>
        <?php if ($version !== $v): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('/system/updates', ['version' => $v])) ?>">Run pre-update checks</a><?php endif; ?>
      </article>
    <?php endforeach; ?>
    <?php if ($preflight): $allOk = !in_array(false, array_column($preflight, 1), true); ?>
      <h3>Pre-update checks for <?= e($version) ?></h3>
      <ul class="list">
        <?php foreach ($preflight as [$name, $ok, $detail]): ?>
          <li><span><strong><?= e($name) ?></strong><br><span class="small muted"><?= e($detail) ?></span></span><span class="badge <?= $ok ? 'badge-ok' : 'badge-err' ?>"><?= $ok ? 'OK' : 'Blocked' ?></span></li>
        <?php endforeach; ?>
      </ul>
      <?php if ($allOk): ?>
        <form method="post" action="<?= e(url('/system/updates/apply')) ?>" data-confirm="Install version <?= e($version) ?> now? Staff will see a maintenance message for a few minutes. A full backup is taken first and the update rolls back automatically if anything fails.">
          <?= csrf_field() ?><input type="hidden" name="version" value="<?= e($version) ?>">
          <div class="check" style="margin-top:.75rem"><input type="checkbox" id="f-ok" name="confirm" value="1" required><label for="f-ok">Staff have been told about a short maintenance window.</label></div>
          <div class="form-actions"><button class="btn btn-primary" type="submit" data-loading="Updating… do not close this page"><span class="spinner" aria-hidden="true"></span><span data-label>Back up &amp; install <?= e($version) ?></span></button></div>
        </form>
      <?php else: ?><p class="small muted">Resolve the blocked checks first.</p><?php endif; ?>
    <?php endif; ?>
  </section>
</div>

<section class="card" style="margin-top:1rem">
  <h2>Update history</h2>
  <?php if (!$history): ?><p class="muted">No updates installed through this screen yet.</p><?php endif; ?>
  <?php foreach ($history as $h): ?>
    <details class="note">
      <summary><strong><?= e($h['from_version']) ?> → <?= e($h['to_version']) ?></strong> <span class="badge <?= $statusBadge[$h['status']] ?>"><?= e(str_replace('_', ' ', $h['status'])) ?></span>
        <span class="small muted"><?= e(fmt_datetime($h['started_at'])) ?> · <?= e($h['source']) ?> · <?= e($h['started_by_name'] ?? '') ?></span></summary>
      <pre class="mono small" style="white-space:pre-wrap;overflow-wrap:anywhere"><?= e((string) $h['log']) ?></pre>
      <?php if ((int) $h['id'] === $latestSucceeded && $h['code_backup']): ?>
        <form method="post" action="<?= e(url('/system/updates/' . (int) $h['id'] . '/rollback')) ?>" data-confirm="Roll back to <?= e($h['from_version']) ?>?">
          <?= csrf_field() ?>
          <div class="check"><input type="checkbox" id="rb-db-<?= (int) $h['id'] ?>" name="with_database" value="1"><label for="rb-db-<?= (int) $h['id'] ?>">Also restore the database from before the update. <strong>Everything recorded since <?= e(fmt_datetime($h['started_at'])) ?> will be lost.</strong> Only needed if the release changed the database in a way the old version cannot use.</label></div>
          <div class="form-actions" style="justify-content:flex-start"><button class="btn btn-ghost btn-sm" type="submit">Roll back to <?= e($h['from_version']) ?></button></div>
        </form>
      <?php endif; ?>
    </details>
  <?php endforeach; ?>
</section>
