<div class="page-head">
  <div><h1>Pharmacy</h1><p>Prescriptions waiting to be dispensed, and stock alerts.</p></div>
  <?php if (can('inventory.manage')): ?>
    <div style="display:flex;gap:.5rem;flex-wrap:wrap">
      <a class="btn btn-ghost" href="<?= e(url('/pharmacy/stock')) ?>">Medicines &amp; stock</a>
      <a class="btn btn-primary" href="<?= e(url('/pharmacy/receive')) ?>"><?= icon('plus') ?> Receive stock</a>
    </div>
  <?php endif; ?>
</div>
<div class="grid grid-4">
  <div class="card stat"><span class="stat-icon"><?= icon('pill') ?></span><div><div class="stat-value"><?= (int) $counts['queue'] ?></div><div class="stat-label">Prescriptions waiting</div></div></div>
  <a class="card stat" href="<?= e(url('/pharmacy/stock', ['filter' => 'low'])) ?>" style="color:inherit;text-decoration:none"><span class="stat-icon rose"><?= icon('alert') ?></span><div><div class="stat-value"><?= (int) $counts['low'] ?></div><div class="stat-label">At or below re-order level</div></div></a>
  <a class="card stat" href="<?= e(url('/pharmacy/stock', ['filter' => 'expiring'])) ?>" style="color:inherit;text-decoration:none"><span class="stat-icon violet"><?= icon('clock') ?></span><div><div class="stat-value"><?= (int) $counts['expiring'] ?></div><div class="stat-label">Batches expiring soon</div></div></a>
  <a class="card stat" href="<?= e(url('/pharmacy/stock', ['filter' => 'blocked'])) ?>" style="color:inherit;text-decoration:none"><span class="stat-icon rose"><?= icon('x') ?></span><div><div class="stat-value"><?= (int) $counts['expired'] ?></div><div class="stat-label">Expired batches still on shelf</div></div></a>
</div>
<section class="card" style="margin-top:1rem">
  <h2>Dispensing queue</h2>
  <?php if (!$queue): ?>
    <div class="empty"><?= icon('pill') ?><p>No prescriptions waiting.</p></div>
  <?php else: ?>
    <div class="table-wrap"><table class="table">
      <thead><tr><th scope="col">Issued</th><th scope="col">Prescription</th><th scope="col">Patient</th><th scope="col">Prescriber</th><th scope="col" class="num">Items</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
      <tbody>
        <?php foreach ($queue as $r): ?>
          <tr>
            <td style="white-space:nowrap"><?= e(fmt_datetime($r['created_at'])) ?></td>
            <td class="mono"><?= e($r['ref']) ?><?= $r['allergy_override_reason'] ? ' <span class="badge badge-err" title="Issued despite an allergy alert">Allergy override</span>' : '' ?></td>
            <td><?= e($r['patient_last'] . ', ' . $r['patient_first']) ?><div class="mono muted small"><?= e($r['patient_no']) ?></div></td>
            <td>Dr <?= e($r['prescriber_last']) ?></td>
            <td class="num"><?= (int) $r['item_count'] ?></td>
            <td><?= $r['status'] === 'partially_dispensed' ? '<span class="badge badge-info">Part-dispensed</span>' : '<span class="badge badge-warn">Waiting</span>' ?></td>
            <td><?php if (can('pharmacy.dispense')): ?><a class="btn btn-primary btn-sm" href="<?= e(url('/pharmacy/dispense/' . (int) $r['id'])) ?>">Dispense</a><?php else: ?><a class="btn btn-ghost btn-sm" href="<?= e(url('/prescriptions/' . (int) $r['id'])) ?>">View</a><?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
</section>
