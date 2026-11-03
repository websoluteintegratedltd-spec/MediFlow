<?php
/**
 * Inline "correct this entry" control. Vars: $patientId, $kind, $entryId, $options (status => label), $label
 * The original entry is never edited — it is re-statused with a mandatory reason.
 */
$uid = 'es-' . e($kind) . '-' . (int) $entryId;
?>
<details class="entry-status">
  <summary><?= e($label ?? 'Update') ?><span class="sr-only"> entry <?= (int) $entryId ?></span></summary>
  <form method="post" action="<?= e(url('/patients/' . (int) $patientId . '/entries/' . $kind . '/' . (int) $entryId . '/status')) ?>">
    <?= csrf_field() ?>
    <label class="sr-only" for="<?= $uid ?>-s">New status</label>
    <select class="input" id="<?= $uid ?>-s" name="status" required>
      <?php foreach ($options as $v => $l): ?><option value="<?= e($v) ?>"><?= e($l) ?></option><?php endforeach; ?>
    </select>
    <label class="sr-only" for="<?= $uid ?>-r">Reason</label>
    <input class="input" id="<?= $uid ?>-r" name="reason" required minlength="3" maxlength="255" placeholder="Reason (required)">
    <button class="btn btn-ghost btn-sm" type="submit">Save</button>
  </form>
</details>
