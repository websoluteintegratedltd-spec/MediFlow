<?php
$badge = ['pass' => ['badge-ok', 'Pass'], 'warn' => ['badge-warn', 'Warning'], 'fail' => ['badge-err', 'Fail']];
$counts = array_count_values(array_column($checks, 1));
?>
<div class="card">
  <div class="card-head">
    <div>
      <h1 style="font-size:1.3rem">Hosting compatibility check</h1>
      <p class="muted" style="margin:0">MediFlow checks that this server can run it safely before anything is installed.</p>
    </div>
    <span class="badge <?= $passes ? 'badge-ok' : 'badge-err' ?>"><?= $passes ? 'Ready to install' : 'Action required' ?></span>
  </div>
  <p class="small muted"><?= (int) ($counts['pass'] ?? 0) ?> passed · <?= (int) ($counts['warn'] ?? 0) ?> warnings · <?= (int) ($counts['fail'] ?? 0) ?> failed</p>
  <div role="list">
    <?php foreach ($checks as [$label, $status, $detail]): ?>
      <div class="check-row" role="listitem">
        <div><strong><?= e($label) ?></strong><div class="detail"><?= e($detail) ?></div></div>
        <span class="badge <?= $badge[$status][0] ?>"><?= icon($status === 'pass' ? 'check' : ($status === 'fail' ? 'x' : 'alert'), 'icon') ?><?= $badge[$status][1] ?></span>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<div class="card" style="margin-top:1rem">
  <?php if ($keyError): ?>
    <div class="alert alert-error" role="alert"><?= icon('alert') ?><div><?= e($keyError) ?></div></div>
  <?php elseif (!$passes): ?>
    <div class="alert alert-error" role="alert"><?= icon('alert') ?><div>Fix the failed checks above (your hosting provider can help), then reload this page.</div></div>
    <a class="btn btn-ghost" href="<?= e(url('/install')) ?>">Re-run checks</a>
  <?php else: ?>
    <h2><?= icon('key') ?> Installer key</h2>
    <p>To prove you control this hosting account, open <code>storage/install-key.php</code> in cPanel File Manager (or your FTP client) and copy the key shown on the <code>KEY:</code> line.</p>
    <form method="post" action="<?= e(url('/install/unlock')) ?>">
      <?= csrf_field() ?>
      <div class="form-grid">
        <?php MediFlow\Core\View::partial('field', ['name' => 'installer_key', 'label' => 'Installer key', 'required' => true, 'hint' => 'Format: XXXX-XXXX-XXXX-XXXX-XXXX-XXXX', 'attrs' => 'autocomplete="off" spellcheck="false" maxlength="40"']); ?>
      </div>
      <div class="form-actions">
        <button type="submit" class="btn btn-primary">Continue</button>
      </div>
    </form>
  <?php endif; ?>
</div>
