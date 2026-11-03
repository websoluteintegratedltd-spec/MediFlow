<?php MediFlow\Core\View::partial('print_header', ['title' => 'Patient portal activation', 'ref' => $p['patient_no'], 'date' => now_utc()]); ?>
<p>Dear <?= e($p['first_name'] . ' ' . $p['last_name']) ?>,</p>
<p>You can now see your appointments, released test results, medicines and bills online.</p>
<ol>
  <li>Go to <strong><?= e(MediFlow\Billing\PaystackService::absoluteUrl('/portal/activate')) ?></strong></li>
  <li>Enter your patient number: <strong class="mono" style="font-size:1.2rem"><?= e($p['patient_no']) ?></strong></li>
  <li>Enter this activation code: <strong class="mono" style="font-size:1.4rem;letter-spacing:.08em"><?= e($code) ?></strong></li>
  <li><?= $p['date_of_birth'] ? 'Enter your date of birth as recorded by the hospital.' : 'Leave the date of birth blank.' ?></li>
  <li>Choose your own password.</li>
</ol>
<p><strong>The code works once and expires in <?= (int) MediFlow\Portal\PortalService::ACTIVATION_HOURS ?> hours.</strong> Keep this slip private — anyone with it could open your account. If you lose it, ask the front desk for a new code.</p>
<p class="small">Issued by <?= e(MediFlow\Auth\Auth::user()['first_name'] . ' ' . MediFlow\Auth\Auth::user()['last_name']) ?>. The hospital will never ask for your password.</p>
