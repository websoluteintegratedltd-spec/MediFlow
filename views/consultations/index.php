<div class="page-head">
  <div><h1>My consultations</h1><p>Unsigned drafts stay editable only by you. Complete them to sign the record.</p></div>
  <div role="group" aria-label="Filter" style="display:flex;gap:.3rem">
    <a class="btn btn-sm <?= $status === null ? 'btn-primary' : 'btn-ghost' ?>" href="<?= e(url('/consultations')) ?>">All</a>
    <a class="btn btn-sm <?= $status === 'draft' ? 'btn-primary' : 'btn-ghost' ?>" href="<?= e(url('/consultations', ['status' => 'draft'])) ?>">Drafts</a>
    <a class="btn btn-sm <?= $status === 'completed' ? 'btn-primary' : 'btn-ghost' ?>" href="<?= e(url('/consultations', ['status' => 'completed'])) ?>">Signed</a>
  </div>
</div>
<section class="card">
  <?php if (!$rows): ?>
    <div class="empty"><?= icon('stethoscope') ?><p>No consultations<?= $status ? ' in this list' : ' yet' ?>. Start one from a checked-in appointment or a patient's clinical record.</p></div>
  <?php else: ?>
    <div class="table-wrap"><table class="table">
      <thead><tr><th scope="col">Started</th><th scope="col">Ref</th><th scope="col">Patient</th><th scope="col">Presenting complaint</th><th scope="col">Status</th></tr></thead>
      <tbody>
        <?php foreach ($rows as $c): ?>
          <tr>
            <td style="white-space:nowrap"><?= e(fmt_datetime($c['started_at'])) ?></td>
            <td class="mono"><a href="<?= e(url('/consultations/' . (int) $c['id'])) ?>"><?= e($c['ref']) ?></a></td>
            <td><?= e($c['patient_last'] . ', ' . $c['patient_first']) ?> <span class="mono muted small"><?= e($c['patient_no']) ?></span></td>
            <td><?= e(mb_strimwidth((string) $c['presenting_complaint'], 0, 80, '…')) ?></td>
            <td><?= $c['status'] === 'draft' ? '<span class="badge badge-warn">Draft</span>' : '<span class="badge badge-ok">Signed</span>' ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
</section>
