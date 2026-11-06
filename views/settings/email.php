<?php use MediFlow\Core\View; use MediFlow\Services\Mailer; /** $hasPassword, $log */
$t = (string) setting('mail.transport', 'off'); ?>
<div class="page-head">
  <div><h1>Email</h1><p>Used for patient account confirmation, password resets and appointment messages. Emails never contain clinical details.</p></div>
</div>
<?php if (!Mailer::enabled()): ?>
  <div class="alert alert-warning" role="status"><?= icon('alert') ?><div><strong>Email is off.</strong> MediFlow works without it, but patients and staff can't reset forgotten passwords themselves, and online sign-ups are not email-confirmed.</div></div>
<?php endif; ?>
<div class="grid grid-2">
  <section class="card">
    <h2>Sending</h2>
    <form method="post" action="<?= e(url('/settings/email')) ?>" novalidate>
      <?= csrf_field() ?>
      <?php View::partial('select', ['name' => 'transport', 'label' => 'How to send', 'value' => old('transport', $t), 'options' => Mailer::TRANSPORTS,
          'hint' => 'On cPanel, "Server mail" usually works without set-up. SMTP is more reliable: use a mailbox you created in cPanel → Email Accounts, or your email provider\'s SMTP details.']); ?>
      <div class="form-grid">
        <?php View::partial('field', ['name' => 'from_address', 'label' => 'Sender address', 'type' => 'email', 'value' => old('from_address', (string) setting('mail.from_address', '')), 'hint' => 'e.g. no-reply@yourhospital.com — leave empty to use the hospital email']); ?>
        <?php View::partial('field', ['name' => 'from_name', 'label' => 'Sender name', 'value' => old('from_name', (string) setting('mail.from_name', '')), 'hint' => 'Defaults to the hospital name']); ?>
        <?php View::partial('field', ['name' => 'smtp_host', 'label' => 'SMTP host', 'value' => old('smtp_host', (string) setting('mail.smtp_host', '')), 'hint' => 'e.g. mail.yourhospital.com']); ?>
        <?php View::partial('field', ['name' => 'smtp_port', 'label' => 'SMTP port', 'type' => 'number', 'value' => old('smtp_port', (string) setting('mail.smtp_port', '587')), 'hint' => '587 with TLS, 465 with SSL']); ?>
        <?php View::partial('select', ['name' => 'smtp_encryption', 'label' => 'Encryption', 'value' => old('smtp_encryption', (string) setting('mail.smtp_encryption', 'tls')), 'options' => ['tls' => 'STARTTLS (port 587)', 'ssl' => 'SSL/TLS (port 465)', 'none' => 'None (not recommended)']]); ?>
        <?php View::partial('field', ['name' => 'smtp_username', 'label' => 'SMTP username', 'value' => old('smtp_username', (string) setting('mail.smtp_username', '')), 'autocomplete' => 'off']); ?>
        <?php View::partial('password', ['name' => 'smtp_password', 'label' => 'SMTP password' . ($hasPassword ? ' (saved — leave empty to keep)' : ''), 'autocomplete' => 'new-password']); ?>
      </div>
      <?php if ($hasPassword): ?><div class="check"><input type="checkbox" id="f-clearpw" name="clear_password" value="1"><label for="f-clearpw">Remove the saved SMTP password</label></div><?php endif; ?>
      <div class="check" style="margin-top:.6rem"><input type="checkbox" id="f-appt-mail" name="appointment_emails" value="1" <?= setting('mail.appointment_emails', '1') === '1' ? 'checked' : '' ?>>
        <label for="f-appt-mail">Email patients when an appointment is booked, rescheduled or cancelled (only patients who agreed to reminders)</label></div>
      <div class="form-actions" style="justify-content:flex-start"><button class="btn btn-primary" type="submit">Save email settings</button></div>
    </form>
  </section>
  <section class="card">
    <h2>Send a test</h2>
    <form method="post" action="<?= e(url('/settings/email/test')) ?>">
      <?= csrf_field() ?>
      <?php View::partial('field', ['name' => 'to', 'label' => 'Send to', 'type' => 'email', 'value' => (string) \MediFlow\Auth\Auth::user()['email']]); ?>
      <div class="form-actions" style="justify-content:flex-start"><button class="btn btn-ghost" type="submit"><?= icon('mail') ?> Send test email</button></div>
    </form>
    <h2 style="margin-top:1.25rem">Recent messages</h2>
    <?php if (!$log): ?><p class="muted">None yet.</p><?php else: ?>
      <div class="table-wrap"><table class="table"><caption class="sr-only">Recent emails</caption>
        <thead><tr><th scope="col">When</th><th scope="col">To</th><th scope="col">Type</th><th scope="col">Result</th></tr></thead><tbody>
        <?php foreach ($log as $m): ?><tr><td class="small"><?= e(fmt_datetime($m['created_at'])) ?></td><td class="small"><?= e($m['recipient']) ?></td><td class="small"><?= e(str_replace('_', ' ', $m['template'])) ?></td>
          <td><?= match ($m['status']) { 'sent' => '<span class="badge badge-ok">Sent</span>', 'failed' => '<span class="badge badge-err">Failed</span>', default => '<span class="badge badge-muted">Not sent</span>' } ?><?= $m['error'] ? '<br><span class="small muted">' . e($m['error']) . '</span>' : '' ?></td></tr><?php endforeach; ?>
      </tbody></table></div>
    <?php endif; ?>
  </section>
</div>
