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

<section class="card" style="margin-top:1rem" id="operations" aria-labelledby="h-ops">
  <h2 id="h-ops">Operational settings</h2>
  <form method="post" action="<?= e(url('/settings/operations')) ?>">
    <?= csrf_field() ?>
    <div class="check" style="margin-bottom:.6rem"><input type="checkbox" id="f-portal" name="portal_enabled" value="1" <?= setting('portal.enabled', '1') === '1' ? 'checked' : '' ?>>
      <label for="f-portal"><strong>Patient portal enabled</strong><br><span class="small muted">When off, all portal pages return "not found" and patients cannot sign in. Their accounts are kept.</span></label></div>
    <div class="check" style="margin-bottom:.6rem"><input type="checkbox" id="f-portal-signup" name="portal_signup" value="1" <?= setting('portal.self_signup', '1') === '1' ? 'checked' : '' ?>>
      <label for="f-portal-signup"><strong>Patients can create an account online</strong><br><span class="small muted">New sign-ups get a new, empty record; staff confirm their identity at the first visit. When off, accounts are created only from the front desk (activation code).</span></label></div>
    <div class="check" style="margin-bottom:.6rem"><input type="checkbox" id="f-portal-rx" name="portal_prescriptions" value="1" <?= setting('portal.show_prescriptions', '1') === '1' ? 'checked' : '' ?>>
      <label for="f-portal-rx"><strong>Show prescriptions in the portal</strong><br><span class="small muted">Patients see their medicines and whether they have been collected.</span></label></div>
    <div class="check" style="margin-bottom:.6rem"><input type="checkbox" id="f-lab-iv" name="lab_independent" value="1" <?= (string) setting('lab.independent_verification', '1') === '1' ? 'checked' : '' ?>>
      <label for="f-lab-iv"><strong>Laboratory results need a second person to verify</strong><br><span class="small muted">Recommended. Turn off only if your laboratory has a single authorised person; every verification is still recorded in the audit log.</span></label></div>
    <div style="max-width:22rem">
      <?php MediFlow\Core\View::partial('field', ['name' => 'expiry_days', 'label' => 'Warn about medicines expiring within (days)', 'type' => 'number', 'value' => (string) setting('pharmacy.expiry_warning_days', '90'), 'attrs' => 'min="7" max="365"', 'required' => true]); ?>
    </div>
    <div class="form-actions" style="justify-content:flex-start"><button class="btn btn-primary" type="submit">Save operational settings</button></div>
  </form>
</section>
