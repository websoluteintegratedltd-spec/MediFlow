<?php /** $review, $result */
$labels = [
    'rate_limit_counters' => 'Expired sign-in rate-limit counters', 'read_portal_notifications' => 'Read portal notifications',
    'payment_webhook_log' => 'Payment webhook log entries', 'licence_check_log' => 'Licence check log entries',
    'expired_password_resets' => 'Expired password-reset tokens', 'expired_sessions' => 'Expired session files', 'old_update_packages' => 'Old update packages',
];
?>
<div class="page-head">
  <div><h1>Retention</h1><p>Automatic clean-up applies only to short-lived operational data.</p></div>
  <a class="btn btn-ghost" href="<?= e(url('/privacy')) ?>">Data protection</a>
</div>
<div class="grid grid-2">
  <section class="card">
    <h2>Housekeeping</h2>
    <p>Removes: <?= e(implode(', ', array_map('lcfirst', $labels))) ?>. Runs automatically with the scheduled task (<span class="mono">bin/cron.php</span>) and can be run here.</p>
    <p class="small muted">Patients, clinical records, bills, payments, documents and the audit log are <strong>never</strong> deleted automatically.</p>
    <?php if ($result): ?>
      <div class="table-wrap" style="margin-bottom:1rem"><table class="table"><caption>Last run results</caption><tbody>
        <?php foreach ($result as $k => $n): ?><tr><th scope="row"><?= e($labels[$k] ?? $k) ?></th><td class="num"><?= (int) $n ?></td></tr><?php endforeach; ?>
      </tbody></table></div>
    <?php endif; ?>
    <form method="post" action="<?= e(url('/privacy/retention/run')) ?>"><?= csrf_field() ?><button class="btn btn-primary" type="submit">Run housekeeping now</button></form>
  </section>
  <section class="card">
    <h2>Records due for review</h2>
    <p>Patients with no recorded activity for more than <?= (int) setting('retention.patient_review_years', '10') ?> years. Decide with your DPO and medical records policy whether to keep, archive or anonymise them; nothing here is deleted by MediFlow.</p>
    <?php if (!$review): ?>
      <p class="muted">No records are past the review period.</p>
    <?php else: ?>
      <div class="table-wrap"><table class="table"><caption class="sr-only">Records due for review</caption>
        <thead><tr><th scope="col">Patient</th><th scope="col">Status</th><th scope="col">Last activity</th></tr></thead><tbody>
        <?php foreach ($review as $p): ?><tr><td><a href="<?= e(url('/patients/' . (int) $p['id'])) ?>"><?= e($p['first_name'] . ' ' . $p['last_name']) ?></a> <span class="mono small muted"><?= e($p['patient_no']) ?></span></td><td><?= e($p['status']) ?></td><td><?= e(fmt_datetime($p['last_activity'], false)) ?></td></tr><?php endforeach; ?>
      </tbody></table></div>
      <?php if (count($review) >= 500): ?><p class="small muted">Showing the first 500.</p><?php endif; ?>
    <?php endif; ?>
  </section>
</div>
