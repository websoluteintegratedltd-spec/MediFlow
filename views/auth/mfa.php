<div class="card">
  <h1 style="font-size:1.35rem">Two-factor sign-in</h1>
  <p class="muted">Open your authenticator app and enter the 6-digit code for <?= e(hospital_name()) ?>.</p>
  <?php MediFlow\Core\View::partial('flash', ['flashStyle' => 'alert']); ?>
  <form method="post" action="<?= e(url('/login/mfa')) ?>" novalidate>
    <?= csrf_field() ?>
    <div class="field">
      <label for="f-code">Authentication code</label>
      <input class="input mono" id="f-code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="20" required autofocus aria-describedby="f-code-hint" style="font-size:1.3rem;letter-spacing:.2em">
      <p class="hint" id="f-code-hint">Lost your phone? Enter one of your recovery codes (for example <span class="mono">abcde-fghjk</span>) instead.</p>
    </div>
    <div class="form-actions" style="justify-content:stretch">
      <button type="submit" class="btn btn-primary" style="width:100%" data-loading="Checking…"><span class="spinner" aria-hidden="true"></span><span data-label>Verify and sign in</span></button>
    </div>
  </form>
  <p class="small muted" style="margin-top:1rem">No phone and no recovery codes? Ask your hospital administrator to reset two-factor sign-in after confirming your identity. <a href="<?= e(url('/login')) ?>">Start again</a></p>
</div>
