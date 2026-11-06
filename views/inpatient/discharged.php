<?php use MediFlow\Inpatient\InpatientService; /** $rows, $from, $to */ ?>
<div class="page-head">
  <div><h1>Discharges</h1><p><?= count($rows) ?> discharge<?= count($rows) === 1 ? '' : 's' ?> between <?= e($from) ?> and <?= e($to) ?></p></div>
  <a class="btn btn-ghost" href="<?= e(url('/inpatients')) ?>">Ward board</a>
</div>
<form class="filters" method="get" action="<?= e(url('/inpatients/discharged')) ?>">
  <div class="field"><label for="f-from">From</label><input class="input" type="date" id="f-from" name="from" value="<?= e($from) ?>"></div>
  <div class="field"><label for="f-to">To</label><input class="input" type="date" id="f-to" name="to" value="<?= e($to) ?>"></div>
  <div><button class="btn btn-ghost" type="submit">Show</button></div>
</form>
<?php if (!$rows): ?><div class="card empty"><?= icon('bed') ?><p>No discharges in this period.</p></div><?php else: ?>
  <div class="table-wrap"><table class="table"><caption class="sr-only">Discharges</caption>
    <thead><tr><th scope="col">Admission</th><th scope="col">Patient</th><th scope="col">Ward</th><th scope="col">Admitted</th><th scope="col">Discharged</th><th scope="col">Outcome</th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?><tr>
      <td class="mono"><a href="<?= e(url('/inpatients/' . (int) $r['id'])) ?>"><?= e($r['ref']) ?></a></td>
      <td><?= e($r['last_name'] . ', ' . $r['first_name']) ?> <span class="small muted mono"><?= e($r['patient_no']) ?></span></td>
      <td><?= e($r['ward_name']) ?></td><td class="small"><?= e(fmt_datetime($r['admitted_at'])) ?></td><td class="small"><?= e(fmt_datetime($r['discharged_at'])) ?></td>
      <td><?= e(InpatientService::DISCHARGE_TYPES[$r['discharge_type']] ?? '') ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
<?php endif; ?>
