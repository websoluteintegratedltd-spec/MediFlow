<?php $pages = max(1, (int) ceil($total / $perPage)); ?>
<div class="page-head">
  <div><h1>Audit log</h1><p>Append-only, hash-chained record of security and administrative events.</p></div>
  <form method="post" action="<?= e(url('/audit/verify')) ?>">
    <?= csrf_field() ?>
    <button type="submit" class="btn btn-ghost" data-loading="Verifying…"><?= icon('shield') ?><span data-label>Verify integrity</span></button>
  </form>
</div>

<section class="card">
  <form class="filters" method="get" action="<?= e(url('/audit')) ?>" role="search" aria-label="Filter audit log">
    <div class="field">
      <label for="fa">Event</label>
      <select class="input" id="fa" name="action">
        <option value="">All events</option>
        <?php foreach ($actions as $a): ?><option value="<?= e($a) ?>" <?= $filters['action'] === $a ? 'selected' : '' ?>><?= e($a) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="field"><label for="fu">User</label><input class="input" id="fu" name="user" value="<?= e($filters['user']) ?>" placeholder="Name or email"></div>
    <div class="field"><label for="ff">From (UTC)</label><input class="input" type="date" id="ff" name="from" value="<?= e($filters['from']) ?>"></div>
    <div class="field"><label for="ft">To (UTC)</label><input class="input" type="date" id="ft" name="to" value="<?= e($filters['to']) ?>"></div>
    <div><button class="btn btn-primary" type="submit"><?= icon('search') ?> Filter</button></div>
  </form>

  <?php if (!$rows): ?>
    <div class="empty"><?= icon('log') ?><p>No audit entries match these filters.</p></div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <caption><?= number_format($total) ?> entries</caption>
        <thead><tr><th scope="col">#</th><th scope="col">When</th><th scope="col">User</th><th scope="col">Event</th><th scope="col">Subject</th><th scope="col">IP</th><th scope="col">Details</th></tr></thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td class="mono muted"><?= (int) $r['id'] ?></td>
              <td style="white-space:nowrap"><?= e(fmt_datetime($r['created_at'])) ?></td>
              <td><?= $r['email'] ? e($r['first_name'] . ' ' . $r['last_name']) . '<div class="muted small">' . e($r['email']) . '</div>' : '<span class="muted">—</span>' ?></td>
              <td><span class="badge <?= str_contains($r['action'], 'failed') || str_contains($r['action'], 'denied') || str_contains($r['action'], 'throttled') ? 'badge-err' : 'badge-info' ?>"><?= e($r['action']) ?></span></td>
              <td class="small"><?= e(trim(($r['entity_type'] ?? '') . ' ' . ($r['entity_id'] ?? '')) ?: '—') ?></td>
              <td class="mono"><?= e($r['ip']) ?></td>
              <td class="mono small" style="max-width:320px;overflow-wrap:anywhere"><?= e($r['meta'] ?? '') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <nav class="pagination" aria-label="Audit log pages">
      <span class="muted small">Page <?= (int) $page ?> of <?= $pages ?></span>
      <span style="display:flex;gap:.4rem">
        <?php if ($page > 1): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('/audit', array_filter($filters) + ['page' => $page - 1])) ?>">Previous</a><?php endif; ?>
        <?php if ($page < $pages): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('/audit', array_filter($filters) + ['page' => $page + 1])) ?>">Next</a><?php endif; ?>
      </span>
    </nav>
  <?php endif; ?>
</section>
