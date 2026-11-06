<?php use MediFlow\Billing\InsuranceService as IS; /** $c, $payments */
$left = (int) $c['amount_minor'] - (int) $c['paid_minor']; ?>
<div class="page-head">
  <div><h1>Claim <span class="mono"><?= e($c['ref']) ?></span></h1>
    <p><?= e($c['payer_name']) ?> · <?= e(IS::CLAIM_STATUS[$c['status']]) ?> · <?= e($c['last_name'] . ', ' . $c['first_name']) ?> <span class="mono"><?= e($c['patient_no']) ?></span></p></div>
  <a class="btn btn-ghost" href="<?= e(url('/insurance')) ?>">All claims</a>
</div>
<div class="grid grid-2">
  <section class="card">
    <h2>Details</h2>
    <dl class="kv">
      <dt>Invoice</dt><dd><a class="mono" href="<?= e(url('/billing/invoices/' . (int) $c['invoice_id'])) ?>"><?= e($c['invoice_no']) ?></a> (total <?= e(money($c['total_minor'])) ?>)</dd>
      <dt>Membership no.</dt><dd class="mono"><?= e($c['member_no'] ?? '—') ?></dd>
      <dt>Authorisation code</dt><dd><?= e($c['authorization_code'] ?: '—') ?></dd>
      <dt>Submitted</dt><dd><?= e(fmt_datetime($c['submitted_at'])) ?></dd>
      <dt>Amount</dt><dd><?= e(money($c['amount_minor'])) ?></dd>
      <dt>Paid by insurer</dt><dd><?= e(money($c['paid_minor'])) ?></dd>
      <?php if ($c['decision_note']): ?><dt>Note</dt><dd><?= e($c['decision_note']) ?></dd><?php endif; ?>
    </dl>
    <?php if ($payments): ?><h3 style="font-size:.95rem;margin-top:1rem">Payments received</h3>
      <ul class="list"><?php foreach ($payments as $p): ?><li><span class="mono"><?= e($p['receipt_no']) ?></span><span><?= e(money($p['amount_minor'])) ?> · <?= e(fmt_datetime($p['received_at'], false)) ?><?= $p['status'] === 'reversed' ? ' · reversed' : '' ?></span></li><?php endforeach; ?></ul>
    <?php endif; ?>
  </section>
  <section class="card">
    <?php if (in_array($c['status'], ['submitted', 'approved', 'partially_paid'], true)): ?>
      <h2>Record payment from <?= e($c['payer_name']) ?></h2>
      <form method="post" action="<?= e(url('/insurance/claims/' . (int) $c['id'] . '/pay')) ?>">
        <?= csrf_field() ?>
        <div class="form-grid">
          <div class="field"><label for="f-amt">Amount received</label><input class="input" id="f-amt" name="amount" inputmode="decimal" required value="<?= e(minor_to_input($left)) ?>"></div>
          <div class="field"><label for="f-ref">Transfer / cheque reference</label><input class="input" id="f-ref" name="reference" maxlength="60"></div>
        </div>
        <button class="btn btn-primary" type="submit">Record payment</button>
      </form>
    <?php endif; ?>
    <?php if (in_array($c['status'], ['submitted', 'approved'], true) && (int) $c['paid_minor'] === 0): ?>
      <h2 style="margin-top:1.25rem">Insurer's decision</h2>
      <form method="post" action="<?= e(url('/insurance/claims/' . (int) $c['id'] . '/decide')) ?>">
        <?= csrf_field() ?>
        <div class="form-grid">
          <div class="field"><label for="f-apamt">Approved amount (if less than claimed)</label><input class="input" id="f-apamt" name="approved_amount" inputmode="decimal" placeholder="<?= e(minor_to_input($c['amount_minor'])) ?>"></div>
          <div class="field"><label for="f-note">Note / reason</label><input class="input" id="f-note" name="note" maxlength="255"></div>
        </div>
        <div class="form-actions" style="justify-content:flex-start">
          <button class="btn btn-ghost" type="submit" name="decision" value="approve">Mark approved</button>
          <button class="btn btn-ghost" type="submit" name="decision" value="reject" data-confirm-click="Mark this claim rejected? The amount goes back to the patient's balance.">Mark rejected</button>
        </div>
      </form>
    <?php endif; ?>
    <?php if ($c['status'] === 'submitted' && (int) $c['paid_minor'] === 0): ?>
      <details style="margin-top:1rem"><summary class="small">Claimed by mistake?</summary>
        <form method="post" action="<?= e(url('/insurance/claims/' . (int) $c['id'] . '/cancel')) ?>" class="filters" style="margin-top:.5rem"><?= csrf_field() ?>
          <div class="field"><label for="f-cr">Reason</label><input class="input" id="f-cr" name="reason" maxlength="255" required></div><div><button class="btn btn-ghost btn-sm" type="submit">Cancel claim</button></div></form>
      </details>
    <?php endif; ?>
    <?php if (in_array($c['status'], ['paid', 'rejected', 'cancelled'], true)): ?><p class="muted">This claim is closed.</p><?php endif; ?>
  </section>
</div>
