<?php /** $legal, $openRequests, $overdueRequests, $openBreaches, $draftActivities */
$published = count(array_filter($legal, static fn ($p) => $p['is_published'])); ?>
<div class="page-head">
  <div><h1>Data protection</h1><p>Tools to help <?= e(hospital_name()) ?> meet its data-protection duties. The hospital remains responsible for its policies and decisions.</p></div>
</div>
<div class="grid grid-2">
  <a class="card" href="<?= e(url('/privacy/requests')) ?>" style="text-decoration:none;color:inherit">
    <h2>Information requests</h2>
    <p><strong><?= (int) $openRequests ?></strong> open<?php if ($overdueRequests): ?> · <span class="deadline-over"><?= (int) $overdueRequests ?> overdue</span><?php endif; ?></p>
    <p class="small muted">Access, correction, deletion, portability and objection requests from patients.</p>
  </a>
  <a class="card" href="<?= e(url('/privacy/breaches')) ?>" style="text-decoration:none;color:inherit">
    <h2>Breach register</h2>
    <p><strong><?= (int) $openBreaches ?></strong> incident<?= $openBreaches === 1 ? '' : 's' ?> not closed</p>
    <p class="small muted">Record, assess and track notification of personal-data incidents.</p>
  </a>
  <a class="card" href="<?= e(url('/privacy/processing')) ?>" style="text-decoration:none;color:inherit">
    <h2>Record of processing</h2>
    <p><?= $draftActivities ? '<strong>' . (int) $draftActivities . '</strong> draft entr' . ($draftActivities === 1 ? 'y needs' : 'ies need') . ' review' : 'All entries reviewed' ?></p>
    <p class="small muted">What personal data is processed, why, on what lawful basis, and for how long.</p>
  </a>
  <a class="card" href="<?= e(url('/privacy/legal')) ?>" style="text-decoration:none;color:inherit">
    <h2>Legal pages</h2>
    <p><strong><?= $published ?></strong> of <?= count($legal) ?> published</p>
    <p class="small muted">Privacy, terms, refunds, cookies, acceptable use, DPA and security statement.</p>
  </a>
  <a class="card" href="<?= e(url('/privacy/retention')) ?>" style="text-decoration:none;color:inherit">
    <h2>Retention</h2>
    <p class="small muted">Housekeeping of short-lived operational data and a review list of long-inactive records. Clinical records are never deleted automatically.</p>
  </a>
</div>

<section class="card" style="margin-top:1rem">
  <h2>Settings</h2>
  <form method="post" action="<?= e(url('/privacy/settings')) ?>">
    <?= csrf_field() ?>
    <div class="grid grid-2">
      <?php MediFlow\Core\View::partial('field', ['name' => 'dpo_name', 'label' => 'Data Protection Officer (name or role)', 'value' => old('dpo_name', (string) setting('privacy.dpo_name', '')), 'attrs' => 'maxlength="120"', 'hint' => 'Shown in legal pages via {{dpo_name}}.']); ?>
      <?php MediFlow\Core\View::partial('field', ['name' => 'dpo_email', 'label' => 'DPO contact email', 'type' => 'email', 'value' => old('dpo_email', (string) setting('privacy.dpo_email', '')), 'attrs' => 'maxlength="190"']); ?>
      <?php MediFlow\Core\View::partial('field', ['name' => 'request_days', 'label' => 'Days to answer an information request', 'type' => 'number', 'required' => true, 'value' => old('request_days', (string) setting('privacy.request_days', '30')), 'attrs' => 'min="1" max="90"', 'hint' => 'Sets the due date of new requests. Confirm the legal deadline with your DPO.']); ?>
      <?php MediFlow\Core\View::partial('field', ['name' => 'breach_hours', 'label' => 'Hours to notify the regulator of a breach', 'type' => 'number', 'required' => true, 'value' => old('breach_hours', (string) setting('privacy.breach_notify_hours', '72')), 'attrs' => 'min="1" max="720"', 'hint' => 'Used for the countdown in the breach register. Confirm with your DPO.']); ?>
      <?php MediFlow\Core\View::partial('field', ['name' => 'audit_years', 'label' => 'Audit log retention (years)', 'type' => 'number', 'required' => true, 'value' => old('audit_years', (string) setting('retention.audit_years', '7')), 'attrs' => 'min="1" max="50"', 'hint' => 'Documented policy. The audit log is never deleted automatically.']); ?>
      <?php MediFlow\Core\View::partial('field', ['name' => 'patient_review_years', 'label' => 'Review patient records inactive for (years)', 'type' => 'number', 'required' => true, 'value' => old('patient_review_years', (string) setting('retention.patient_review_years', '10')), 'attrs' => 'min="1" max="100"']); ?>
      <?php MediFlow\Core\View::partial('field', ['name' => 'notifications_days', 'label' => 'Delete read portal notifications after (days)', 'type' => 'number', 'required' => true, 'value' => old('notifications_days', (string) setting('retention.notifications_days', '180')), 'attrs' => 'min="30" max="3650"']); ?>
      <?php MediFlow\Core\View::partial('field', ['name' => 'operational_days', 'label' => 'Delete operational logs after (days)', 'type' => 'number', 'required' => true, 'value' => old('operational_days', (string) setting('retention.operational_days', '90')), 'attrs' => 'min="7" max="3650"', 'hint' => 'Payment webhook and licence-check logs, old update packages.']); ?>
    </div>
    <div class="form-actions" style="justify-content:flex-start"><button class="btn btn-primary" type="submit">Save settings</button></div>
  </form>
</section>
