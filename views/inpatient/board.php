<?php use MediFlow\Inpatient\InpatientService; /** $wards, $beds, $counts */
$badge = ['available' => 'badge-ok', 'occupied' => 'badge-info', 'cleaning' => 'badge-warn', 'out_of_service' => 'badge-muted']; ?>
<div class="page-head">
  <div><h1>Inpatients</h1><p><?= (int) ($counts['inpatients'] ?? 0) ?> admitted · <?= (int) ($counts['available'] ?? 0) ?> of <?= (int) ($counts['beds'] ?? 0) ?> beds available</p></div>
  <div style="display:flex;gap:.5rem;flex-wrap:wrap">
    <a class="btn btn-ghost" href="<?= e(url('/inpatients/discharged')) ?>">Discharges</a>
    <?php if (can('wards.manage')): ?><a class="btn btn-ghost" href="<?= e(url('/inpatients/wards')) ?>"><?= icon('settings') ?> Wards and beds</a><?php endif; ?>
  </div>
</div>
<?php if (can('inpatient.admit')): ?><p class="small muted">To admit a patient, open their record (or a consultation) and choose <strong>Admit</strong>.</p><?php endif; ?>
<?php if (!$wards): ?>
  <div class="card empty"><?= icon('bed') ?><p>No wards yet.<?= can('wards.manage') ? ' <a href="' . e(url('/inpatients/wards')) . '">Set up wards and beds</a>.' : ' An administrator needs to set up wards.' ?></p></div>
<?php endif; ?>
<?php foreach ($wards as $w): ?>
  <section class="card" style="margin-bottom:1rem" aria-labelledby="ward-<?= (int) $w['id'] ?>">
    <div class="card-head">
      <h2 id="ward-<?= (int) $w['id'] ?>"><?= e($w['name']) ?> <span class="small muted">· <?= e(InpatientService::WARD_TYPES[$w['type']]) ?><?= $w['gender'] !== 'mixed' ? ' · ' . e(InpatientService::GENDERS[$w['gender']]) : '' ?></span></h2>
      <span class="small muted"><?= (int) $w['beds_occupied'] ?> / <?= (int) $w['beds_total'] ?> occupied</span>
    </div>
    <?php if (!$beds[(int) $w['id']]): ?><p class="muted">No beds on this ward.</p><?php endif; ?>
    <ul class="bed-grid">
      <?php foreach ($beds[(int) $w['id']] as $b): ?>
        <li class="bed bed-<?= e($b['status']) ?>">
          <div class="bed-top"><strong><?= e($b['label']) ?></strong> <span class="badge <?= $badge[$b['status']] ?>"><?= e(InpatientService::BED_STATUS[$b['status']]) ?></span></div>
          <?php if ($b['admission_id']): ?>
            <a href="<?= e(url('/inpatients/' . (int) $b['admission_id'])) ?>"><?= e($b['last_name'] . ', ' . $b['first_name']) ?></a>
            <span class="small muted mono"><?= e($b['patient_no']) ?> · day <?= max(1, (int) utc_to_local($b['admitted_at'])->setTime(0, 0)->diff(local_now()->setTime(0, 0))->days + 1) ?></span>
          <?php elseif (can('inpatient.manage') && $b['status'] !== 'occupied'): ?>
            <form method="post" action="<?= e(url('/inpatients/beds/' . (int) $b['id'] . '/status')) ?>" class="bed-actions">
              <?= csrf_field() ?>
              <?php if ($b['status'] !== 'available'): ?><button class="btn btn-ghost btn-sm" name="status" value="available" type="submit">Mark available</button><?php endif; ?>
              <?php if ($b['status'] === 'available'): ?><button class="btn btn-ghost btn-sm" name="status" value="out_of_service" type="submit">Out of service</button><?php endif; ?>
            </form>
            <?php if ($b['notes']): ?><span class="small muted"><?= e($b['notes']) ?></span><?php endif; ?>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>
  </section>
<?php endforeach; ?>
