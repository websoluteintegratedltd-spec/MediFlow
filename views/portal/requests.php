<?php
use MediFlow\Core\View;
use MediFlow\Portal\PortalService;
$badge = ['open' => ['badge-warn', 'Received'], 'in_progress' => ['badge-info', 'Being handled'], 'completed' => ['badge-ok', 'Completed'], 'rejected' => ['badge-muted', 'Declined'], 'withdrawn' => ['badge-muted', 'Withdrawn']];
?>
<h1 class="portal-h1">Your information</h1>
<p class="muted">You can ask the hospital for a copy of your information, to correct it, or about how it is used. Medical records may have to be kept for a period set by law even if you ask for them to be deleted; the hospital will explain its decision.</p>
<section class="card">
  <h2>New request</h2>
  <form method="post" action="<?= e(url('/portal/requests')) ?>" novalidate>
    <?= csrf_field() ?>
    <div class="form-grid">
      <?php View::partial('select', ['name' => 'type', 'label' => 'What would you like?', 'options' => PortalService::REQUEST_TYPES, 'value' => old('type'), 'required' => true, 'placeholder' => 'Choose…', 'class' => 'span-2']); ?>
      <div class="field span-2"><label for="f-details">Details <span class="req" aria-hidden="true">*</span></label>
        <textarea class="input" id="f-details" name="details" rows="4" maxlength="5000" required><?= e(old('details')) ?></textarea>
        <p class="hint">For a correction, say what is wrong and what it should be.</p></div>
    </div>
    <div class="form-actions"><button class="btn btn-primary" type="submit">Send request</button></div>
  </form>
</section>
<section class="card" style="margin-top:1rem">
  <h2>Your requests</h2>
  <?php if (!$rows): ?><p class="muted">None yet.</p><?php else: ?>
    <?php foreach ($rows as $r): [$cls, $lbl] = $badge[$r['status']]; ?>
      <article class="note">
        <header class="small muted"><span class="mono"><?= e($r['ref']) ?></span> · <?= e(fmt_datetime($r['created_at'], false)) ?> · <?= e(PortalService::REQUEST_TYPES[$r['type']]) ?> <span class="badge <?= $cls ?>"><?= e($lbl) ?></span></header>
        <p class="small"><?= nl2br(e($r['details'])) ?></p>
        <?php if ($r['response']): ?><p class="small"><strong>Hospital's response:</strong> <?= nl2br(e($r['response'])) ?></p><?php endif; ?>
      </article>
    <?php endforeach; ?>
  <?php endif; ?>
</section>
