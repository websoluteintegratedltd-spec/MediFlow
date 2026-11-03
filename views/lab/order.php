<?php
use MediFlow\Auth\Auth;
use MediFlow\Clinical\LabService;
use MediFlow\Core\View;

$oid = (int) $o['id'];
$open = in_array($o['status'], ['collected', 'in_progress'], true);
$statusBadge = ['requested' => 'badge-info', 'collected' => 'badge-info', 'in_progress' => 'badge-warn', 'completed' => 'badge-ok', 'cancelled' => 'badge-muted'];
$flagBadge = ['normal' => 'badge-ok', 'low' => 'badge-warn', 'high' => 'badge-warn', 'critical_low' => 'badge-err', 'critical_high' => 'badge-err', 'abnormal' => 'badge-warn'];
$independent = (string) setting('lab.independent_verification', '1') === '1';
$range = static function (array $r): string {
    if ($r['ref_low'] !== null || $r['ref_high'] !== null) {
        $fmt = static fn ($v) => $v === null ? '' : rtrim(rtrim((string) $v, '0'), '.');
        return trim($fmt($r['ref_low']) . ' – ' . $fmt($r['ref_high']) . ' ' . ($r['unit'] ?? ''));
    }
    return (string) ($r['reference_text'] ?? '');
};
?>
<div class="page-head">
  <div>
    <h1>Lab request <span class="mono"><?= e($o['ref']) ?></span></h1>
    <p><span class="badge <?= $statusBadge[$o['status']] ?>"><?= e(ucfirst(str_replace('_', ' ', $o['status']))) ?></span>
      · <?= e(LabService::PRIORITIES[$o['priority']]) ?> · requested <?= e(fmt_datetime($o['created_at'])) ?> by Dr <?= e($o['requester_first'] . ' ' . $o['requester_last']) ?>
      <?= $o['collected_at'] ? ' · sample collected ' . e(fmt_datetime($o['collected_at'])) : '' ?></p>
  </div>
  <div style="display:flex;gap:.5rem;flex-wrap:wrap">
    <?php if ($o['status'] === 'requested' && can('lab.process')): ?>
      <form method="post" action="<?= e(url('/lab/orders/' . $oid . '/collect')) ?>"><?= csrf_field() ?><button class="btn btn-primary" type="submit"><?= icon('check') ?> Sample collected</button></form>
    <?php endif; ?>
    <?php if ((int) $o['verified_count'] > 0): ?><a class="btn btn-ghost" href="<?= e(url('/lab/orders/' . $oid . '/report')) ?>" target="_blank" rel="noopener"><?= icon('file') ?> Print report</a><?php endif; ?>
    <a class="btn btn-ghost" href="<?= e(url('/lab')) ?>">Worklist</a>
  </div>
</div>

<?php View::partial('patient_strip', ['p' => $o]); ?>
<?php if ($allergies !== null) { View::partial('allergy_banner', ['allergies' => $allergies]); } ?>
<?php if ($o['clinical_info']): ?><div class="alert alert-info"><?= icon('info') ?><div><strong>Clinical information:</strong> <?= e($o['clinical_info']) ?></div></div><?php endif; ?>
<?php if ($o['status'] === 'cancelled'): ?><div class="alert alert-warning"><?= icon('x') ?><div>Cancelled: <?= e($o['cancel_reason']) ?></div></div><?php endif; ?>
<?php if ($o['status'] === 'requested'): ?><div class="alert alert-info"><?= icon('clock') ?><div>Awaiting sample collection. Results can be entered once the sample is recorded as collected.</div></div><?php endif; ?>

<section class="card">
  <h2>Results</h2>
  <?php foreach ($results as $r): $rid = (int) $r['id']; ?>
    <article class="result-row" id="r<?= $rid ?>">
      <div class="result-head">
        <div>
          <strong><?= e($r['test_name']) ?></strong>
          <?php if ($r['specimen']): ?><span class="small muted"> · <?= e($r['specimen']) ?></span><?php endif; ?>
          <div class="small muted">Reference: <?= e($range($r) ?: 'not set') ?></div>
        </div>
        <div style="text-align:right">
          <?php if ($r['status'] === 'cancelled'): ?><span class="badge badge-muted">Cancelled</span>
          <?php elseif ($r['status'] === 'pending'): ?><span class="badge badge-muted">Pending</span>
          <?php else: ?>
            <div class="result-value"><?= e($r['result_value']) ?> <span class="small muted"><?= e($r['unit'] ?? '') ?></span></div>
            <?php if ($r['flag']): ?><span class="badge <?= $flagBadge[$r['flag']] ?>"><?= e(LabService::FLAG_LABELS[$r['flag']]) ?></span><?php endif; ?>
            <?= $r['status'] === 'entered' ? '<span class="badge badge-warn">Preliminary — not verified</span>' : '<span class="badge badge-ok">' . icon('check') . ' Verified</span>' ?>
            <?= $r['amended'] ? '<span class="badge badge-info">Amended</span>' : '' ?>
          <?php endif; ?>
        </div>
      </div>
      <?php if ($r['comment']): ?><p class="small">Comment: <?= e($r['comment']) ?></p><?php endif; ?>
      <?php if ($r['entered_at']): ?><p class="small muted">Entered by <?= e($r['entered_by_name']) ?> <?= e(fmt_datetime($r['entered_at'])) ?><?= $r['verified_at'] ? ' · verified by ' . e($r['verified_by_name']) . ' ' . e(fmt_datetime($r['verified_at'])) : '' ?></p><?php endif; ?>

      <?php if ($open && can('lab.process') && in_array($r['status'], ['pending', 'entered'], true)): ?>
        <form method="post" action="<?= e(url('/lab/orders/' . $oid . '/results/' . $rid)) ?>" class="filters" style="margin:.5rem 0 0">
          <?= csrf_field() ?>
          <div class="field">
            <label for="v<?= $rid ?>"><?= $r['status'] === 'entered' ? 'Correct result' : 'Result' ?><?= $r['unit'] ? ' (' . e($r['unit']) . ')' : '' ?></label>
            <?php if ($r['result_type'] === 'choice'): ?>
              <select class="input" id="v<?= $rid ?>" name="value" required><option value="">Select…</option>
                <?php foreach (array_filter(array_map('trim', explode(',', (string) $r['choices']))) as $ch): ?><option <?= $r['result_value'] === $ch ? 'selected' : '' ?>><?= e($ch) ?></option><?php endforeach; ?>
              </select>
            <?php else: ?>
              <input class="input" id="v<?= $rid ?>" name="value" required value="<?= e($r['result_value'] ?? '') ?>" <?= $r['result_type'] === 'numeric' ? 'inputmode="decimal"' : '' ?> maxlength="255">
            <?php endif; ?>
          </div>
          <div class="field" style="flex:2 1 200px"><label for="c<?= $rid ?>">Comment</label><input class="input" id="c<?= $rid ?>" name="comment" maxlength="255" value="<?= e($r['comment'] ?? '') ?>"></div>
          <div><button class="btn btn-ghost" type="submit">Save result</button></div>
        </form>
      <?php endif; ?>

      <?php if ($r['status'] === 'entered' && can('lab.verify')): ?>
        <?php if ($independent && (int) $r['entered_by'] === Auth::id()): ?>
          <p class="small muted"><?= icon('info') ?> You entered this result; another authorised person must verify it.</p>
        <?php else: ?>
          <form method="post" action="<?= e(url('/lab/orders/' . $oid . '/results/' . $rid . '/verify')) ?>" style="margin-top:.5rem" data-confirm="Verify and release <?= e($r['test_name']) ?> = <?= e($r['result_value']) ?>?">
            <?= csrf_field() ?><button class="btn btn-primary btn-sm" type="submit"><?= icon('check') ?> Verify &amp; release</button>
          </form>
        <?php endif; ?>
      <?php endif; ?>

      <?php if ($r['status'] === 'verified' && can('lab.verify')): ?>
        <details class="add-panel"><summary>Amend verified result</summary>
          <form method="post" action="<?= e(url('/lab/orders/' . $oid . '/results/' . $rid . '/amend')) ?>" data-confirm="Record an amendment to this verified result? The clinician will see it marked as amended.">
            <?= csrf_field() ?>
            <div class="form-grid">
              <div class="field"><label for="av<?= $rid ?>">Corrected result</label><input class="input" id="av<?= $rid ?>" name="value" required value="<?= e($r['result_value']) ?>" maxlength="255"></div>
              <div class="field"><label for="ac<?= $rid ?>">Comment</label><input class="input" id="ac<?= $rid ?>" name="comment" value="<?= e($r['comment'] ?? '') ?>" maxlength="255"></div>
              <div class="field span-2"><label for="ar<?= $rid ?>">Reason for amendment <span class="req" aria-hidden="true">*</span></label><input class="input" id="ar<?= $rid ?>" name="reason" required minlength="5" maxlength="255"></div>
            </div>
            <div class="form-actions"><button class="btn btn-ghost" type="submit">Record amendment</button></div>
          </form>
        </details>
      <?php endif; ?>

      <?php foreach ($amendments[$rid] ?? [] as $a): ?>
        <p class="small muted">Amended <?= e(fmt_datetime($a['amended_at'])) ?> by <?= e($a['amended_by_name']) ?>: “<?= e($a['previous_value']) ?>” → “<?= e($a['new_value']) ?>”. Reason: <?= e($a['reason']) ?></p>
      <?php endforeach; ?>
    </article>
  <?php endforeach; ?>
</section>

<?php if (!in_array($o['status'], ['completed', 'cancelled'], true) && (int) $o['verified_count'] === 0 && (can('lab.process') || (int) $o['requested_by'] === Auth::id())): ?>
  <section class="card" style="margin-top:1rem">
    <h2>Cancel request</h2>
    <form method="post" action="<?= e(url('/lab/orders/' . $oid . '/cancel')) ?>" data-confirm="Cancel this laboratory request?">
      <?= csrf_field() ?>
      <div class="form-grid"><?php View::partial('field', ['name' => 'reason', 'label' => 'Reason', 'required' => true, 'class' => 'span-2', 'hint' => 'e.g. Sample haemolysed — re-request; ordered in error', 'attrs' => 'maxlength="255" minlength="3"']); ?></div>
      <div class="form-actions"><button class="btn btn-ghost" type="submit">Cancel request</button></div>
    </form>
  </section>
<?php endif; ?>
