<?php $tabs = ['' => 'All', 'low' => 'Low stock', 'expiring' => 'Expiring soon', 'blocked' => 'Expired / recalled']; ?>
<div class="page-head">
  <div><h1>Medicines &amp; stock</h1><p>“In date” counts only usable stock: available batches that have not expired. Expiry warning window ends <?= e($soon) ?>.</p></div>
  <?php if (can('inventory.manage')): ?>
    <div style="display:flex;gap:.5rem;flex-wrap:wrap">
      <a class="btn btn-ghost" href="<?= e(url('/pharmacy/suppliers')) ?>">Suppliers</a>
      <a class="btn btn-ghost" href="<?= e(url('/pharmacy/medicines/new')) ?>"><?= icon('plus') ?> New medicine</a>
      <a class="btn btn-primary" href="<?= e(url('/pharmacy/receive')) ?>">Receive stock</a>
    </div>
  <?php endif; ?>
</div>
<section class="card">
  <nav role="group" aria-label="Stock filter" style="display:flex;gap:.3rem;flex-wrap:wrap;margin-bottom:1rem">
    <?php foreach ($tabs as $k => $l): ?><a class="btn btn-sm <?= $filter === $k ? 'btn-primary' : 'btn-ghost' ?>" href="<?= e(url('/pharmacy/stock', $k === '' ? [] : ['filter' => $k])) ?>"><?= e($l) ?></a><?php endforeach; ?>
  </nav>
  <form class="filters" method="get" action="<?= e(url('/pharmacy/stock')) ?>" role="search" aria-label="Search medicines">
    <input type="hidden" name="filter" value="<?= e($filter) ?>">
    <div class="field"><label for="sq">Search</label><input class="input" id="sq" name="q" value="<?= e($q) ?>" placeholder="Name or code"></div>
    <div><button class="btn btn-primary" type="submit"><?= icon('search') ?> Search</button></div>
  </form>
  <?php if (!$rows): ?>
    <div class="empty"><?= icon('pill') ?><p><?= $filter === '' && $q === '' ? 'No medicines in the catalogue yet.' : 'Nothing matches.' ?></p></div>
  <?php else: ?>
    <div class="table-wrap"><table class="table">
      <thead><tr><th scope="col">Code</th><th scope="col">Medicine</th><th scope="col" class="num">In date</th><th scope="col" class="num">Re-order at</th><th scope="col" class="num">Expiring soon</th><th scope="col" class="num">Blocked</th><th scope="col" class="num">Price</th></tr></thead>
      <tbody>
        <?php foreach ($rows as $m): $low = $m['is_active'] && (int) $m['usable'] <= (int) $m['reorder_level']; ?>
          <tr>
            <td class="mono"><?= e($m['code']) ?></td>
            <td><a href="<?= e(url('/pharmacy/medicines/' . (int) $m['id'])) ?>"><strong><?= e($m['generic_name']) ?></strong> <?= e($m['strength'] ?? '') ?></a> <span class="small muted"><?= e($m['dosage_form'] ?? '') ?><?= $m['brand_name'] ? ' · ' . e($m['brand_name']) : '' ?></span><?= $m['is_active'] ? '' : ' <span class="badge badge-muted">Inactive</span>' ?></td>
            <td class="num"><?= (int) $m['usable'] ?> <span class="small muted"><?= e($m['unit']) ?></span><?= $low ? ' <span class="badge badge-err">Low</span>' : '' ?></td>
            <td class="num"><?= (int) $m['reorder_level'] ?></td>
            <td class="num"><?= (int) $m['expiring_soon'] ? '<span class="badge badge-warn">' . (int) $m['expiring_soon'] . '</span>' : '—' ?></td>
            <td class="num"><?= (int) $m['blocked'] ? '<span class="badge badge-err">' . (int) $m['blocked'] . '</span>' : '—' ?></td>
            <td class="num"><?= e(money($m['price_minor'])) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
</section>
