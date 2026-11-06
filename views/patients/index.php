<?php
use MediFlow\Services\PatientService;
$statusBadge = ['active' => 'badge-ok', 'deceased' => 'badge-muted', 'archived' => 'badge-warn'];
?>
<div class="page-head">
  <div><h1>Patients</h1><p>Search by patient number, name or phone.</p></div>
  <?php if (can('patients.create')): ?><a class="btn btn-primary" href="<?= e(url('/patients/new')) ?>"><?= icon('plus') ?> Register patient</a><?php endif; ?>
</div>
<section class="card">
  <form class="filters" method="get" action="<?= e(url('/patients')) ?>" role="search" aria-label="Search patients">
    <div class="field" style="flex:3 1 260px"><label for="pq">Search</label><input class="input" id="pq" name="q" value="<?= e($q) ?>" placeholder="e.g. MF-000012, Adaeze Obi, 0803…" autofocus></div>
    <div class="field"><label for="ps">Status</label>
      <select class="input" id="ps" name="status"><option value="">Active &amp; deceased</option>
        <?php foreach (PatientService::STATUS as $v => $l): ?><option value="<?= e($v) ?>" <?= $status === $v ? 'selected' : '' ?>><?= e($l) ?> only</option><?php endforeach; ?>
        <option value="online_unverified" <?= $status === 'online_unverified' ? 'selected' : '' ?>>Online sign-ups awaiting ID check</option>
      </select></div>
    <div><button class="btn btn-primary" type="submit"><?= icon('search') ?> Search</button></div>
  </form>

  <?php if (!$rows): ?>
    <div class="empty"><?= icon('patients') ?>
      <p><?= $q !== '' ? 'No patients match “' . e($q) . '”.' : 'No patients registered yet.' ?></p>
      <?php if (can('patients.create')): ?><a class="btn btn-primary" href="<?= e(url('/patients/new')) ?>"><?= icon('plus') ?> Register patient</a><?php endif; ?>
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th scope="col">Patient no.</th><th scope="col">Name</th><th scope="col">Sex</th><th scope="col">Age</th><th scope="col">Phone</th><th scope="col">Last visit</th><th scope="col">Status</th></tr></thead>
        <tbody>
          <?php foreach ($rows as $p): $age = age_from_dob($p['date_of_birth']); ?>
            <tr>
              <td class="mono"><a href="<?= e(url('/patients/' . (int) $p['id'])) ?>"><?= e($p['patient_no']) ?></a></td>
              <td><a href="<?= e(url('/patients/' . (int) $p['id'])) ?>"><strong><?= e($p['last_name']) ?></strong>, <?= e(trim($p['first_name'] . ' ' . ($p['middle_name'] ?? ''))) ?></a></td>
              <td><?= e(PatientService::SEX[$p['sex']] ?? '') ?></td>
              <td><?= $age === null ? '—' : ($p['dob_estimated'] ? '~' : '') . $age ?></td>
              <td><?= e($p['phone'] ?? '—') ?></td>
              <td class="small"><?= e(fmt_datetime($p['last_visit'], false)) ?></td>
              <td><span class="badge <?= $statusBadge[$p['status']] ?>"><?= e(PatientService::STATUS[$p['status']]) ?></span></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php MediFlow\Core\View::partial('pagination', ['path' => '/patients', 'query' => ['q' => $q, 'status' => $status], 'page' => $page, 'total' => $total, 'perPage' => $perPage, 'label' => 'Patient pages']); ?>
  <?php endif; ?>
</section>
