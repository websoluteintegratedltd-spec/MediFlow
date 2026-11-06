<?php
use MediFlow\Auth\Auth;
use MediFlow\Billing\BillingService as BS;
use MediFlow\Core\Session;
use MediFlow\Core\View;

$printing = ($_GET['print'] ?? '') === '1';
$id = (int) $inv['id'];
$draft = $inv['status'] === 'draft';
$open = in_array($inv['status'], ['issued', 'partially_paid'], true);
$balance = $inv['status'] === 'cancelled' ? 0 : (int) $inv['balance_minor'];
$badge = ['draft' => 'badge-muted', 'issued' => 'badge-warn', 'partially_paid' => 'badge-info', 'paid' => 'badge-ok', 'cancelled' => 'badge-muted'];
$link = Session::get('_paystack_link');
Session::forget('_paystack_link');
$newReceipt = ctype_digit((string) ($_GET['receipt'] ?? '')) ? (int) $_GET['receipt'] : null;
?>
<?php if ($printing): ?>
  <?php View::partial('print_header', ['title' => $draft ? 'Bill (draft)' : 'Invoice', 'ref' => $inv['invoice_no'], 'date' => $inv['issued_at'] ?? $inv['created_at']]); ?>
  <p><strong>Bill to:</strong> <?= e($inv['patient_first'] . ' ' . $inv['patient_last']) ?> (<?= e($inv['patient_no']) ?>)</p>
<?php else: ?>
  <div class="page-head">
    <div>
      <h1>Invoice <span class="mono"><?= e($inv['invoice_no']) ?></span></h1>
      <p><span class="badge <?= $badge[$inv['status']] ?>"><?= e(BS::STATUS[$inv['status']]) ?></span>
        · <?= e($inv['patient_first'] . ' ' . $inv['patient_last']) ?> <span class="mono muted"><?= e($inv['patient_no']) ?></span>
        <?= $inv['issued_at'] ? ' · issued ' . e(fmt_datetime($inv['issued_at'])) : ' · opened ' . e(fmt_datetime($inv['created_at'])) ?></p>
    </div>
    <div style="display:flex;gap:.5rem;flex-wrap:wrap">
      <a class="btn btn-ghost" href="<?= e(url('/billing/invoices/' . $id, ['print' => 1])) ?>" target="_blank" rel="noopener"><?= icon('file') ?> Print</a>
      <?php if ($draft && can('billing.manage')): ?>
        <form method="post" action="<?= e(url('/billing/invoices/' . $id . '/issue')) ?>" data-confirm="Issue this invoice? Its lines are then locked."><?= csrf_field() ?><button class="btn btn-primary" type="submit">Issue invoice</button></form>
      <?php endif; ?>
    </div>
  </div>
  <?php if ($newReceipt): ?>
    <div class="alert alert-success"><?= icon('check') ?><div>Payment recorded. <a href="<?= e(url('/billing/payments/' . $newReceipt . '/receipt')) ?>" target="_blank" rel="noopener">Print receipt</a></div></div>
  <?php endif; ?>
  <?php if ($link): ?>
    <div class="alert alert-info"><?= icon('info') ?><div><strong>Paystack payment link:</strong><br><a href="<?= e($link) ?>" target="_blank" rel="noopener noreferrer" style="overflow-wrap:anywhere"><?= e($link) ?></a><br><span class="small">Open it on this device, or send it to the payer. The invoice updates automatically once Paystack confirms payment.</span></div></div>
  <?php endif; ?>
  <?php if ($inv['status'] === 'cancelled'): ?><div class="alert alert-warning"><?= icon('x') ?><div>Cancelled <?= e(fmt_datetime($inv['cancelled_at'])) ?>: <?= e($inv['cancel_reason']) ?></div></div><?php endif; ?>
<?php endif; ?>

<section class="<?= $printing ? '' : 'card' ?>">
  <div class="table-wrap"><table class="table">
    <thead><tr><th scope="col">Item</th><th scope="col">Category</th><th scope="col" class="num">Qty</th><th scope="col" class="num">Unit price</th><th scope="col" class="num">Amount</th><?php if ($draft && !$printing && can('billing.manage')): ?><th scope="col"><span class="sr-only">Actions</span></th><?php endif; ?></tr></thead>
    <tbody>
      <?php if (!$items): ?><tr><td colspan="6" class="muted">No charges yet.</td></tr><?php endif; ?>
      <?php foreach ($items as $it): ?>
        <tr>
          <td><?= e($it['description']) ?><?= !$printing && $it['origin'] ? '<div class="small muted">Automatic charge</div>' : '' ?></td>
          <td><?= e(BS::CATEGORIES[$it['category']]) ?></td>
          <td class="num"><?= (int) $it['quantity'] ?></td>
          <td class="num"><?= e(money($it['unit_price_minor'])) ?></td>
          <td class="num"><?= e(money($it['line_total_minor'])) ?></td>
          <?php if ($draft && !$printing && can('billing.manage')): ?>
            <td><form method="post" action="<?= e(url('/billing/invoices/' . $id . '/lines/' . (int) $it['id'] . '/delete')) ?>" data-confirm="Remove this line?"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit">Remove<span class="sr-only"> <?= e($it['description']) ?></span></button></form></td>
          <?php endif; ?>
        </tr>
      <?php endforeach; ?>
    </tbody>
    <tfoot>
      <tr><th scope="row" colspan="4" class="num">Subtotal</th><td class="num"><?= e(money($inv['subtotal_minor'])) ?></td></tr>
      <?php if ((int) $inv['discount_minor'] > 0): ?><tr><th scope="row" colspan="4" class="num">Discount</th><td class="num">−<?= e(money($inv['discount_minor'])) ?></td></tr><?php endif; ?>
      <tr><th scope="row" colspan="4" class="num">Total</th><td class="num"><strong><?= e(money($inv['total_minor'])) ?></strong></td></tr>
      <tr><th scope="row" colspan="4" class="num">Paid</th><td class="num"><?= e(money($inv['paid_minor'])) ?></td></tr>
      <tr><th scope="row" colspan="4" class="num">Balance due</th><td class="num"><strong><?= e(money($balance)) ?></strong></td></tr>
    </tfoot>
  </table></div>

  <?php if ($draft && !$printing && can('billing.manage')): ?>
    <details class="add-panel"><summary><?= icon('plus') ?> Add a charge</summary>
      <form method="post" action="<?= e(url('/billing/invoices/' . $id . '/lines')) ?>" novalidate>
        <?= csrf_field() ?>
        <div class="form-grid">
          <div class="field span-2"><label for="f-svc">From price list</label>
            <select class="input" id="f-svc" name="service_id"><option value="">— Custom charge (enter below) —</option>
              <?php foreach ($services as $s): ?><option value="<?= (int) $s['id'] ?>"><?= e($s['name']) ?> — <?= e(money($s['price_minor'])) ?></option><?php endforeach; ?>
            </select></div>
          <?php View::partial('field', ['name' => 'description', 'label' => 'Custom description', 'attrs' => 'maxlength="255"']); ?>
          <?php View::partial('field', ['name' => 'unit_price', 'label' => 'Custom unit price', 'attrs' => 'inputmode="decimal" placeholder="0.00"']); ?>
          <?php View::partial('select', ['name' => 'category', 'label' => 'Category', 'options' => BS::CATEGORIES, 'value' => 'other']); ?>
          <?php View::partial('field', ['name' => 'quantity', 'label' => 'Quantity', 'type' => 'number', 'value' => '1', 'attrs' => 'min="1" max="1000"']); ?>
        </div>
        <div class="form-actions"><button class="btn btn-primary" type="submit">Add</button></div>
      </form>
    </details>
  <?php endif; ?>
</section>

<?php if ($payments): ?>
  <section class="<?= $printing ? '' : 'card' ?>" style="margin-top:1rem" aria-labelledby="h-pay">
    <h2 id="h-pay">Payments</h2>
    <div class="table-wrap"><table class="table">
      <thead><tr><th scope="col">Receipt</th><th scope="col">Date</th><th scope="col">Method</th><th scope="col">Reference</th><th scope="col" class="num">Amount</th><th scope="col">Status</th><?php if (!$printing): ?><th scope="col"><span class="sr-only">Actions</span></th><?php endif; ?></tr></thead>
      <tbody>
        <?php foreach ($payments as $p): ?>
          <tr class="<?= $p['status'] === 'reversed' ? 'is-error' : '' ?>">
            <td class="mono"><?= e($p['receipt_no']) ?></td>
            <td class="small"><?= e(fmt_datetime($p['received_at'])) ?><div class="muted"><?= e($p['received_by_name'] ?? 'Paystack (automatic)') ?></div></td>
            <td><?= e(BS::METHODS[$p['method']]) ?></td>
            <td class="small mono"><?= e($p['reference'] ?? '—') ?></td>
            <td class="num"><?= e(money($p['amount_minor'])) ?></td>
            <td><?= $p['status'] === 'reversed' ? '<span class="badge badge-muted">Reversed</span><div class="small muted">' . e($p['reversal_reason']) . ' — ' . e($p['reversed_by_name']) . '</div>' : '<span class="badge badge-ok">Received</span>' ?></td>
            <?php if (!$printing): ?>
              <td style="white-space:nowrap">
                <?php if ($p['status'] === 'successful'): ?>
                  <a class="btn btn-ghost btn-sm" href="<?= e(url('/billing/payments/' . (int) $p['id'] . '/receipt')) ?>" target="_blank" rel="noopener">Receipt</a>
                  <?php if (can('billing.discount')): ?>
                    <details class="entry-status"><summary>Reverse</summary>
                      <form method="post" action="<?= e(url('/billing/payments/' . (int) $p['id'] . '/reverse')) ?>" data-confirm="Reverse this payment of <?= e(money($p['amount_minor'])) ?>? The balance will be restored.">
                        <?= csrf_field() ?><label class="sr-only" for="rv<?= (int) $p['id'] ?>">Reason</label>
                        <input class="input" id="rv<?= (int) $p['id'] ?>" name="reason" required minlength="5" maxlength="255" placeholder="Reason (required)">
                        <button class="btn btn-ghost btn-sm" type="submit">Reverse</button>
                      </form>
                    </details>
                  <?php endif; ?>
                <?php endif; ?>
              </td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  </section>
<?php endif; ?>

<?php if (!$printing): ?>
  <div class="grid grid-2" style="margin-top:1rem">
    <?php if (($draft || $open) && can('payments.record') && (int) $inv['total_minor'] > (int) $inv['paid_minor']): ?>
      <section class="card" aria-labelledby="h-rec">
        <h2 id="h-rec">Receive payment</h2>
        <?php if ($draft): ?><p class="small muted">Taking a payment issues this invoice and locks its lines.</p><?php endif; ?>
        <form method="post" action="<?= e(url('/billing/invoices/' . $id . '/payments')) ?>" novalidate>
          <?= csrf_field() ?>
          <div class="form-grid">
            <?php View::partial('field', ['name' => 'amount', 'label' => 'Amount', 'value' => minor_to_input($balance), 'required' => true, 'attrs' => 'inputmode="decimal"']); ?>
            <?php View::partial('select', ['name' => 'method', 'label' => 'Method', 'options' => array_diff_key(BS::METHODS, ['paystack' => 1, 'insurance' => 1]), 'value' => 'cash', 'required' => true]); ?>
            <?php View::partial('field', ['name' => 'reference', 'label' => 'POS / transfer reference', 'hint' => 'Required for POS and transfers', 'attrs' => 'maxlength="100"']); ?>
            <?php View::partial('field', ['name' => 'notes', 'label' => 'Notes', 'attrs' => 'maxlength="255"']); ?>
          </div>
          <div class="form-actions"><button class="btn btn-primary" type="submit" data-loading="Recording…"><span class="spinner" aria-hidden="true"></span><span data-label>Record payment</span></button></div>
        </form>
      </section>
    <?php endif; ?>

    <?php if ($open && can('payments.record')): ?>
      <section class="card" aria-labelledby="h-online">
        <h2 id="h-online">Online payment (Paystack)</h2>
        <?php if (!$paystackOn): ?>
          <p class="muted small">Online payments are not enabled<?= (Auth::user()['role_slug'] ?? '') === 'super_admin' ? ' — set them up in <a href="' . e(url('/settings/payments')) . '">Payment settings</a>' : '' ?>.</p>
        <?php else: ?>
          <form method="post" action="<?= e(url('/billing/invoices/' . $id . '/paystack')) ?>" novalidate>
            <?= csrf_field() ?>
            <div class="form-grid">
              <?php View::partial('field', ['name' => 'email', 'label' => 'Payer email', 'type' => 'email', 'value' => (string) ($inv['patient_email'] ?? ''), 'required' => true, 'hint' => 'Paystack sends its receipt here.']); ?>
              <?php View::partial('field', ['name' => 'amount', 'label' => 'Amount', 'value' => minor_to_input($balance), 'attrs' => 'inputmode="decimal"']); ?>
            </div>
            <div class="form-actions"><button class="btn btn-ghost" type="submit">Create payment link</button></div>
          </form>
        <?php endif; ?>
        <?php if ($online): ?>
          <h3 class="small muted" style="margin-top:1rem">Online payment attempts</h3>
          <ul class="list">
            <?php foreach ($online as $t): ?>
              <li><span class="small"><span class="mono"><?= e($t['reference']) ?></span> · <?= e(money($t['amount_minor'])) ?> · <?= e(fmt_datetime($t['created_at'])) ?><br>
                <span class="badge <?= $t['status'] === 'success' ? 'badge-ok' : ($t['status'] === 'mismatch' ? 'badge-err' : 'badge-muted') ?>"><?= e(ucfirst($t['status'])) ?></span> <?= e($t['gateway_response'] ?? '') ?></span>
                <?php if (!$t['payment_id']): ?>
                  <form method="post" action="<?= e(url('/billing/paystack/' . rawurlencode($t['reference']) . '/verify')) ?>"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit">Check status</button></form>
                <?php endif; ?></li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </section>
    <?php endif; ?>

    <?php if (in_array($inv['status'], ['draft', 'issued', 'partially_paid'], true) && (can('billing.manage') || can('billing.discount'))): ?>
      <section class="card" aria-labelledby="h-disc">
        <h2 id="h-disc">Discounts</h2>
        <?php foreach ($discounts as $d): ?>
          <div class="note <?= $d['status'] === 'rejected' ? 'is-error' : '' ?>">
            <strong><?= e(money($d['amount_minor'])) ?></strong><?= $d['kind'] === 'percent' ? ' (' . e(rtrim(rtrim($d['value'], '0'), '.')) . '%)' : '' ?>
            <span class="badge <?= ['pending' => 'badge-warn', 'approved' => 'badge-ok', 'rejected' => 'badge-muted'][$d['status']] ?>"><?= e(ucfirst($d['status'])) ?></span>
            <div class="small">Reason: <?= e($d['reason']) ?> · requested by <?= e($d['requested_by_name']) ?><?= $d['decided_by_name'] ? ' · decided by ' . e($d['decided_by_name']) : '' ?><?= $d['decision_note'] ? ' — ' . e($d['decision_note']) : '' ?></div>
            <?php if ($d['status'] === 'pending' && can('billing.discount') && (int) $d['requested_by'] !== Auth::id()): ?>
              <form method="post" action="<?= e(url('/billing/invoices/' . $id . '/discounts/' . (int) $d['id'] . '/decide')) ?>" class="filters" style="margin:.5rem 0 0">
                <?= csrf_field() ?>
                <div class="field"><label for="dn<?= (int) $d['id'] ?>">Note</label><input class="input" id="dn<?= (int) $d['id'] ?>" name="note" maxlength="255"></div>
                <div style="display:flex;gap:.4rem"><button class="btn btn-primary btn-sm" name="decision" value="approve" type="submit">Approve</button><button class="btn btn-ghost btn-sm" name="decision" value="reject" type="submit">Reject</button></div>
              </form>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
        <form method="post" action="<?= e(url('/billing/invoices/' . $id . '/discounts')) ?>" novalidate>
          <?= csrf_field() ?>
          <div class="form-grid">
            <?php View::partial('select', ['name' => 'kind', 'label' => 'Type', 'options' => ['amount' => 'Fixed amount', 'percent' => 'Percentage of subtotal']]); ?>
            <?php View::partial('field', ['name' => 'value', 'label' => 'Value', 'required' => true, 'attrs' => 'inputmode="decimal"']); ?>
            <?php View::partial('field', ['name' => 'reason', 'label' => 'Reason', 'required' => true, 'class' => 'span-2', 'hint' => 'e.g. Staff dependant (policy HR-12), hardship approved by MD', 'attrs' => 'maxlength="255"']); ?>
          </div>
          <p class="hint"><?= can('billing.discount') ? 'You are authorised: the discount applies immediately and is logged.' : 'Your request needs approval by an authorised colleague before it applies.' ?></p>
          <div class="form-actions"><button class="btn btn-ghost" type="submit"><?= can('billing.discount') ? 'Apply discount' : 'Request discount' ?></button></div>
        </form>
      </section>
    <?php endif; ?>

    <?php if ($inv['status'] !== 'cancelled' && (int) $inv['paid_minor'] === 0 && can('billing.manage')): ?>
      <section class="card" aria-labelledby="h-cancel">
        <h2 id="h-cancel">Cancel invoice</h2>
        <form method="post" action="<?= e(url('/billing/invoices/' . $id . '/cancel')) ?>" data-confirm="Cancel this invoice? Its automatic charges are released so they can be billed again correctly.">
          <?= csrf_field() ?>
          <div class="form-grid"><?php View::partial('field', ['name' => 'reason', 'label' => 'Reason', 'required' => true, 'class' => 'span-2', 'attrs' => 'maxlength="255" minlength="5"']); ?></div>
          <div class="form-actions"><button class="btn btn-ghost" type="submit">Cancel invoice</button></div>
        </form>
      </section>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php if ($claims || ($coverage && can('insurance.manage') && in_array($inv['status'], ['issued', 'partially_paid'], true))): ?>
  <section class="card" style="margin-top:1rem" id="insurance" aria-labelledby="h-ins">
    <h2 id="h-ins"><?= icon('umbrella') ?> Insurance</h2>
    <?php if ($pendingClaims > 0): ?><p>Awaiting <?= e(money($pendingClaims)) ?> from insurers. The patient's share is <strong><?= e(money(max(0, (int) $inv['total_minor'] - (int) $inv['paid_minor'] - $pendingClaims))) ?></strong>.</p><?php endif; ?>
    <?php if ($claims): ?>
      <ul class="list"><?php foreach ($claims as $c): ?>
        <li><span><a class="mono" href="<?= e(url('/insurance/claims/' . (int) $c['id'])) ?>"><?= e($c['ref']) ?></a> · <?= e($c['payer_name']) ?></span>
          <span class="small"><?= e(money($c['amount_minor'])) ?> · paid <?= e(money($c['paid_minor'])) ?> · <?= e(\MediFlow\Billing\InsuranceService::CLAIM_STATUS[$c['status']]) ?></span></li>
      <?php endforeach; ?></ul>
    <?php endif; ?>
    <?php if ($coverage && can('insurance.manage') && in_array($inv['status'], ['issued', 'partially_paid'], true) && ($sugg = \MediFlow\Billing\InsuranceService::suggestion($inv, $coverage)) > 0): ?>
      <form method="post" action="<?= e(url('/billing/invoices/' . $id . '/claim')) ?>" class="filters" style="margin-top:.75rem">
        <?= csrf_field() ?>
        <p class="small" style="flex-basis:100%;margin:0">Covered by <strong><?= e($coverage['payer_name']) ?></strong> (member <?= e($coverage['member_no']) ?>, <?= (int) $coverage['coverage_percent'] ?>%).</p>
        <div class="field"><label for="f-claim-amt">Claim amount</label><input class="input" id="f-claim-amt" name="amount" inputmode="decimal" required value="<?= e(minor_to_input($sugg)) ?>"></div>
        <div class="field"><label for="f-claim-auth">Authorisation code</label><input class="input" id="f-claim-auth" name="authorization_code" maxlength="60"></div>
        <div><button class="btn btn-primary" type="submit">Claim from insurer</button></div>
      </form>
    <?php endif; ?>
  </section>
<?php endif; ?>
