<h1 class="portal-h1">Notifications</h1>
<section class="card">
  <?php if (!$rows): ?><p class="muted">No notifications.</p><?php else: ?>
    <ul class="list">
      <?php foreach ($rows as $n): ?>
        <li><span><?= $n['read_at'] ? '' : '<span class="badge badge-info">New</span> ' ?><?= $n['link'] ? '<a href="' . e(url($n['link'])) . '">' . e($n['title']) . '</a>' : '<strong>' . e($n['title']) . '</strong>' ?><?= $n['body'] ? '<br><span class="small muted">' . e($n['body']) . '</span>' : '' ?></span>
          <span class="small muted"><?= e(fmt_datetime($n['created_at'])) ?></span></li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>
