<?php /** $b */
$hours = max(1, (int) setting('privacy.breach_notify_hours', '72'));
$deadline = strtotime($b['discovered_at'] . ' UTC') + $hours * 3600;
$localDate = static fn (?string $utc) => $utc ? utc_to_local($utc)->format('Y-m-d') : '';
$sel = static fn (string $field, string $v) => old($field, (string) $b[$field]) === $v ? 'selected' : '';
?>
<div class="page-head">
  <div><h1>Incident <span class="mono"><?= e($b['ref']) ?></span></h1>
    <p>Discovered <?= e(fmt_datetime($b['discovered_at'])) ?> · reported by <?= e($b['reporter'] ?? 'unknown') ?> · <strong><?= e(ucfirst($b['status'])) ?></strong></p></div>
  <a class="btn btn-ghost" href="<?= e(url('/privacy/breaches')) ?>">Breach register</a>
</div>
<?php if (!$b['authority_notified_at'] && $b['status'] !== 'closed'): ?>
  <div class="alert <?= $deadline < time() ? 'alert-error' : 'alert-warning' ?>" role="status"><?= icon('clock') ?><div>
    Regulator notification deadline (<?= $hours ?>h from discovery — confirm with your DPO): <strong><?= e(fmt_datetime(gmdate('Y-m-d H:i:s', $deadline))) ?></strong><?= $deadline < time() ? ' — passed.' : '.' ?>
    If the incident is unlikely to put people at risk, record that assessment and the reason in the actions log.</div></div>
<?php endif; ?>
<section class="card">
  <form method="post" action="<?= e(url('/privacy/breaches/' . (int) $b['id'])) ?>">
    <?= csrf_field() ?>
    <?php MediFlow\Core\View::partial('field', ['name' => 'title', 'label' => 'Summary', 'value' => old('title', $b['title']), 'required' => true, 'attrs' => 'maxlength="190"']); ?>
    <div class="field"><label for="f-description">Description <span class="req" aria-hidden="true">*</span></label>
      <textarea class="input" id="f-description" name="description" rows="4" maxlength="5000" required<?= aria_err('description') ?>><?= e(old('description', $b['description'])) ?></textarea><?= field_error('description') ?></div>
    <div class="grid grid-2">
      <?php MediFlow\Core\View::partial('field', ['name' => 'data_categories', 'label' => 'Data affected', 'value' => old('data_categories', (string) $b['data_categories']), 'attrs' => 'maxlength="255"', 'hint' => 'e.g. names, phone numbers, lab results']); ?>
      <?php MediFlow\Core\View::partial('field', ['name' => 'subjects_affected', 'label' => 'Approx. people affected', 'type' => 'number', 'value' => old('subjects_affected', (string) $b['subjects_affected']), 'attrs' => 'min="0"']); ?>
      <div class="field"><label for="f-risk">Risk to people</label>
        <select class="input" id="f-risk" name="risk"><?php foreach (['unknown' => 'Not yet assessed', 'low' => 'Low', 'medium' => 'Medium', 'high' => 'High'] as $v => $l): ?><option value="<?= $v ?>" <?= $sel('risk', $v) ?>><?= $l ?></option><?php endforeach; ?></select></div>
      <div class="field"><label for="f-status">Status</label>
        <select class="input" id="f-status" name="status"><?php foreach (['open' => 'Open', 'contained' => 'Contained', 'closed' => 'Closed'] as $v => $l): ?><option value="<?= $v ?>" <?= $sel('status', $v) ?>><?= $l ?></option><?php endforeach; ?></select></div>
      <?php MediFlow\Core\View::partial('field', ['name' => 'occurred_date', 'label' => 'Date it occurred (if known)', 'type' => 'date', 'value' => old('occurred_date', $localDate($b['occurred_at']))]); ?>
      <?php MediFlow\Core\View::partial('field', ['name' => 'authority_date', 'label' => 'Date regulator notified', 'type' => 'date', 'value' => old('authority_date', $localDate($b['authority_notified_at']))]); ?>
      <?php MediFlow\Core\View::partial('field', ['name' => 'subjects_date', 'label' => 'Date affected people told', 'type' => 'date', 'value' => old('subjects_date', $localDate($b['subjects_notified_at']))]); ?>
    </div>
    <div class="field"><label for="f-actions">Assessment and actions taken</label>
      <textarea class="input" id="f-actions" name="actions" rows="6" maxlength="10000" aria-describedby="f-actions-hint"<?= aria_err('actions') ?>><?= e(old('actions', (string) $b['actions'])) ?></textarea>
      <p class="hint" id="f-actions-hint">Containment, investigation, risk assessment, who decided on notification and why, lessons learned. Required before closing.</p><?= field_error('actions') ?></div>
    <div class="form-actions" style="justify-content:flex-start"><button class="btn btn-primary" type="submit">Save incident</button></div>
  </form>
</section>
