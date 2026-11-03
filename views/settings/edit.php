<div class="page-head">
  <div><h1>Hospital settings</h1><p>Branding and regional preferences for this installation. Changes are recorded in the audit log.</p></div>
</div>
<div class="grid" style="grid-template-columns:minmax(0,1fr)">
  <section class="card" aria-labelledby="h-profile">
    <h2 id="h-profile">Hospital profile</h2>
    <form method="post" action="<?= e(url('/settings')) ?>" enctype="multipart/form-data" novalidate>
      <?= csrf_field() ?>
      <?php MediFlow\Core\View::partial('hospital_fields', ['values' => $values, 'hasLogo' => $hasLogo]); ?>
      <div class="form-actions">
        <button type="submit" class="btn btn-primary" data-loading="Saving…"><span class="spinner" aria-hidden="true"></span><span data-label>Save settings</span></button>
      </div>
    </form>
  </section>
  <?php if ($hasLogo): ?>
    <section class="card" aria-labelledby="h-logo">
      <div class="card-head">
        <h2 id="h-logo">Current logo</h2>
        <form method="post" action="<?= e(url('/settings/logo/remove')) ?>" data-confirm="Remove the hospital logo? The MediFlow mark will be shown instead.">
          <?= csrf_field() ?>
          <button type="submit" class="btn btn-ghost btn-sm">Remove logo</button>
        </form>
      </div>
      <img src="<?= e(url('/branding/logo')) ?>" alt="<?= e(hospital_name()) ?> logo" style="max-height:96px;width:auto;background:#fff;border-radius:12px;padding:8px;border:1px solid var(--border)">
    </section>
  <?php endif; ?>
</div>
