<?php
use MediFlow\Services\SettingsService;
$h = $s['hospital'];
$a = $s['admin'];
?>
<div class="grid grid-2">
  <section class="card" aria-labelledby="rv-h">
    <div class="card-head"><h2 id="rv-h"><?= icon('building') ?> Hospital</h2><a class="btn btn-ghost btn-sm" href="<?= e(url('/install/hospital')) ?>">Edit</a></div>
    <dl class="kv">
      <dt>Name</dt><dd><?= e($h['hospital_name']) ?></dd>
      <dt>Address</dt><dd><?= e($h['hospital_address']) ?></dd>
      <dt>Telephone</dt><dd><?= e($h['hospital_phone']) ?></dd>
      <dt>Email</dt><dd><?= e($h['hospital_email']) ?></dd>
      <dt>Website</dt><dd><?= e($h['hospital_website'] ?: '—') ?></dd>
      <dt>Registration</dt><dd><?= e($h['hospital_reg_no'] ?: '—') ?></dd>
      <dt>Currency</dt><dd><?= e(SettingsService::CURRENCIES[$h['currency']] ?? $h['currency']) ?></dd>
      <dt>Time zone</dt><dd><?= e($h['timezone']) ?></dd>
      <dt>Logo</dt><dd><?= !empty($s['logo']) ? 'Uploaded' : 'None' ?></dd>
    </dl>
  </section>
  <div class="grid">
    <section class="card" aria-labelledby="rv-d">
      <div class="card-head"><h2 id="rv-d"><?= icon('database') ?> Database</h2><a class="btn btn-ghost btn-sm" href="<?= e(url('/install/database')) ?>">Edit</a></div>
      <dl class="kv">
        <dt>Server</dt><dd><?= e($s['db_label'] ?? '') ?></dd>
        <dt>Host</dt><dd><?= e($s['db']['host'] . ':' . $s['db']['port']) ?></dd>
        <dt>Database</dt><dd><?= e($s['db']['name']) ?></dd>
        <dt>User</dt><dd><?= e($s['db']['user']) ?></dd>
      </dl>
    </section>
    <section class="card" aria-labelledby="rv-a">
      <div class="card-head"><h2 id="rv-a"><?= icon('user') ?> Super Administrator</h2><a class="btn btn-ghost btn-sm" href="<?= e(url('/install/admin')) ?>">Edit</a></div>
      <dl class="kv">
        <dt>Name</dt><dd><?= e($a['first_name'] . ' ' . $a['last_name']) ?></dd>
        <dt>Email</dt><dd><?= e($a['email']) ?></dd>
      </dl>
    </section>
  </div>
</div>

<div class="card" style="margin-top:1rem">
  <h2>What happens next</h2>
  <ul class="small">
    <li>Database tables are created and default roles and permissions are seeded.</li>
    <li>A unique installation ID and application key are generated and saved in the private <code>config/env.php</code>.</li>
    <li>The Super Administrator account is created and the installer is permanently locked.</li>
  </ul>
  <form method="post" action="<?= e(url('/install/run')) ?>">
    <?= csrf_field() ?>
    <div class="check">
      <input type="checkbox" id="confirm" name="confirm" value="1" required<?= aria_err('confirm') ?>>
      <label for="confirm">I am authorised by this facility to install and configure MediFlow, and I understand the facility is responsible for how patient information is processed in this installation.</label>
    </div>
    <?= field_error('confirm') ?>
    <div class="form-actions">
      <button type="submit" class="btn btn-primary" data-loading="Installing… please wait"><span class="spinner" aria-hidden="true"></span><span data-label>Install MediFlow</span></button>
    </div>
  </form>
</div>
