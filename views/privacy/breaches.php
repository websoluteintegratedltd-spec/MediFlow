<?php /** $rows */
$hours = max(1, (int) setting('privacy.breach_notify_hours', '72'));
$risk = ['unknown' => 'badge-muted', 'low' => 'badge-info', 'medium' => 'badge-warn', 'high' => 'badge-err'];
?>
<div class="page-head">
  <div><h1>Data breach register</h1><p>Every suspected personal-data incident is recorded here, including ones that turn out not to need notification.</p></div>
  <a class="btn btn-ghost" href="<?= e(url('/privacy')) ?>">Data protection</a>
</div>
<div class="alert alert-warning" role="note"><?= icon('alert') ?><div>The notification countdown uses <strong><?= $hours ?> hours</strong> from discovery (set in Data protection settings). Confirm the legal deadline and the regulator's reporting process with your DPO.</div></div>

<?php if (!$rows): ?>
  <div class="card empty"><?= icon('shield') ?><p>No incidents recorded.</p></div>
<?php else: ?>
  <div class="table-wrap">
    <table class="table">
      <caption class="sr-only">Incidents</caption>
      <thead><tr><th scope="col">Ref</th><th scope="col">Incident</th><th scope="col">Discovered</th><th scope="col">Risk</th><th scope="col">Status</th><th scope="col">Regulator notification</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $b):
          $deadline = strtotime($b['discovered_at'] . ' UTC') + $hours * 3600;
          $left = $deadline - time(); ?>
        <tr>
          <td class="mono"><a href="<?= e(url('/privacy/breaches/' . (int) $b['id'])) ?>"><?= e($b['ref']) ?></a></td>
          <td><?= e($b['title']) ?></td>
          <td><?= e(fmt_datetime($b['discovered_at'])) ?></td>
          <td><span class="badge <?= $risk[$b['risk']] ?>"><?= e(ucfirst($b['risk'])) ?></span></td>
          <td><?= e(ucfirst($b['status'])) ?></td>
          <td><?php if ($b['authority_notified_at']): ?>Notified <?= e(fmt_datetime($b['authority_notified_at'], false)) ?>
            <?php elseif ($b['status'] === 'closed'): ?><span class="muted">Not notified</span>
            <?php elseif ($left > 0): ?>Due in <?= (int) floor($left / 3600) ?>h <?= (int) floor(($left % 3600) / 60) ?>m
            <?php else: ?><span class="deadline-over">Deadline passed <?= e(fmt_datetime(gmdate('Y-m-d H:i:s', $deadline))) ?></span><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>

<section class="card" style="margin-top:1rem">
  <h2>Record a new incident</h2>
  <?php MediFlow\Core\View::partial('incident_form'); ?>
</section>
