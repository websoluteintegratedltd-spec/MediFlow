<?php
use MediFlow\Clinical\LabService;
$range = static function (array $r): string {
    if ($r['ref_low'] !== null || $r['ref_high'] !== null) {
        return trim(($r['ref_low'] !== null ? (string) (float) $r['ref_low'] : '') . ' – ' . ($r['ref_high'] !== null ? (string) (float) $r['ref_high'] : '') . ' ' . ($r['unit'] ?? ''));
    }
    return (string) ($r['reference_text'] ?? '');
};
?>
<p><a href="<?= e(url('/portal/results')) ?>">← All results</a></p>
<h1 class="portal-h1">Results from <?= e(fmt_datetime($o['created_at'], false)) ?></h1>
<p class="muted small">Requested by Dr <?= e($o['requester_last']) ?> · <span class="mono"><?= e($o['ref']) ?></span></p>
<?php if ($o['pending']): ?><div class="alert alert-info"><?= icon('clock') ?><div><?= (int) $o['pending'] ?> more result(s) from this request are not ready yet.</div></div><?php endif; ?>
<section class="card">
  <?php foreach ($o['results'] as $r): ?>
    <article class="result-row">
      <div class="result-head">
        <div><strong><?= e($r['test_name']) ?></strong><div class="small muted">Usual range: <?= e($range($r) ?: 'not stated') ?></div></div>
        <div style="text-align:right"><div class="result-value"><?= e($r['result_value']) ?> <span class="small muted"><?= e($r['unit'] ?? '') ?></span></div>
          <?php if ($r['flag'] && $r['flag'] !== 'normal'): ?><span class="badge badge-warn"><?= e(LabService::FLAG_LABELS[$r['flag']]) ?></span><?php endif; ?>
          <?= $r['amended'] ? '<span class="badge badge-info">Corrected</span>' : '' ?></div>
      </div>
      <?php if ($r['comment']): ?><p class="small"><?= e($r['comment']) ?></p><?php endif; ?>
    </article>
  <?php endforeach; ?>
</section>
<p class="small muted" style="margin-top:1rem">A result outside the usual range is not always a problem. If you are worried, contact the hospital.</p>
