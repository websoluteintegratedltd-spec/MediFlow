<?php
use MediFlow\Core\View;
use MediFlow\Pharmacy\InventoryService;
$manage = can('inventory.manage');
$mvLabels = ['receipt' => 'Received', 'dispense' => 'Dispensed', 'adjust_in' => 'Adjustment +', 'adjust_out' => 'Adjustment −', 'expired_writeoff' => 'Expired write-off', 'recall_writeoff' => 'Recall write-off', 'supplier_return' => 'Returned to supplier'];
?>
<div class="page-head">
  <div><h1><?= e($m['generic_name']) ?> <?= e($m['strength'] ?? '') ?></h1>
    <p><span class="mono"><?= e($m['code']) ?></span> · <?= e($m['dosage_form'] ?? '') ?> · counted in <?= e($m['unit']) ?> · <?= e(money($m['price_minor'])) ?> per <?= e($m['unit']) ?><?= $m['is_active'] ? '' : ' · <span class="badge badge-muted">Inactive</span>' ?></p></div>
  <a class="btn btn-ghost" href="<?= e(url('/pharmacy/stock')) ?>">All medicines</a>
</div>

<section class="card">
  <h2>Batches</h2>
  <?php if (!$batches): ?><p class="muted">No stock received yet.</p><?php else: ?>
    <?php foreach ($batches as $b):
        $expired = $b['expiry_date'] < $today;
        $soonExp = !$expired && $b['expiry_date'] <= $soon;
        $usable = !$expired && $b['status'] === 'available';
    ?>
      <article class="result-row" id="b<?= (int) $b['id'] ?>">
        <div class="result-head">
          <div><strong>Batch <span class="mono"><?= e($b['batch_no']) ?></span></strong>
            <div class="small muted">Expires <?= e($b['expiry_date']) ?> · received <?= (int) $b['quantity_received'] ?><?= $b['receipt_ref'] ? ' on ' . e($b['receipt_ref']) : '' ?><?= $b['supplier_name'] ? ' from ' . e($b['supplier_name']) : '' ?> · cost <?= e(money($b['unit_cost_minor'])) ?>/unit</div></div>
          <div style="text-align:right">
            <div class="result-value"><?= (int) $b['quantity_on_hand'] ?> <span class="small muted"><?= e($m['unit']) ?></span></div>
            <?php if ($expired): ?><span class="badge badge-err">Expired</span><?php elseif ($soonExp): ?><span class="badge badge-warn">Expiring soon</span><?php endif; ?>
            <?php if ($b['status'] !== 'available'): ?><span class="badge badge-err"><?= e(ucfirst($b['status'])) ?></span><?php elseif ($usable): ?><span class="badge badge-ok">Usable</span><?php endif; ?>
          </div>
        </div>
        <?php if ($b['status_reason']): ?><p class="small muted"><?= e($b['status_reason']) ?></p><?php endif; ?>
        <?php if ($manage && ((int) $b['quantity_on_hand'] > 0 || ($b['status'] === 'available' && !$expired))): ?>
          <div style="display:flex;gap:1rem;flex-wrap:wrap;margin-top:.5rem">
            <details class="entry-status"><summary>Adjust</summary>
              <form method="post" action="<?= e(url('/pharmacy/batches/' . (int) $b['id'] . '/adjust')) ?>">
                <?= csrf_field() ?>
                <label class="sr-only" for="ad<?= (int) $b['id'] ?>">Change (+/−)</label><input class="input" id="ad<?= (int) $b['id'] ?>" type="number" name="delta" placeholder="e.g. -2" required>
                <label class="sr-only" for="ar<?= (int) $b['id'] ?>">Reason</label><select class="input" id="ar<?= (int) $b['id'] ?>" name="reason"><?php foreach (InventoryService::ADJUST_REASONS as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach; ?></select>
                <label class="sr-only" for="an<?= (int) $b['id'] ?>">Note</label><input class="input" id="an<?= (int) $b['id'] ?>" name="note" maxlength="200" placeholder="Note">
                <button class="btn btn-ghost btn-sm" type="submit">Save</button>
              </form>
            </details>
            <?php if ($b['status'] !== 'recalled'): ?>
              <details class="entry-status"><summary><?= $b['status'] === 'quarantined' ? 'Release / recall' : 'Quarantine / recall' ?></summary>
                <form method="post" action="<?= e(url('/pharmacy/batches/' . (int) $b['id'] . '/status')) ?>" data-confirm="Change the status of batch <?= e($b['batch_no']) ?>? Recalled batches can never be dispensed again.">
                  <?= csrf_field() ?>
                  <label class="sr-only" for="st<?= (int) $b['id'] ?>">Status</label>
                  <select class="input" id="st<?= (int) $b['id'] ?>" name="status">
                    <?php if ($b['status'] !== 'quarantined'): ?><option value="quarantined">Quarantine (hold)</option><?php else: ?><option value="available">Release to use</option><?php endif; ?>
                    <option value="recalled">Recalled</option>
                  </select>
                  <label class="sr-only" for="sr<?= (int) $b['id'] ?>">Reason</label><input class="input" id="sr<?= (int) $b['id'] ?>" name="reason" required minlength="5" maxlength="255" placeholder="Reason / recall notice ref.">
                  <button class="btn btn-ghost btn-sm" type="submit">Save</button>
                </form>
              </details>
            <?php endif; ?>
            <?php if (($expired || $b['status'] === 'recalled') && (int) $b['quantity_on_hand'] > 0): ?>
              <details class="entry-status"><summary>Write off</summary>
                <form method="post" action="<?= e(url('/pharmacy/batches/' . (int) $b['id'] . '/writeoff')) ?>" data-confirm="Write off all <?= (int) $b['quantity_on_hand'] ?> units of batch <?= e($b['batch_no']) ?>?">
                  <?= csrf_field() ?>
                  <label class="sr-only" for="wo<?= (int) $b['id'] ?>">Disposal note</label><input class="input" id="wo<?= (int) $b['id'] ?>" name="reason" maxlength="255" placeholder="Disposal method / witness">
                  <button class="btn btn-ghost btn-sm" type="submit">Write off</button>
                </form>
              </details>
            <?php endif; ?>
          </div>
        <?php endif; ?>
      </article>
    <?php endforeach; ?>
  <?php endif; ?>
</section>

<div class="grid grid-2" style="margin-top:1rem">
  <section class="card">
    <h2>Stock ledger</h2>
    <?php if (!$movements): ?><p class="muted">No movements.</p><?php else: ?>
      <div class="table-wrap"><table class="table">
        <thead><tr><th scope="col">When</th><th scope="col">Type</th><th scope="col">Batch</th><th scope="col" class="num">Qty</th><th scope="col">By</th></tr></thead>
        <tbody>
          <?php foreach ($movements as $mv): ?>
            <tr><td class="small" style="white-space:nowrap"><?= e(fmt_datetime($mv['created_at'])) ?></td>
              <td><?= e($mvLabels[$mv['type']] ?? $mv['type']) ?><?= $mv['reference'] || $mv['reason'] ? '<div class="small muted">' . e(trim(($mv['reference'] ?? '') . ' ' . ($mv['reason'] ?? ''))) . '</div>' : '' ?></td>
              <td class="mono small"><?= e($mv['batch_no']) ?></td>
              <td class="num"><?= (int) $mv['quantity'] > 0 ? '+' : '' ?><?= (int) $mv['quantity'] ?></td>
              <td class="small"><?= e($mv['user_name']) ?></td></tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    <?php endif; ?>
  </section>
  <?php if ($manage): ?>
    <section class="card"><h2>Edit catalogue entry</h2><?= View::fetch('pharmacy/medicine_form', ['m' => $m, 'embedded' => true]) ?></section>
  <?php endif; ?>
</div>
