<?php
/** Treatment plans. Vars: $plans, $patientId, $canWrite */
$badge = ['active' => 'badge-info', 'completed' => 'badge-ok', 'cancelled' => 'badge-muted'];
$fmt = static fn (?string $d) => $d ? (new DateTimeImmutable($d))->format((string) setting('locale.date_format', 'd M Y')) : '—';
?>
<?php if (!$plans): ?>
  <p class="muted">No treatment plans.</p>
<?php else: ?>
  <?php foreach ($plans as $t): ?>
    <article class="plan <?= $t['status'] !== 'active' ? 'is-done' : '' ?>">
      <header style="display:flex;justify-content:space-between;gap:.5rem;flex-wrap:wrap">
        <h3 style="margin:0"><?= e($t['title']) ?> <span class="badge <?= $badge[$t['status']] ?>"><?= e(ucfirst($t['status'])) ?></span></h3>
        <span class="small muted">From <?= e($fmt($t['start_date'])) ?><?= $t['review_date'] ? ' · review ' . e($fmt($t['review_date'])) : '' ?> · <?= e($t['created_by_name']) ?></span>
      </header>
      <?php if ($t['goals']): ?><p class="small"><strong>Goals:</strong> <?= nl2br(e($t['goals'])) ?></p><?php endif; ?>
      <p class="small"><strong>Planned care:</strong> <?= nl2br(e($t['interventions'])) ?></p>
      <?php if ($t['status_reason']): ?><p class="small muted"><?= e($t['status_reason']) ?></p><?php endif; ?>
      <?php if ($t['status'] === 'active' && $canWrite): MediFlow\Core\View::partial('entry_status', ['patientId' => $patientId, 'kind' => 'plan', 'entryId' => $t['id'], 'options' => ['completed' => 'Completed', 'cancelled' => 'Cancelled'], 'label' => 'Close plan']); endif; ?>
    </article>
  <?php endforeach; ?>
<?php endif; ?>
