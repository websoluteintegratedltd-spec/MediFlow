<?php
use MediFlow\Core\View;
$s = $status;
$l = $s['licence'];
$badge = ['active' => 'badge-ok', 'expiring' => 'badge-warn', 'grace' => 'badge-warn', 'expired' => 'badge-err', 'suspended' => 'badge-err', 'invalid' => 'badge-err', 'unlicensed' => 'badge-muted', 'no_key' => 'badge-muted', 'not_started' => 'badge-info'][$s['state']] ?? 'badge-muted';
?>
<div class="page-head">
  <div><h1>Licence</h1><p>MediFlow is licensed software by Web Solute Integrated Ltd. A licence never affects access to patient records, clinical work, billing or data export.</p></div>
  <a class="btn btn-ghost" href="<?= e(url('/system/updates')) ?>">Software updates</a>
</div>

<section class="card">
  <div class="card-head"><h2>Status</h2><span class="badge <?= $badge ?>"><?= e($s['label']) ?></span></div>
  <p><?= e($s['message']) ?></p>
  <dl class="kv">
    <dt>Installation ID</dt><dd class="mono"><?= e($installId) ?></dd>
    <?php if ($l): ?>
      <dt>Licensed to</dt><dd><?= e($l['hospital_name'] ?? '—') ?></dd>
      <dt>Plan</dt><dd><?= e($l['plan_name'] ?? $l['plan'] ?? '—') ?></dd>
      <dt>Licence ID</dt><dd class="mono"><?= e($l['licence_id'] ?? '—') ?></dd>
      <dt>Period</dt><dd><?= e($l['starts_on']) ?> to <?= e($l['expires_on']) ?> (grace <?= (int) ($l['grace_days'] ?? 30) ?> days)</dd>
      <dt>Support &amp; updates until</dt><dd><?= e($l['support_until'] ?? $l['expires_on']) ?></dd>
      <dt>Staff accounts</dt><dd><?= $s['user_limit'] ? 'Up to ' . (int) $s['user_limit'] . ' active' : 'Unlimited' ?></dd>
      <dt>Modules</dt><dd><?= e(implode(', ', (array) ($l['modules'] ?? [])) ?: '—') ?></dd>
      <dt>Issued</dt><dd><?= e($l['issued_at'] ?? '—') ?></dd>
    <?php endif; ?>
    <dt>Updates</dt><dd><?= $s['updates_allowed'] ? '<span class="badge badge-ok">Included</span>' : '<span class="badge badge-muted">Not available</span>' ?></dd>
  </dl>
</section>

<?php if ($s['state'] !== 'no_key'): ?>
<div class="grid grid-2" style="margin-top:1rem">
  <section class="card">
    <h2>Online check</h2>
    <p class="small muted">Optional. MediFlow verifies licences offline; an online check simply fetches the latest licence (e.g. after renewal).</p>
    <form method="post" action="<?= e(url('/system/licence/connection')) ?>" novalidate>
      <?= csrf_field() ?>
      <div class="form-grid">
        <?php View::partial('field', ['name' => 'server_url', 'label' => 'Licensing server address', 'value' => old('server_url', $serverUrl), 'class' => 'span-2', 'hint' => 'Provided by Web Solute, e.g. https://…', 'attrs' => 'spellcheck="false"']); ?>
        <?php View::partial('field', ['name' => 'licence_key', 'label' => 'Licence key', 'value' => old('licence_key', $licenceKey), 'class' => 'span-2', 'hint' => 'MFL-XXXX-XXXX-XXXX-XXXX', 'attrs' => 'spellcheck="false" autocomplete="off"']); ?>
      </div>
      <div class="form-actions"><button class="btn btn-ghost" type="submit">Save</button></div>
    </form>
    <?php if ($serverUrl && $licenceKey): ?>
      <form method="post" action="<?= e(url('/system/licence/check')) ?>"><?= csrf_field() ?><button class="btn btn-primary" type="submit"><?= icon('refresh') ?> Check licence now</button></form>
    <?php endif; ?>
    <details style="margin-top:1rem"><summary>Exactly what is sent to Web Solute</summary>
      <pre class="mono small" style="white-space:pre-wrap;overflow-wrap:anywhere"><?= e(json_encode(array_merge($metadata, ['licence_key' => $metadata['licence_key'] ? substr($metadata['licence_key'], 0, 8) . '…' : '']), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) ?></pre>
      <p class="small muted">No patient, clinical, billing or staff information is ever sent.</p>
    </details>
    <p class="small muted">Last successful online check: <?= e(fmt_datetime($lastCheck)) ?></p>
  </section>
  <section class="card">
    <h2>Install a licence manually</h2>
    <p class="small muted">Paste the licence text Web Solute sent you (useful when this server has no internet access).</p>
    <form method="post" action="<?= e(url('/system/licence/install')) ?>" novalidate>
      <?= csrf_field() ?>
      <div class="field"><label for="f-token">Licence</label><textarea class="input mono" id="f-token" name="token" rows="5" spellcheck="false" required<?= aria_err('token') ?>></textarea><?= field_error('token') ?></div>
      <div class="form-actions"><button class="btn btn-primary" type="submit">Verify &amp; install</button></div>
    </form>
  </section>
</div>
<?php endif; ?>

<section class="card" style="margin-top:1rem">
  <h2>Online check history</h2>
  <?php if (!$checks): ?><p class="muted">No online checks yet.</p><?php else: ?>
    <ul class="list"><?php foreach ($checks as $c): ?>
      <li><span><span class="badge <?= in_array($c['outcome'], ['ok', 'up_to_date', 'available'], true) ? 'badge-ok' : 'badge-warn' ?>"><?= e($c['kind'] . ': ' . $c['outcome']) ?></span> <span class="small"><?= e($c['detail'] ?? '') ?></span></span><span class="small muted"><?= e(fmt_datetime($c['created_at'])) ?></span></li>
    <?php endforeach; ?></ul>
  <?php endif; ?>
</section>
