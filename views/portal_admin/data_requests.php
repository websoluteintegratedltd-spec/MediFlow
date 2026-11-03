<?php
use MediFlow\Portal\PortalService;
$badge = ['open' => 'badge-warn', 'in_progress' => 'badge-info', 'completed' => 'badge-ok', 'rejected' => 'badge-muted', 'withdrawn' => 'badge-muted'];
$today = local_now()->format('Y-m-d');
$tabs = ['' => 'Open', 'completed' => 'Completed', 'rejected' => 'Refused'];
?>
<div class="page-head">
  <div><h1>Information requests</h1><p>Requests from patients about their personal data (access, correction, deletion, portability, objection). The response deadline is a hospital setting (default <?= (int) setting('privacy.request_days', '30') ?> days) — confirm the applicable timeline with your Data Protection Officer.</p></div>
</div>
<section class="card">
  <nav role="group" aria-label="Status" style="display:flex;gap:.3rem;flex-wrap:wrap;margin-bottom:1rem">
    <?php foreach ($tabs as $k => $l): ?><a class="btn btn-sm <?= $status === $k ? 'btn-primary' : 'btn-ghost' ?>" href="<?= e(url('/privacy/requests', $k === '' ? [] : ['status' => $k])) ?>"><?= e($l) ?></a><?php endforeach; ?>
  </nav>
  <?php if (!$rows): ?>
    <div class="empty"><?= icon('shield') ?><p>No requests here.</p></div>
  <?php else: ?>
    <div class="table-wrap"><table class="table">
      <thead><tr><th scope="col">Ref</th><th scope="col">Patient</th><th scope="col">Type</th><th scope="col">Received</th><th scope="col">Due</th><th scope="col">Status</th></tr></thead>
      <tbody><?php foreach ($rows as $r): $late = in_array($r['status'], ['open', 'in_progress'], true) && $r['due_date'] < $today; ?>
        <tr>
          <td class="mono"><a href="<?= e(url('/privacy/requests/' . (int) $r['id'])) ?>"><?= e($r['ref']) ?></a></td>
          <td><?= e($r['last_name'] . ', ' . $r['first_name']) ?> <span class="mono muted small"><?= e($r['patient_no']) ?></span></td>
          <td><?= e(PortalService::REQUEST_TYPES[$r['type']]) ?><div class="small muted">via <?= e(str_replace('_', ' ', $r['channel'])) ?></div></td>
          <td class="small"><?= e(fmt_datetime($r['created_at'], false)) ?></td>
          <td><?= e($r['due_date']) ?><?= $late ? ' <span class="badge badge-err">Overdue</span>' : '' ?></td>
          <td><span class="badge <?= $badge[$r['status']] ?>"><?= e(str_replace('_', ' ', ucfirst($r['status']))) ?></span></td>
        </tr>
      <?php endforeach; ?></tbody>
    </table></div>
  <?php endif; ?>
</section>
