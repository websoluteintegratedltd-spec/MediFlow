<?php
use MediFlow\Billing\BillingService as BS;
$badge = ['draft' => 'badge-muted', 'issued' => 'badge-warn', 'partially_paid' => 'badge-info', 'paid' => 'badge-ok', 'cancelled' => 'badge-muted'];
$tabs = ['' => 'All', 'outstanding' => 'Outstanding', 'draft' => 'Drafts', 'paid' => 'Paid', 'cancelled' => 'Cancelled'];
$todayTotal = array_sum(array_map('intval', $todayByMethod));
?>
<div class="page-head">
  <div><h1>Billing</h1><p>Invoices, payments and balances.</p></div>
  <div style="display:flex;gap:.5rem;flex-wrap:wrap">
    <?php if (can('billing.manage')): ?><a class="btn btn-ghost" href="<?= e(url('/billing/services')) ?>">Price list</a><?php endif; ?>
    <?php if (can('reports.view')): ?><a class="btn btn-ghost" href="<?= e(url('/reports', ['report' => 'revenue'])) ?>"><?= icon('chart') ?> Revenue report</a><?php endif; ?>
  </div>
</div>

<div class="grid grid-4">
  <div class="card stat"><span class="stat-icon teal"><?= icon('billing') ?></span><div><div class="stat-value"><?= e(money($todayTotal)) ?></div><div class="stat-label">Collected today</div></div></div>
  <a class="card stat" href="<?= e(url('/billing', ['status' => 'outstanding'])) ?>" style="color:inherit;text-decoration:none"><span class="stat-icon rose"><?= icon('alert') ?></span><div><div class="stat-value"><?= e(money($counts['outstanding_minor'])) ?></div><div class="stat-label"><?= (int) $counts['outstanding_count'] ?> outstanding invoice<?= $counts['outstanding_count'] === 1 ? '' : 's' ?></div></div></a>
  <div class="card stat"><span class="stat-icon violet"><?= icon('shield') ?></span><div><div class="stat-value"><?= (int) $counts['pending_discounts'] ?></div><div class="stat-label">Discounts awaiting approval</div></div></div>
</div>
<?php if ($todayByMethod): ?>
  <p class="small muted" style="margin-top:.5rem">Today by method: <?= e(implode(' · ', array_map(static fn ($m, $v) => (BS::METHODS[$m] ?? $m) . ' ' . money($v), array_keys($todayByMethod), $todayByMethod))) ?></p>
<?php endif; ?>

<section class="card" style="margin-top:1rem">
  <nav role="group" aria-label="Invoice status" style="display:flex;gap:.3rem;flex-wrap:wrap;margin-bottom:1rem">
    <?php foreach ($tabs as $k => $l): ?><a class="btn btn-sm <?= $filters['status'] === $k ? 'btn-primary' : 'btn-ghost' ?>" href="<?= e(url('/billing', $k === '' ? [] : ['status' => $k])) ?>"><?= e($l) ?></a><?php endforeach; ?>
  </nav>
  <form class="filters" method="get" action="<?= e(url('/billing')) ?>" role="search" aria-label="Search invoices">
    <input type="hidden" name="status" value="<?= e($filters['status']) ?>">
    <div class="field"><label for="bq">Search</label><input class="input" id="bq" name="q" value="<?= e($filters['q']) ?>" placeholder="INV-…, patient no. or name"></div>
    <div><button class="btn btn-primary" type="submit"><?= icon('search') ?> Search</button></div>
  </form>
  <?php if (!$rows): ?>
    <div class="empty"><?= icon('billing') ?><p>No invoices here. Charges for consultations, lab tests and dispensed medicines appear automatically on the patient's draft invoice once prices are set; you can also open a bill from the patient's profile.</p></div>
  <?php else: ?>
    <div class="table-wrap"><table class="table">
      <thead><tr><th scope="col">Invoice</th><th scope="col">Patient</th><th scope="col">Date</th><th scope="col" class="num">Total</th><th scope="col" class="num">Paid</th><th scope="col" class="num">Balance</th><th scope="col">Status</th></tr></thead>
      <tbody>
        <?php foreach ($rows as $i): ?>
          <tr>
            <td class="mono"><a href="<?= e(url('/billing/invoices/' . (int) $i['id'])) ?>"><?= e($i['invoice_no']) ?></a></td>
            <td><?= e($i['patient_last'] . ', ' . $i['patient_first']) ?><div class="mono muted small"><?= e($i['patient_no']) ?></div></td>
            <td class="small"><?= e(fmt_datetime($i['issued_at'] ?? $i['created_at'], false)) ?></td>
            <td class="num"><?= e(money($i['total_minor'])) ?></td>
            <td class="num"><?= e(money($i['paid_minor'])) ?></td>
            <td class="num"><strong><?= e(money($i['status'] === 'cancelled' ? 0 : $i['balance_minor'])) ?></strong></td>
            <td><span class="badge <?= $badge[$i['status']] ?>"><?= e(BS::STATUS[$i['status']]) ?></span></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php MediFlow\Core\View::partial('pagination', ['path' => '/billing', 'query' => $filters, 'page' => $page, 'total' => $total, 'perPage' => $perPage, 'label' => 'Invoice pages']); ?>
  <?php endif; ?>
</section>
