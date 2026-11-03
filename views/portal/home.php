<h1 class="portal-h1">Hello, <?= e($me['first_name']) ?></h1>
<p class="muted">Patient number <span class="mono"><?= e($me['patient_no']) ?></span></p>

<div class="portal-tiles">
  <a class="card portal-tile" href="<?= e(url('/portal/appointments')) ?>">
    <?= icon('calendar') ?><div><strong>Next appointment</strong>
      <span><?= $upcoming ? e(utc_to_local($upcoming[0]['starts_at'])->format('D j M, H:i')) . ' · Dr ' . e($upcoming[0]['doctor_last']) : 'None booked' ?></span></div></a>
  <a class="card portal-tile" href="<?= e(url('/portal/bills')) ?>">
    <?= icon('billing') ?><div><strong>Balance to pay</strong><span><?= e(money($balance)) ?></span></div></a>
  <a class="card portal-tile" href="<?= e(url('/portal/results')) ?>">
    <?= icon('flask') ?><div><strong>Test results</strong><span><?= $results ? count($results) . ' with released results' : 'No results yet' ?></span></div></a>
</div>

<section class="card" style="margin-top:1rem">
  <div class="card-head"><h2>Recent updates</h2><a class="btn btn-ghost btn-sm" href="<?= e(url('/portal/notifications')) ?>">All</a></div>
  <?php if (!$notifications): ?><p class="muted">Nothing new.</p><?php else: ?>
    <ul class="list">
      <?php foreach ($notifications as $n): ?>
        <li><span><?= $n['read_at'] ? '' : '<span class="badge badge-info">New</span> ' ?><?= $n['link'] ? '<a href="' . e(url($n['link'])) . '">' . e($n['title']) . '</a>' : e($n['title']) ?><?= $n['body'] ? '<br><span class="small muted">' . e($n['body']) . '</span>' : '' ?></span>
          <span class="small muted"><?= e(fmt_datetime($n['created_at'], false)) ?></span></li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>

<section class="card" style="margin-top:1rem">
  <h2>Need something?</h2>
  <div style="display:flex;gap:.5rem;flex-wrap:wrap">
    <a class="btn btn-primary" href="<?= e(url('/portal/appointments#request')) ?>"><?= icon('calendar') ?> Request an appointment</a>
    <a class="btn btn-ghost" href="<?= e(url('/portal/requests')) ?>"><?= icon('shield') ?> Ask about my information</a>
  </div>
</section>
