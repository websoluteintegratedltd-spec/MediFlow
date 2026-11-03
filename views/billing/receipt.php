<?php use MediFlow\Billing\BillingService as BS; ?>
<?php MediFlow\Core\View::partial('print_header', ['title' => 'Payment receipt', 'ref' => $p['receipt_no'], 'date' => $p['received_at']]); ?>
<?php if ($p['status'] === 'reversed'): ?><p class="alert alert-warning"><strong>REVERSED</strong> <?= e(fmt_datetime($p['reversed_at'])) ?>: <?= e($p['reversal_reason']) ?>. This receipt is void.</p><?php endif; ?>
<dl class="kv print-kv">
  <dt>Received from</dt><dd><?= e($p['patient_first'] . ' ' . $p['patient_last']) ?> (<?= e($p['patient_no']) ?>)</dd>
  <dt>Invoice</dt><dd><?= e($p['invoice_no']) ?></dd>
  <dt>Amount</dt><dd><strong style="font-size:1.3rem"><?= e(money($p['amount_minor'])) ?></strong></dd>
  <dt>Method</dt><dd><?= e(BS::METHODS[$p['method']]) ?><?= $p['reference'] ? ' · ref ' . e($p['reference']) : '' ?></dd>
  <dt>Invoice balance after this payment</dt><dd><?= e(money((int) $p['total_minor'] - (int) $p['paid_minor'])) ?> (as of printing)</dd>
  <dt>Received by</dt><dd><?= e($p['received_by_name'] ?? 'Paystack — verified automatically') ?></dd>
</dl>
<p class="signature-line">Cashier: ______________________________</p>
