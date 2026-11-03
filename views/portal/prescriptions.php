<?php use MediFlow\Clinical\PrescriptionService; $label = ['active' => 'Ready to collect', 'partially_dispensed' => 'Partly collected', 'dispensed' => 'Collected', 'cancelled' => 'Cancelled by your doctor']; ?>
<h1 class="portal-h1">Medicines</h1>
<div class="alert alert-info"><?= icon('info') ?><div>Take medicines exactly as your doctor or pharmacist told you. Do not stop or change a medicine without asking them.</div></div>
<?php if (!$rows): ?><section class="card"><p class="muted">No prescriptions.</p></section><?php endif; ?>
<?php foreach ($rows as $r): ?>
  <section class="card <?= $r['status'] === 'cancelled' ? 'is-error' : '' ?>" style="margin-bottom:1rem">
    <div class="card-head"><h2 style="font-size:1rem"><?= e(fmt_datetime($r['created_at'], false)) ?> · Dr <?= e($r['prescriber_last']) ?></h2>
      <span class="badge <?= $r['status'] === 'cancelled' ? 'badge-muted' : ($r['status'] === 'dispensed' ? 'badge-ok' : 'badge-info') ?>"><?= e($label[$r['status']] ?? $r['status']) ?></span></div>
    <ul class="list">
      <?php foreach ($r['items'] as $it): ?>
        <li><span><strong><?= e($it['drug_name']) ?></strong> <?= e(trim(($it['strength'] ?? '') . ' ' . ($it['dosage_form'] ?? ''))) ?><br>
          <span class="small"><?= e($it['dose']) ?>, <?= e(PrescriptionService::ROUTES[$it['route']] ?? $it['route']) ?>, <?= e($it['frequency']) ?><?= $it['duration'] ? ' for ' . e($it['duration']) : '' ?></span>
          <?= $it['instructions'] ? '<br><span class="small muted">' . e($it['instructions']) . '</span>' : '' ?></span></li>
      <?php endforeach; ?>
    </ul>
  </section>
<?php endforeach; ?>
