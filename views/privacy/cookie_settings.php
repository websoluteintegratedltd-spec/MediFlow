<?php /** $pref: null (no choice yet) | bool */ ?>
<article class="card">
  <h1>Cookie settings</h1>
  <p>This system does not use advertising, analytics or third-party tracking cookies.</p>
  <form method="post" action="<?= e(url('/consent')) ?>">
    <?= csrf_field() ?>
    <fieldset class="field">
      <legend><strong>Strictly necessary</strong> — always on</legend>
      <p class="hint">A session cookie keeps you signed in and protects forms against forgery, and the <span class="mono">mf_consent</span> cookie remembers this choice for 12 months. The system cannot work without them.</p>
    </fieldset>
    <fieldset class="field">
      <legend><strong>Preferences</strong></legend>
      <div class="check"><input type="checkbox" id="f-prefs" name="preferences" value="1" <?= $pref ? 'checked' : '' ?>><label for="f-prefs">Remember display preferences (dark or light theme, collapsed menu) on this device</label></div>
      <p class="hint">Stored only in this browser (local storage) and never sent to anyone. If you turn this off, the stored preferences are removed.</p>
    </fieldset>
    <p class="small muted">Current choice: <?= $pref === null ? 'not made yet' : ($pref ? 'preferences allowed' : 'essential only') ?>.</p>
    <div class="form-actions" style="justify-content:flex-start">
      <button class="btn btn-primary" type="submit" name="choice" value="custom">Save my choice</button>
      <button class="btn btn-ghost" type="submit" name="choice" value="all">Accept all</button>
      <button class="btn btn-ghost" type="submit" name="choice" value="reject">Reject non-essential</button>
    </div>
  </form>
</article>
