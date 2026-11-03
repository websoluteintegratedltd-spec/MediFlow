<?php
/** Signed clinical notes (immutable). Vars: $notes, $patientId */
use MediFlow\Clinical\ClinicalService;
?>
<?php if (!$notes): ?>
  <p class="muted">No notes.</p>
<?php else: ?>
  <?php foreach ($notes as $n): $err = $n['status'] === 'entered_in_error'; ?>
    <article class="note <?= $err ? 'is-error' : '' ?>">
      <header class="small muted">
        <strong><?= e(ClinicalService::NOTE_TYPES[$n['note_type']] ?? $n['note_type']) ?></strong> · <?= e($n['author_name']) ?> (<?= e($n['author_role']) ?>) · <?= e(fmt_datetime($n['created_at'])) ?>
        <?= $err ? ' · <span class="badge badge-muted">Entered in error</span> ' . e($n['status_reason']) : '' ?>
      </header>
      <div class="note-body"><?= nl2br(e($n['body'])) ?></div>
      <?php if (!$err && ((int) $n['author_id'] === \MediFlow\Auth\Auth::id() || can('clinical.amend'))): ?>
        <?php MediFlow\Core\View::partial('entry_status', ['patientId' => $patientId, 'kind' => 'note', 'entryId' => $n['id'], 'options' => ['entered_in_error' => 'Entered in error (wrong patient / mistake)'], 'label' => 'Withdraw']); ?>
      <?php endif; ?>
    </article>
  <?php endforeach; ?>
<?php endif; ?>
