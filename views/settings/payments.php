<?php use MediFlow\Core\View; ?>
<div class="page-head">
  <div><h1>Payment settings</h1><p>Online card, bank and USSD payments through Paystack. Cash, POS and transfer payments work without this.</p></div>
</div>
<?php if (!$currencyOk): ?>
  <div class="alert alert-warning"><?= icon('alert') ?><div>Your hospital currency (<?= e(currency_code()) ?>) is not supported by Paystack. Online payments stay disabled.</div></div>
<?php endif; ?>
<div class="grid grid-2">
  <section class="card" aria-labelledby="h-keys">
    <div class="card-head"><h2 id="h-keys">Paystack keys</h2>
      <?php if ($mode): ?><span class="badge <?= $mode === 'live' ? 'badge-err' : 'badge-info' ?>"><?= $mode === 'live' ? 'LIVE — real money' : 'Test mode' ?></span><?php endif; ?></div>
    <form method="post" action="<?= e(url('/settings/payments')) ?>" novalidate>
      <?= csrf_field() ?>
      <div class="form-grid">
        <?php View::partial('field', ['name' => 'public_key', 'label' => 'Public key', 'value' => old('public_key', $publicKey), 'class' => 'span-2', 'hint' => 'pk_test_… or pk_live_…', 'attrs' => 'autocomplete="off" spellcheck="false"']); ?>
        <div class="field span-2">
          <label for="f-secret_key">Secret key</label>
          <input class="input" type="password" id="f-secret_key" name="secret_key" autocomplete="new-password" spellcheck="false" aria-describedby="f-secret-hint"<?= aria_err('secret_key') ?>>
          <p class="hint" id="f-secret-hint"><?= $hasSecret ? 'A secret key is saved (' . e($secretHint) . '). Leave blank to keep it.' : 'sk_test_… or sk_live_…' ?> It is encrypted with this installation's key and never shown again.</p>
          <?= field_error('secret_key') ?>
        </div>
        <div class="check span-2"><input type="checkbox" id="f-enabled" name="enabled" value="1" <?= $enabled ? 'checked' : '' ?>><label for="f-enabled">Enable online payments</label></div>
        <?php if ($hasSecret): ?><div class="check span-2"><input type="checkbox" id="f-clear" name="clear_secret" value="1"><label for="f-clear">Remove the saved secret key (disables online payments)</label></div><?php endif; ?>
      </div>
      <div class="form-actions"><button class="btn btn-primary" type="submit">Save</button></div>
    </form>
  </section>
  <section class="card" aria-labelledby="h-setup">
    <h2 id="h-setup">Set up in your Paystack dashboard</h2>
    <ol class="small">
      <li>Settings → API Keys &amp; Webhooks → set the <strong>Webhook URL</strong> to:<br><code><?= e($webhookUrl) ?></code></li>
      <li>Set the <strong>Callback URL</strong> to:<br><code><?= e($callbackUrl) ?></code></li>
      <li>Copy the public and secret keys for the same mode (test or live) into this page.</li>
    </ol>
    <p class="small muted">Payments are recorded only after MediFlow verifies them directly with Paystack, and webhooks are accepted only with a valid signature. Card details never reach this server.</p>
    <p class="small muted">The webhook URL must be reachable from the internet over HTTPS. A local test machine cannot receive webhooks; use “Check status” on the invoice instead.</p>
  </section>
</div>
