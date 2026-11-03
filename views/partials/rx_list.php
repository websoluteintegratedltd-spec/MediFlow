<?php
/** Prescriptions summary. Var: $prescriptions (with items) */
use MediFlow\Clinical\PrescriptionService;
$badge = ['active' => 'badge-info', 'partially_dispensed' => 'badge-warn', 'dispensed' => 'badge-ok', 'cancelled' => 'badge-muted'];
?>
<?php if (!$prescriptions): ?>
  <p class="muted">No prescriptions.</p>
<?php else: ?>
  <ul class="list">
    <?php foreach ($prescriptions as $r): ?>
      <li style="align-items:flex-start" class="<?= $r['status'] === 'cancelled' ? 'is-error' : '' ?>">
        <span>
          <a class="mono" href="<?= e(url('/prescriptions/' . (int) $r['id'])) ?>"><?= e($r['ref']) ?></a>
          <span class="badge <?= $badge[$r['status']] ?>"><?= e(ucfirst(str_replace('_', ' ', $r['status']))) ?></span>
          <span class="small muted"> · <?= e(fmt_datetime($r['created_at'])) ?> · Dr <?= e($r['prescriber_last']) ?></span>
          <?php foreach ($r['items'] as $it): ?>
            <br><strong><?= e($it['drug_name']) ?></strong> <?= e($it['strength'] ?? '') ?> — <?= e($it['dose']) ?>, <?= e(PrescriptionService::ROUTES[$it['route']] ?? $it['route']) ?>, <?= e($it['frequency']) ?><?= $it['duration'] ? ' for ' . e($it['duration']) : '' ?>
          <?php endforeach; ?>
        </span>
      </li>
    <?php endforeach; ?>
  </ul>
<?php endif; ?>
