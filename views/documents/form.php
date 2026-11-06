<?php use MediFlow\Clinical\DocumentService; use MediFlow\Core\View; /** $p, $type, $documents */
$templates = [
    'referral' => "Dear colleague,\n\nThank you for seeing this patient, who presented with …\n\nRelevant history:\nExamination findings:\nInvestigations:\nCurrent medication:\nAllergies:\n\nReason for referral:\n\nYours sincerely,",
    'medical_certificate' => "This is to certify that I examined the above-named patient on " . local_now()->format('j F Y') . " and found them medically fit for …",
    'sick_note' => "I examined the above-named patient on " . local_now()->format('j F Y') . ". In my opinion they are unfit for work/school for the period shown above because of a medical condition.",
    'medical_report' => "Purpose of report:\n\nHistory:\n\nFindings:\n\nDiagnosis:\n\nTreatment and prognosis:",
];
$current = old('type', $type); ?>
<div class="page-head"><div><h1>Letters and certificates</h1></div><a class="btn btn-ghost" href="<?= e(url('/patients/' . (int) $p['id'])) ?>">Back to patient</a></div>
<?php View::partial('patient_strip', ['p' => $p]); ?>
<div class="grid grid-2" style="margin-top:1rem">
  <section class="card">
    <h2>Issue a document</h2>
    <form class="filters" method="get" action="<?= e(url('/patients/' . (int) $p['id'] . '/letters/new')) ?>" style="margin-bottom:.75rem">
      <div class="field"><label for="f-pick">Type</label><select class="input" id="f-pick" name="type"><?php foreach (DocumentService::TYPES as $k => $l): if ($k === 'discharge_summary') { continue; } ?><option value="<?= $k ?>" <?= $current === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
      <div><button class="btn btn-ghost" type="submit">Use template</button></div>
    </form>
    <form method="post" action="<?= e(url('/patients/' . (int) $p['id'] . '/letters')) ?>" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="type" value="<?= e($current) ?>">
      <?php View::partial('field', ['name' => 'title', 'label' => 'Title', 'value' => old('title', DocumentService::TYPES[$current]), 'attrs' => 'maxlength="190"']); ?>
      <?php if ($current === 'referral'): ?>
        <div class="field"><label for="f-recipient">Addressed to <span class="req" aria-hidden="true">*</span></label><textarea class="input" id="f-recipient" name="recipient" rows="2" maxlength="255" placeholder="e.g. The Consultant Cardiologist, Lagos University Teaching Hospital"><?= e(old('recipient')) ?></textarea></div>
      <?php endif; ?>
      <?php if (in_array($current, ['sick_note', 'medical_certificate'], true)): ?>
        <div class="form-grid">
          <?php View::partial('field', ['name' => 'valid_from', 'label' => $current === 'sick_note' ? 'Unfit from' : 'Valid from', 'type' => 'date', 'value' => old('valid_from', local_now()->format('Y-m-d'))]); ?>
          <?php View::partial('field', ['name' => 'valid_to', 'label' => $current === 'sick_note' ? 'Unfit until (inclusive)' : 'Valid until', 'type' => 'date', 'value' => old('valid_to')]); ?>
        </div>
      <?php endif; ?>
      <div class="field"><label for="f-body">Content <span class="req" aria-hidden="true">*</span></label><textarea class="input" id="f-body" name="body" rows="12" maxlength="20000" required<?= aria_err('body') ?>><?= e(old('body', $templates[$current] ?? '')) ?></textarea><?= field_error('body') ?></div>
      <div class="check"><input type="checkbox" id="f-share" name="share" value="1" <?= in_array($current, ['sick_note', 'medical_certificate'], true) ? 'checked' : '' ?>><label for="f-share">Make available to the patient in the portal</label></div>
      <p class="small muted">Issued documents can't be edited. To correct one, revoke it and issue a new one.</p>
      <div class="form-actions" style="justify-content:flex-start"><button class="btn btn-primary" type="submit"><?= icon('file') ?> Issue and print</button></div>
    </form>
  </section>
  <section class="card">
    <h2>Issued for this patient</h2>
    <?php if (!$documents): ?><p class="muted">None yet.</p><?php else: ?>
      <ul class="list"><?php foreach ($documents as $d): ?>
        <li style="display:block"><a class="mono" href="<?= e(url('/letters/' . (int) $d['id'])) ?>"><?= e($d['ref']) ?></a> · <?= e(DocumentService::TYPES[$d['type']]) ?> <?= $d['status'] === 'revoked' ? '<span class="badge badge-err">Revoked</span>' : ($d['shared_with_patient'] ? '<span class="badge badge-info">In portal</span>' : '') ?>
          <br><span class="small muted"><?= e(fmt_datetime($d['issued_at'])) ?> · <?= e($d['author_name']) ?></span>
          <?php if ($d['status'] === 'issued' && can('documents.issue')): ?>
            <details><summary class="small">Revoke</summary><form method="post" action="<?= e(url('/letters/' . (int) $d['id'] . '/revoke')) ?>" class="filters" style="margin-top:.4rem"><?= csrf_field() ?>
              <div class="field"><label for="rv<?= (int) $d['id'] ?>">Reason</label><input class="input" id="rv<?= (int) $d['id'] ?>" name="reason" maxlength="255" required></div><div><button class="btn btn-ghost btn-sm" type="submit">Revoke</button></div></form></details>
          <?php endif; ?></li>
      <?php endforeach; ?></ul>
    <?php endif; ?>
  </section>
</div>
