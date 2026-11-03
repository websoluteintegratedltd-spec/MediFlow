<div class="card">
  <h1 style="font-size:1.3rem">Hospital profile</h1>
  <p class="muted">These details brand your installation (sign-in page, invoices, reports). You can change them later in Hospital settings.</p>
  <form method="post" action="<?= e(url('/install/hospital')) ?>" enctype="multipart/form-data" novalidate>
    <?= csrf_field() ?>
    <?php MediFlow\Core\View::partial('hospital_fields', ['values' => $values, 'hasLogo' => $hasLogo]); ?>
    <div class="form-actions">
      <a class="btn btn-ghost" href="<?= e(url('/install/database')) ?>">Back</a>
      <button type="submit" class="btn btn-primary" data-loading="Saving…"><span class="spinner" aria-hidden="true"></span><span data-label>Continue</span></button>
    </div>
  </form>
</div>
