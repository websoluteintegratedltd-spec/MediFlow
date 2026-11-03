<?php /** $user, $enabled, $required, $secret, $uri, $remaining, $codes */ ?>
<div class="page-head">
  <div><h1>Two-factor sign-in</h1><p>A second check at sign-in using a code from an authenticator app on your phone, so a stolen password alone cannot open your account.</p></div>
  <a class="btn btn-ghost" href="<?= e(url('/account')) ?>">My account</a>
</div>

<?php if ($codes): ?>
  <section class="card" style="margin-bottom:1rem" aria-labelledby="h-codes">
    <h2 id="h-codes"><?= icon('key') ?> Your recovery codes</h2>
    <p>Each code works <strong>once</strong> if you lose your phone. Print them or write them down and keep them somewhere safe — they will not be shown again.</p>
    <ul class="mono" style="columns:2;max-width:26rem;font-size:1.05rem;line-height:1.9;list-style:none;padding:0">
      <?php foreach ($codes as $c): ?><li><?= e($c) ?></li><?php endforeach; ?>
    </ul>
    <button type="button" class="btn btn-ghost no-print" data-print><?= icon('download') ?> Print</button>
  </section>
<?php endif; ?>

<?php if ($enabled): ?>
  <div class="grid grid-2">
    <section class="card">
      <h2>Status</h2>
      <p><span class="badge badge-ok">On</span> since <?= e(fmt_datetime($user['mfa_enabled_at'])) ?><?= $required ? ' · required for your role' : '' ?></p>
      <p><?= (int) $remaining ?> unused recovery code<?= $remaining === 1 ? '' : 's' ?>.</p>
      <form method="post" action="<?= e(url('/account/mfa/recovery')) ?>">
        <?= csrf_field() ?>
        <?php MediFlow\Core\View::partial('field', ['name' => 'code', 'label' => 'Current authenticator code', 'attrs' => 'inputmode="numeric" autocomplete="one-time-code" maxlength="6"', 'required' => true]); ?>
        <div class="form-actions" style="justify-content:flex-start"><button class="btn btn-ghost" type="submit">Create new recovery codes</button></div>
      </form>
    </section>
    <?php if (!$required): ?>
      <section class="card">
        <h2>Turn off</h2>
        <form method="post" action="<?= e(url('/account/mfa/disable')) ?>" data-confirm="Turn off two-factor sign-in? Your account will be protected by your password only.">
          <?= csrf_field() ?>
          <?php MediFlow\Core\View::partial('password', ['name' => 'password', 'label' => 'Your password', 'autocomplete' => 'current-password']); ?>
          <?php MediFlow\Core\View::partial('field', ['name' => 'off_code', 'label' => 'Authenticator or recovery code', 'attrs' => 'autocomplete="one-time-code" maxlength="20"', 'required' => true]); ?>
          <div class="form-actions" style="justify-content:flex-start"><button class="btn btn-ghost" type="submit">Turn off two-factor sign-in</button></div>
        </form>
      </section>
    <?php endif; ?>
  </div>
<?php elseif ($secret): ?>
  <section class="card" id="setup" aria-labelledby="h-setup">
    <h2 id="h-setup">Set up your authenticator app</h2>
    <ol style="line-height:1.8">
      <li>Install an authenticator app on your phone (for example Google Authenticator, Microsoft Authenticator or Authy).</li>
      <li>In the app choose <strong>Add account → Enter a setup key</strong> (type: time-based) and enter:
        <div class="mono" style="font-size:1.15rem;letter-spacing:.08em;margin:.5rem 0;overflow-wrap:anywhere;user-select:all"><?= e(trim(chunk_split($secret, 4, ' '))) ?></div>
        Account name: <span class="mono"><?= e($user['email']) ?></span>. On a phone, you can instead <a href="<?= e($uri) ?>">open this link in your authenticator app</a>.</li>
      <li>Enter the 6-digit code the app shows.</li>
    </ol>
    <p class="small muted">Keep this key private. It is stored encrypted and is never shown again after setup.</p>
    <form method="post" action="<?= e(url('/account/mfa/confirm')) ?>">
      <?= csrf_field() ?>
      <?php MediFlow\Core\View::partial('field', ['name' => 'code', 'label' => '6-digit code', 'attrs' => 'inputmode="numeric" autocomplete="one-time-code" maxlength="6" autofocus', 'required' => true]); ?>
      <div class="form-actions" style="justify-content:flex-start"><button class="btn btn-primary" type="submit">Turn on</button></div>
    </form>
  </section>
<?php else: ?>
  <section class="card">
    <h2>Status</h2>
    <p><span class="badge badge-muted">Off</span><?= $required ? ' — <strong>your hospital requires it for your role.</strong>' : '' ?></p>
    <form method="post" action="<?= e(url('/account/mfa/start')) ?>"><?= csrf_field() ?><button class="btn btn-primary" type="submit"><?= icon('shield') ?> Set up two-factor sign-in</button></form>
  </section>
<?php endif; ?>
