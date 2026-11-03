<?php
$printing = ($_GET['print'] ?? '') === '1';
$periodless = in_array($key, ['outstanding', 'inventory'], true);
?>
<?php if ($printing && $result): ?>
  <?php MediFlow\Core\View::partial('print_header', ['title' => $pageTitle, 'ref' => $periodless ? 'As at ' . local_now()->format('Y-m-d') : "$from to $to", 'date' => now_utc()]); ?>
<?php else: ?>
  <div class="page-head">
    <div><h1>Reports</h1><p>You see only the reports your role allows. Exports are logged.</p></div>
  </div>
  <?php if (!$available): ?>
    <div class="card empty"><?= icon('chart') ?><p>No reports are available for your role.</p></div>
  <?php else: ?>
    <section class="card">
      <form class="filters" method="get" action="<?= e(url('/reports')) ?>" aria-label="Report options">
        <div class="field" style="flex:2 1 240px"><label for="rk">Report</label>
          <select class="input" id="rk" name="report" required><option value="">Choose a report…</option>
            <?php foreach ($available as $k => [$t]): ?><option value="<?= e($k) ?>" <?= $key === $k ? 'selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?>
          </select></div>
        <div class="field"><label for="rf">From</label><input class="input" type="date" id="rf" name="from" value="<?= e($from) ?>"></div>
        <div class="field"><label for="rt">To</label><input class="input" type="date" id="rt" name="to" value="<?= e($to) ?>"></div>
        <div><button class="btn btn-primary" type="submit"><?= icon('chart') ?> Run report</button></div>
      </form>
      <?php if (!$result): ?>
        <ul class="list">
          <?php foreach ($available as $k => [$t, $d]): ?>
            <li><span><a href="<?= e(url('/reports', ['report' => $k, 'from' => $from, 'to' => $to])) ?>"><strong><?= e($t) ?></strong></a><br><span class="small muted"><?= e($d) ?></span></span></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>
  <?php endif; ?>
<?php endif; ?>

<?php if ($result): ?>
  <section class="<?= $printing ? '' : 'card' ?>" style="margin-top:1rem">
    <?php if (!$printing): ?>
      <div class="card-head">
        <h2><?= e($pageTitle) ?> <span class="small muted"><?= $periodless ? '(current position)' : e("$from to $to") ?></span></h2>
        <div style="display:flex;gap:.4rem;flex-wrap:wrap">
          <a class="btn btn-ghost btn-sm" href="<?= e(url('/reports', ['report' => $key, 'from' => $from, 'to' => $to, 'print' => 1])) ?>" target="_blank" rel="noopener"><?= icon('file') ?> Print / PDF</a>
          <?php if (can('reports.export')): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('/reports/export', ['report' => $key, 'from' => $from, 'to' => $to])) ?>"><?= icon('download') ?> Excel / CSV</a><?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
    <?php if (!$result['rows']): ?>
      <div class="empty"><?= icon('chart') ?><p>No data for this period.</p></div>
    <?php else: ?>
      <div class="table-wrap"><table class="table">
        <thead><tr><?php foreach ($result['columns'] as $i => $c): ?><th scope="col" class="<?= in_array($i, $result['money'], true) ? 'num' : '' ?>"><?= e($c) ?></th><?php endforeach; ?></tr></thead>
        <tbody>
          <?php foreach ($result['rows'] as $row): ?>
            <tr><?php foreach ($row as $i => $v): ?><td class="<?= in_array($i, $result['money'], true) || is_int($v) ? 'num' : '' ?>"><?= in_array($i, $result['money'], true) ? e(money($v)) : e($v) ?></td><?php endforeach; ?></tr>
          <?php endforeach; ?>
        </tbody>
        <?php if ($result['totals']): ?>
          <tfoot><tr><?php foreach ($result['totals'] as $i => $v): ?><th scope="<?= $i === 0 ? 'row' : 'col' ?>" class="<?= $i ? 'num' : '' ?>"><?= in_array($i, $result['money'], true) && $v !== '' ? e(money($v)) : e($v) ?></th><?php endforeach; ?></tr></tfoot>
        <?php endif; ?>
      </table></div>
      <?php if ($printing): ?><p class="small muted">To save as PDF, choose “Save as PDF” in your browser's print dialog.</p><?php endif; ?>
    <?php endif; ?>
  </section>
<?php endif; ?>
