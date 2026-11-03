<?php use MediFlow\Portal\PortalService; $open = in_array($r['status'], ['open', 'in_progress'], true); ?>
<div class="page-head">
  <div><h1>Request <span class="mono"><?= e($r['ref']) ?></span></h1>
    <p><?= e(PortalService::REQUEST_TYPES[$r['type']]) ?> · <a href="<?= e(url('/patients/' . (int) $r['pid'])) ?>"><?= e($r['first_name'] . ' ' . $r['last_name']) ?></a> <span class="mono muted"><?= e($r['patient_no']) ?></span>
      · received <?= e(fmt_datetime($r['created_at'])) ?> via <?= e(str_replace('_', ' ', $r['channel'])) ?> · due <?= e($r['due_date']) ?> · <strong><?= e(str_replace('_', ' ', $r['status'])) ?></strong></p></div>
  <a class="btn btn-ghost" href="<?= e(url('/privacy/requests')) ?>">All requests</a>
</div>
<div class="grid grid-2">
  <section class="card"><h2>What the patient asked</h2><p><?= nl2br(e($r['details'])) ?></p>
    <?php if ($r['type'] === 'access' || $r['type'] === 'portability'): ?><p class="small muted">Verify the requester's identity before releasing records. Provide records in a commonly used format; a full machine-readable export will be added with the privacy tools in a later release.</p><?php endif; ?>
    <?php if ($r['type'] === 'deletion'): ?><p class="small muted">Medical records are subject to legal retention periods. Where records must be kept, refuse with the reason; non-clinical data (e.g. marketing contacts) can usually be removed.</p><?php endif; ?>
    <?php if ($r['type'] === 'correction'): ?><p class="small muted">Correct demographic errors on the patient record. Clinical entries are never overwritten — use the clinical amendment process.</p><?php endif; ?>
  </section>
  <section class="card"><h2>Response</h2>
    <?php if ($r['response']): ?><p><?= nl2br(e($r['response'])) ?></p><p class="small muted"><?= e($r['handled_by_name'] ?? '') ?><?= $r['closed_at'] ? ' · closed ' . e(fmt_datetime($r['closed_at'])) : '' ?></p><?php endif; ?>
    <?php if ($open): ?>
      <form method="post" action="<?= e(url('/privacy/requests/' . (int) $r['id'])) ?>">
        <?= csrf_field() ?>
        <div class="field"><label for="f-resp">Response to the patient</label><textarea class="input" id="f-resp" name="response" rows="5" maxlength="5000"><?= e($r['response'] ?? '') ?></textarea>
          <p class="hint">The patient sees this in the portal when the request is completed or refused.</p></div>
        <div class="form-actions" style="justify-content:flex-start">
          <?php if ($r['status'] === 'open'): ?><button class="btn btn-ghost" name="status" value="in_progress" type="submit">Mark in progress</button><?php endif; ?>
          <button class="btn btn-primary" name="status" value="completed" type="submit">Complete</button>
          <button class="btn btn-ghost" name="status" value="rejected" type="submit">Refuse with reason</button>
        </div>
      </form>
    <?php endif; ?>
  </section>
</div>
