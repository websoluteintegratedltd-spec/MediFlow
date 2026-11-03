<?php
use MediFlow\Clinical\LabService;
$statusBadge = ['requested' => 'badge-info', 'collected' => 'badge-info', 'in_progress' => 'badge-warn', 'completed' => 'badge-ok', 'cancelled' => 'badge-muted'];
$prioBadge = ['routine' => 'badge-muted', 'urgent' => 'badge-warn', 'stat' => 'badge-err'];
$tabs = ['open' => 'Open', 'awaiting_verification' => 'Awaiting verification', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];
?>
<div class="page-head">
  <div><h1>Laboratory worklist</h1><p><?= (int) $counts['pending'] ?> open request<?= $counts['pending'] === 1 ? '' : 's' ?> · <?= (int) $counts['urgent'] ?> urgent/STAT · <?= (int) $counts['awaiting'] ?> result<?= $counts['awaiting'] === 1 ? '' : 's' ?> awaiting verification</p></div>
  <?php if (can('lab.catalogue')): ?><a class="btn btn-ghost" href="<?= e(url('/lab/tests')) ?>"><?= icon('flask') ?> Test catalogue</a><?php endif; ?>
</div>
<section class="card">
  <nav role="group" aria-label="Worklist view" style="display:flex;gap:.3rem;flex-wrap:wrap;margin-bottom:1rem">
    <?php foreach ($tabs as $k => $l): ?>
      <a class="btn btn-sm <?= $filters['status'] === $k ? 'btn-primary' : 'btn-ghost' ?>" href="<?= e(url('/lab', ['status' => $k])) ?>" <?= $filters['status'] === $k ? 'aria-current="true"' : '' ?>><?= e($l) ?></a>
    <?php endforeach; ?>
  </nav>
  <form class="filters" method="get" action="<?= e(url('/lab')) ?>" role="search" aria-label="Filter worklist">
    <input type="hidden" name="status" value="<?= e($filters['status']) ?>">
    <div class="field"><label for="lq">Search</label><input class="input" id="lq" name="q" value="<?= e($filters['q']) ?>" placeholder="LAB-…, patient no. or name"></div>
    <div class="field"><label for="lp">Priority</label><select class="input" id="lp" name="priority"><option value="">Any</option>
      <?php foreach (LabService::PRIORITIES as $k => $l): ?><option value="<?= e($k) ?>" <?= $filters['priority'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div><button class="btn btn-primary" type="submit"><?= icon('search') ?> Filter</button></div>
  </form>
  <?php if (!$rows): ?>
    <div class="empty"><?= icon('flask') ?><p>No requests in this view.</p></div>
  <?php else: ?>
    <div class="table-wrap"><table class="table">
      <thead><tr><th scope="col">Requested</th><th scope="col">Ref</th><th scope="col">Patient</th><th scope="col">Tests</th><th scope="col">Priority</th><th scope="col">Status</th><th scope="col">By</th></tr></thead>
      <tbody>
        <?php foreach ($rows as $o): ?>
          <tr>
            <td style="white-space:nowrap"><?= e(fmt_datetime($o['created_at'])) ?></td>
            <td class="mono"><a href="<?= e(url('/lab/orders/' . (int) $o['id'])) ?>"><?= e($o['ref']) ?></a></td>
            <td><?= e($o['patient_last'] . ', ' . $o['patient_first']) ?><div class="mono muted small"><?= e($o['patient_no']) ?></div></td>
            <td class="small"><?= e($o['test_names']) ?></td>
            <td><span class="badge <?= $prioBadge[$o['priority']] ?>"><?= e(LabService::PRIORITIES[$o['priority']]) ?></span></td>
            <td><span class="badge <?= $statusBadge[$o['status']] ?>"><?= e(ucfirst(str_replace('_', ' ', $o['status']))) ?></span>
              <div class="small muted"><?= (int) $o['verified_count'] ?>/<?= (int) $o['test_count'] ?> verified<?= $o['awaiting_count'] ? ' · ' . (int) $o['awaiting_count'] . ' to verify' : '' ?></div></td>
            <td class="small">Dr <?= e($o['requester_last']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php MediFlow\Core\View::partial('pagination', ['path' => '/lab', 'query' => $filters, 'page' => $page, 'total' => $total, 'perPage' => $perPage, 'label' => 'Worklist pages']); ?>
  <?php endif; ?>
</section>
