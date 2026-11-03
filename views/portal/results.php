<h1 class="portal-h1">Test results</h1>
<div class="alert alert-info"><?= icon('info') ?><div>Only results checked and released by the laboratory appear here. Your doctor will explain what they mean for you — please do not change any treatment based on a result alone.</div></div>
<section class="card">
  <?php if (!$orders): ?><p class="muted">You have no laboratory tests.</p><?php else: ?>
    <ul class="list">
      <?php foreach ($orders as $o): ?>
        <li><span><strong><?= e(fmt_datetime($o['created_at'], false)) ?></strong> · <span class="mono small"><?= e($o['ref']) ?></span><br>
          <span class="small muted"><?= (int) $o['verified'] ?> of <?= (int) $o['total'] ?> results ready</span></span>
          <?= (int) $o['verified'] > 0 ? '<a class="btn btn-ghost btn-sm" href="' . e(url('/portal/results/' . (int) $o['id'])) . '">View</a>' : '<span class="badge badge-muted">In progress</span>' ?></li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>
