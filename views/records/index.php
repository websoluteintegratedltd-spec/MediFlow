<?php use MediFlow\Core\View; /** $f, $result, $page, $types, $counts */
$tabs = ['active' => 'Filed records', 'draft' => 'My drafts'] + (can('records.manage') ? ['deleted' => 'Trash'] : []);
$q = static fn (array $over) => array_filter(array_merge(['status' => $f['status'] === 'active' ? null : $f['status'], 'type' => $f['type'] ?: null, 'q' => $f['q'] ?: null, 'from' => $f['from'] ?: null, 'to' => $f['to'] ?: null], $over), static fn ($v) => $v !== null && $v !== ''); ?>
<div class="page-head">
  <div><h1>Records</h1><p>Every record the hospital keeps — case-note files, births, deaths, consents, incoming referrals, medico-legal, correspondence and more.</p></div>
  <div style="display:flex;gap:.5rem;flex-wrap:wrap">
    <a class="btn btn-ghost" href="<?= e(url('/records/export', $q([]))) ?>"><?= icon('download') ?> Export (CSV)</a>
    <?php if (can('records.manage')): ?>
      <a class="btn btn-ghost" href="<?= e(url('/records/types')) ?>"><?= icon('settings') ?> Record types</a>
      <a class="btn btn-primary" href="<?= e(url('/records/new')) ?>"><?= icon('plus') ?> New record</a>
    <?php endif; ?>
  </div>
</div>

<?php if (can('records.manage')): ?>
  <section class="card offline-drafts" data-offline-drafts hidden aria-labelledby="h-local" style="margin-bottom:1rem">
    <div class="card-head"><h2 id="h-local"><?= icon('file') ?> Saved on this device</h2><span class="net-status" data-net-status></span></div>
    <p class="small muted">Records saved while offline. They upload automatically when the connection returns.</p>
    <ul class="list" data-offline-list></ul>
    <div class="form-actions" style="justify-content:flex-start"><button class="btn btn-ghost btn-sm" type="button" data-offline-sync><?= icon('refresh') ?> Upload now</button></div>
  </section>
<?php endif; ?>

<nav class="tabs" aria-label="Record lists">
  <?php foreach ($tabs as $k => $label): ?>
    <a href="<?= e(url('/records', $k === 'active' ? [] : ['status' => $k])) ?>" <?= $f['status'] === $k ? 'aria-current="page"' : '' ?>><?= e($label) ?> <span class="badge badge-muted"><?= (int) $counts[$k] ?></span></a>
  <?php endforeach; ?>
</nav>

<form class="filters card" method="get" action="<?= e(url('/records')) ?>" role="search" aria-label="Search records" style="margin:1rem 0">
  <?php if ($f['status'] !== 'active'): ?><input type="hidden" name="status" value="<?= e($f['status']) ?>"><?php endif; ?>
  <div class="field" style="flex:2 1 220px"><label for="rq">Search</label><input class="input" id="rq" name="q" value="<?= e($f['q']) ?>" placeholder="Title, REC number, external ref, patient name or number"></div>
  <div class="field"><label for="rt">Type</label><select class="input" id="rt" name="type"><option value="">All types</option><?php foreach ($types as $t): ?><option value="<?= (int) $t['id'] ?>" <?= $f['type'] === (int) $t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option><?php endforeach; ?></select></div>
  <div class="field"><label for="rf">From</label><input class="input" type="date" id="rf" name="from" value="<?= e($f['from']) ?>"></div>
  <div class="field"><label for="rto">To</label><input class="input" type="date" id="rto" name="to" value="<?= e($f['to']) ?>"></div>
  <div><button class="btn btn-ghost" type="submit">Search</button></div>
</form>

<?php if (!$result['rows']): ?>
  <div class="card empty"><?= icon('file') ?><p><?= $f['status'] === 'draft' ? 'You have no drafts on the server.' : ($f['status'] === 'deleted' ? 'The trash is empty.' : 'No records match.') ?></p></div>
<?php else: ?>
  <div class="table-wrap"><table class="table">
    <caption class="sr-only"><?= e($tabs[$f['status']]) ?></caption>
    <thead><tr><th scope="col">Reference</th><th scope="col">Type</th><th scope="col">Title</th><th scope="col">Patient</th><th scope="col">Date</th><th scope="col" class="num">Files</th><th scope="col">Updated</th></tr></thead>
    <tbody>
    <?php foreach ($result['rows'] as $r): ?>
      <tr>
        <td class="mono"><a href="<?= e(url('/records/' . (int) $r['id'])) ?>"><?= e($r['ref']) ?></a><?= $r['confidentiality'] === 'restricted' ? ' <span class="badge badge-warn">Restricted</span>' : '' ?></td>
        <td class="small"><?= e($r['type_name']) ?></td>
        <td><?= e($r['title']) ?><?= $r['reference_no'] ? '<br><span class="small muted">Ref ' . e($r['reference_no']) . '</span>' : '' ?></td>
        <td><?= $r['patient_no'] ? e($r['last_name'] . ', ' . $r['first_name']) . ' <span class="small muted mono">' . e($r['patient_no']) . '</span>' : '<span class="muted">—</span>' ?></td>
        <td class="small"><?= e($r['record_date'] ?: '—') ?></td>
        <td class="num"><?= (int) $r['file_count'] ?></td>
        <td class="small"><?= e(fmt_datetime($r['updated_at'])) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php View::partial('pagination', ['page' => $page, 'total' => $result['total'], 'perPage' => $result['per_page'], 'path' => '/records', 'query' => $q([])]); ?>
<?php endif; ?>
