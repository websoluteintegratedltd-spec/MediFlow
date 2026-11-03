<?php
/** Allergy banner shown on every clinical screen. Var: $allergies (active only is fine; inactive are ignored) */
$active = array_values(array_filter($allergies, static fn ($a) => $a['status'] === 'active'));
?>
<?php if ($active): ?>
  <div class="allergy-banner" role="alert">
    <?= icon('alert') ?>
    <div><strong>Allergies:</strong>
      <?php foreach ($active as $i => $a): ?><?= $i ? '; ' : '' ?><strong><?= e($a['allergen']) ?></strong><span class="small"> (<?= e(MediFlow\Clinical\ClinicalService::SEVERITY[$a['severity']]) ?><?= $a['reaction'] ? ' — ' . e($a['reaction']) : '' ?>)</span><?php endforeach; ?>
    </div>
  </div>
<?php else: ?>
  <div class="allergy-banner is-none" role="status"><?= icon('info') ?><div><strong>No allergies recorded.</strong> This does not confirm the patient has none — ask and record.</div></div>
<?php endif; ?>
