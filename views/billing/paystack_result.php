<?php
$ok = in_array($r['outcome'], ['recorded', 'already_recorded'], true);
?>
<div class="card" style="text-align:center">
  <div class="auth-brand" style="justify-content:center">
    <?php if (setting('hospital.logo')): ?><img src="<?= e(url('/branding/logo')) ?>" alt="" style="max-height:56px"><?php endif; ?>
    <strong><?= e(hospital_name()) ?></strong>
  </div>
  <h1 style="font-size:1.4rem"><?= $ok ? 'Payment received — thank you' : 'Payment not confirmed' ?></h1>
  <p class="<?= $ok ? '' : 'muted' ?>"><?= e($r['message']) ?></p>
  <p class="small muted">Reference: <span class="mono"><?= e($reference) ?></span></p>
  <p class="small muted">You can close this page. Please keep the receipt Paystack emailed to you.</p>
</div>
