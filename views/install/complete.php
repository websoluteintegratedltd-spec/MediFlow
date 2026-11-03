<div class="card">
  <div class="alert alert-success" role="status"><?= icon('check') ?><div><strong>MediFlow is installed for <?= e($hospital) ?>.</strong> The installer has been locked and can no longer be used.</div></div>
  <h2>Before going live</h2>
  <ol class="small">
    <li>Sign in as <strong><?= e($email) ?></strong> and review Hospital settings.</li>
    <li>Install an SSL certificate (cPanel → SSL/TLS Status → AutoSSL) so all traffic uses HTTPS.</li>
    <li>Back up the private file <code>config/env.php</code> somewhere safe — it holds your database credentials and application key.</li>
    <li>Confirm your hosting provider's backups, and plan MediFlow's own encrypted backups (available in a later release).</li>
  </ol>
  <div class="form-actions">
    <a class="btn btn-primary" href="<?= e(url('/login')) ?>">Go to sign in</a>
  </div>
</div>
