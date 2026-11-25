<?php use MediFlow\Core\View; use MediFlow\Records\RecordService;
/** $r (null = new), $prefill, $types, $files */
$v = static fn (string $k) => old($k, (string) ($r[$k] ?? ($k === 'patient_no' ? ($r['patient_no'] ?? $prefill['patient_no'] ?? '') : ($prefill[$k] ?? ''))));
$isDraft = $r === null || $r['status'] === 'draft';
$action = $r ? '/records/' . (int) $r['id'] : '/records'; ?>
<div class="page-head">
  <div><h1><?= $r ? 'Edit record <span class="mono">' . e($r['ref']) . '</span>' : 'New record' ?></h1>
    <p><?= $r ? e($r['type_name']) . ' · version ' . (int) $r['version'] . ($r['status'] === 'draft' ? ' · <span class="badge badge-warn">Draft</span>' : '') : 'Works offline: if the connection drops, your record is kept on this device and uploads when you are back online.' ?></p></div>
  <a class="btn btn-ghost" href="<?= e(url($r ? '/records/' . (int) $r['id'] : '/records')) ?>">Cancel</a>
</div>

<div class="alert alert-warning offline-banner" data-offline-banner hidden role="status"><?= icon('alert') ?><div><strong>You are offline.</strong> Keep working — <em>Save draft</em> and <em>Save</em> keep the record on this device, and it uploads automatically when the connection returns.</div></div>

<section class="card">
  <form method="post" action="<?= e(url($action)) ?>" enctype="multipart/form-data" novalidate data-offline-form
        data-record-id="<?= $r ? (int) $r['id'] : '' ?>" data-base-version="<?= $r ? (int) $r['version'] : '' ?>" data-ref="<?= e($r['ref'] ?? '') ?>">
    <?= csrf_field() ?>
    <?php if ($r): ?><input type="hidden" name="base_version" value="<?= (int) $r['version'] ?>"><?php endif; ?>
    <div class="form-grid">
      <div class="field"><label for="f-record_type_id">Type of record <span class="req" aria-hidden="true">*</span></label>
        <select class="input" id="f-record_type_id" name="record_type_id" required<?= aria_err('record_type_id') ?>><option value="">Choose…</option>
          <?php foreach ($types as $t): ?><option value="<?= (int) $t['id'] ?>" data-requires-patient="<?= (int) $t['requires_patient'] ?>" <?= $v('record_type_id') === (string) $t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option><?php endforeach; ?>
        </select><?= field_error('record_type_id') ?></div>
      <?php View::partial('field', ['name' => 'patient_no', 'label' => 'Patient number', 'value' => $v('patient_no'), 'hint' => 'Required for patient records, e.g. MF-000123. Checked when the record is saved online.', 'attrs' => 'maxlength="30" autocapitalize="characters" spellcheck="false"']); ?>
      <?php View::partial('field', ['name' => 'title', 'label' => 'Title', 'value' => $v('title'), 'required' => true, 'class' => 'span-2', 'attrs' => 'maxlength="190"']); ?>
      <?php View::partial('field', ['name' => 'record_date', 'label' => 'Date of the record', 'type' => 'date', 'value' => $v('record_date'), 'attrs' => 'max="' . e(local_now()->format('Y-m-d')) . '"']); ?>
      <?php View::partial('field', ['name' => 'reference_no', 'label' => 'External reference', 'value' => $v('reference_no'), 'hint' => 'e.g. registration, police or court number', 'attrs' => 'maxlength="60"']); ?>
      <div class="field span-2"><label for="f-details">Details</label>
        <textarea class="input" id="f-details" name="details" rows="8" maxlength="60000"<?= aria_err('details') ?>><?= e($v('details')) ?></textarea><?= field_error('details') ?></div>
      <div class="field"><label for="f-confidentiality">Access</label>
        <select class="input" id="f-confidentiality" name="confidentiality">
          <option value="normal" <?= $v('confidentiality') !== 'restricted' ? 'selected' : '' ?>>Normal — staff with records access</option>
          <option value="restricted" <?= $v('confidentiality') === 'restricted' ? 'selected' : '' ?>>Restricted — records department only</option>
        </select></div>
      <div class="field"><label for="f-files">Attach files</label>
        <input class="input" id="f-files" name="files[]" type="file" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,.docx,.xlsx,.txt,.csv" aria-describedby="f-files-hint"<?= aria_err('files') ?>>
        <p class="hint" id="f-files-hint">PDF, images, Word (.docx), Excel (.xlsx), text or CSV · up to <?= (int) round(RecordService::maxBytes() / 1048576) ?> MB each · <?= RecordService::MAX_FILES ?> files per record. Scans from a phone camera work.</p>
        <p class="small" data-offline-files hidden></p><?= field_error('files') ?></div>
    </div>
    <?php if ($files): ?>
      <p class="small muted">Already attached: <?= e(implode(', ', array_column($files, 'original_name'))) ?></p>
    <?php endif; ?>
    <p class="small muted" data-autosave-status aria-live="polite"></p>
    <div class="form-actions" style="justify-content:flex-start">
      <?php if ($isDraft): ?>
        <button class="btn btn-ghost" type="submit" name="intent" value="draft"><?= icon('file') ?> Save draft</button>
        <button class="btn btn-primary" type="submit" name="intent" value="final"><?= icon('check') ?> Save and file record</button>
      <?php else: ?>
        <button class="btn btn-primary" type="submit" name="intent" value="final"><?= icon('check') ?> Save changes</button>
      <?php endif; ?>
    </div>
  </form>
</section>

<section class="card offline-drafts" data-offline-drafts hidden aria-labelledby="h-local" style="margin-top:1rem">
  <div class="card-head"><h2 id="h-local"><?= icon('file') ?> Saved on this device</h2><span class="net-status" data-net-status></span></div>
  <ul class="list" data-offline-list></ul>
  <div class="form-actions" style="justify-content:flex-start"><button class="btn btn-ghost btn-sm" type="button" data-offline-sync><?= icon('refresh') ?> Upload now</button></div>
</section>
