<?php $label = ['issued' => ['badge-warn', 'To pay'], 'partially_paid' => ['badge-info', 'Part-paid'], 'paid' => ['badge-ok', 'Paid']]; ?>
<h1 class="portal-h1">Bills &amp; payments</h1>
<section class="card">
  <p>Total to pay: <strong style="font-size:1.25rem"><?= e(money($balance)) ?></strong></p>
  <?php if (!$rows): ?><p class="muted">No bills yet.</p><?php else: ?>
    <ul class="list">
      <?php foreach ($rows as $i): [$cls, $lbl] = $label[$i['status']]; ?>
        <li><span><a class="mono" href="<?= e(url('/portal/bills/' . (int) $i['id'])) ?>"><?= e($i['invoice_no']) ?></a> · <?= e(fmt_datetime($i['issued_at'], false)) ?><br>
          <span class="small">Total <?= e(money($i['total_minor'])) ?> · balance <strong><?= e(money($i['balance_minor'])) ?></strong></span></span>
          <span class="badge <?= $cls ?>"><?= e($lbl) ?></span></li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>
