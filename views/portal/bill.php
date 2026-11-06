<?php use MediFlow\Billing\BillingService as BS; ?>
<p><a href="<?= e(url('/portal/bills')) ?>">← All bills</a></p>
<h1 class="portal-h1">Bill <span class="mono"><?= e($inv['invoice_no']) ?></span></h1>
<section class="card">
  <div class="table-wrap"><table class="table">
    <thead><tr><th scope="col">Item</th><th scope="col" class="num">Qty</th><th scope="col" class="num">Amount</th></tr></thead>
    <tbody><?php foreach ($inv['items'] as $it): ?><tr><td><?= e($it['description']) ?></td><td class="num"><?= (int) $it['quantity'] ?></td><td class="num"><?= e(money($it['line_total_minor'])) ?></td></tr><?php endforeach; ?></tbody>
    <tfoot>
      <?php if ((int) $inv['discount_minor'] > 0): ?><tr><th scope="row" colspan="2" class="num">Discount</th><td class="num">−<?= e(money($inv['discount_minor'])) ?></td></tr><?php endif; ?>
      <tr><th scope="row" colspan="2" class="num">Total</th><td class="num"><strong><?= e(money($inv['total_minor'])) ?></strong></td></tr>
      <tr><th scope="row" colspan="2" class="num">Paid</th><td class="num"><?= e(money($inv['paid_minor'])) ?></td></tr>
      <?php if ((int) $inv['insurer_minor'] > 0): ?><tr><th scope="row" colspan="2" class="num">Claimed from your insurer</th><td class="num"><?= e(money($inv['insurer_minor'])) ?></td></tr><?php endif; ?>
      <tr><th scope="row" colspan="2" class="num">Your balance</th><td class="num"><strong><?= e(money($inv['balance_minor'])) ?></strong></td></tr>
    </tfoot>
  </table></div>
</section>
<?php if ($inv['payments']): ?>
  <section class="card" style="margin-top:1rem"><h2>Payments</h2>
    <ul class="list"><?php foreach ($inv['payments'] as $p): ?>
      <li class="<?= $p['status'] === 'reversed' ? 'is-error' : '' ?>"><span><span class="mono"><?= e($p['receipt_no']) ?></span> · <?= e(fmt_datetime($p['received_at'], false)) ?> · <?= e(BS::METHODS[$p['method']]) ?><?= $p['status'] === 'reversed' ? ' (reversed)' : '' ?></span><strong><?= e(money($p['amount_minor'])) ?></strong></li>
    <?php endforeach; ?></ul>
  </section>
<?php endif; ?>
<?php if ((int) $inv['balance_minor'] > 0): ?>
  <section class="card" style="margin-top:1rem">
    <h2>Pay</h2>
    <?php if ($paystackOn): ?>
      <p class="small muted">You will be taken to Paystack's secure page to pay by card, bank transfer or USSD. Your card details go to Paystack only, never to the hospital's system.</p>
      <form method="post" action="<?= e(url('/portal/bills/' . (int) $inv['id'] . '/pay')) ?>" novalidate>
        <?= csrf_field() ?>
        <div class="form-grid"><?php MediFlow\Core\View::partial('field', ['name' => 'email', 'label' => 'Email for your Paystack receipt', 'type' => 'email', 'value' => (string) ($me['email'] ?: ($me['patient_email'] ?? '')), 'required' => true, 'autocomplete' => 'email']); ?></div>
        <div class="form-actions"><button class="btn btn-primary" type="submit">Pay <?= e(money($inv['balance_minor'])) ?> online</button></div>
      </form>
    <?php else: ?>
      <p class="muted">Please pay at the hospital's cashier. Online payment is not available.</p>
    <?php endif; ?>
  </section>
<?php endif; ?>
