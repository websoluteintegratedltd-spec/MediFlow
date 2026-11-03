<?php /** $rows */
$labels = [
    'name' => ['Activity', 'input', 150], 'purpose' => ['Purpose', 'text', 5000], 'data_subjects' => ['Data subjects', 'input', 255],
    'data_categories' => ['Categories of personal data', 'text', 5000], 'lawful_basis' => ['Lawful basis', 'input', 255],
    'recipients' => ['Recipients / processors', 'text', 5000], 'retention' => ['Retention period', 'input', 255],
    'security' => ['Security measures', 'text', 5000], 'transfers' => ['Transfers outside Nigeria', 'input', 255],
];
$required = ['name', 'purpose', 'data_subjects', 'data_categories', 'lawful_basis'];
$form = static function (array $a, string $prefix) use ($labels, $required): void {
    foreach ($labels as $k => [$label, $type, $max]):
        $id = $prefix . '-' . $k; ?>
      <div class="field">
        <label for="<?= e($id) ?>"><?= e($label) ?><?php if (in_array($k, $required, true)): ?> <span class="req" aria-hidden="true">*</span><?php endif; ?></label>
        <?php if ($type === 'text'): ?>
          <textarea class="input" id="<?= e($id) ?>" name="<?= e($k) ?>" rows="3" maxlength="<?= $max ?>" <?= in_array($k, $required, true) ? 'required' : '' ?>><?= e($a[$k] ?? '') ?></textarea>
        <?php else: ?>
          <input class="input" id="<?= e($id) ?>" name="<?= e($k) ?>" value="<?= e($a[$k] ?? '') ?>" maxlength="<?= $max ?>" <?= in_array($k, $required, true) ? 'required' : '' ?>>
        <?php endif; ?>
      </div>
    <?php endforeach;
};
?>
<div class="page-head">
  <div><h1>Record of processing activities</h1><p>Document each purpose for which the hospital processes personal data and its lawful basis.</p></div>
  <a class="btn btn-ghost" href="<?= e(url('/privacy')) ?>">Data protection</a>
</div>
<div class="alert alert-info" role="note"><?= icon('info') ?><div>The four starting entries are <strong>drafts</strong> describing what MediFlow itself does. Your DPO must confirm the lawful basis, retention periods and recipients that apply to your hospital, then mark each entry as reviewed.</div></div>

<?php foreach ($rows as $a): ?>
  <section class="card" id="a<?= (int) $a['id'] ?>" style="margin-bottom:1rem">
    <div class="card-head">
      <h2><?= e($a['name']) ?></h2>
      <?= $a['status'] === 'reviewed' ? '<span class="badge badge-ok">Reviewed ' . e((string) $a['reviewed_on']) . ($a['reviewer'] ? ' · ' . e($a['reviewer']) : '') . '</span>' : '<span class="badge badge-warn">Draft — needs review</span>' ?>
    </div>
    <dl class="kv">
      <?php foreach ($labels as $k => [$label]): if ($k === 'name') { continue; } ?>
        <dt><?= e($label) ?></dt><dd><?= $a[$k] !== null && $a[$k] !== '' ? nl2br(e($a[$k])) : '<span class="muted">—</span>' ?></dd>
      <?php endforeach; ?>
    </dl>
    <details style="margin-top:.75rem">
      <summary>Edit this entry</summary>
      <form method="post" action="<?= e(url('/privacy/processing/' . (int) $a['id'])) ?>" style="margin-top:.75rem">
        <?= csrf_field() ?>
        <?php $form($a, 'a' . (int) $a['id']); ?>
        <div class="check"><input type="checkbox" id="rv<?= (int) $a['id'] ?>" name="reviewed" value="1" <?= $a['status'] === 'reviewed' ? 'checked' : '' ?>><label for="rv<?= (int) $a['id'] ?>">I have reviewed this entry and it is accurate for our hospital</label></div>
        <div class="form-actions" style="justify-content:flex-start"><button class="btn btn-primary" type="submit">Save</button></div>
      </form>
    </details>
  </section>
<?php endforeach; ?>

<section class="card">
  <h2>Add a processing activity</h2>
  <form method="post" action="<?= e(url('/privacy/processing')) ?>">
    <?= csrf_field() ?>
    <?php $form([], 'new'); ?>
    <div class="check"><input type="checkbox" id="rv-new" name="reviewed" value="1"><label for="rv-new">Reviewed and accurate</label></div>
    <div class="form-actions" style="justify-content:flex-start"><button class="btn btn-primary" type="submit">Add activity</button></div>
  </form>
</section>
