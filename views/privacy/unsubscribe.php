<?php /** $done, $id, $sig */ ?>
<article class="card" style="max-width:560px;margin:0 auto">
  <h1>Unsubscribe from health promotions</h1>
  <?php if ($done): ?>
    <div class="alert alert-success" role="status"><?= icon('check') ?><div>You have been unsubscribed. You will no longer receive promotional messages from <?= e(hospital_name()) ?>. Messages about your own appointments and results are not affected.</div></div>
  <?php else: ?>
    <p>Confirm that you no longer want to receive health promotions and hospital news from <?= e(hospital_name()) ?>. This does not affect your care or messages about your own appointments and results.</p>
    <form method="post" action="<?= e(url('/unsubscribe/' . (int) $id . '/' . $sig)) ?>">
      <?= csrf_field() ?>
      <button class="btn btn-primary" type="submit">Unsubscribe</button>
    </form>
  <?php endif; ?>
</article>
