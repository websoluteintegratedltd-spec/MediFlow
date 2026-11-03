<div class="card">
  <h1 style="font-size:1.3rem">Database connection</h1>
  <p class="muted">Create an <strong>empty</strong> MySQL database and a database user in cPanel → <em>MySQL® Databases</em>, assign the user to the database with <em>All privileges</em>, then enter the details below. Each hospital installation must use its own database.</p>
  <form method="post" action="<?= e(url('/install/database')) ?>" novalidate>
    <?= csrf_field() ?>
    <div class="form-grid">
      <?php MediFlow\Core\View::partial('field', ['name' => 'db_host', 'label' => 'Database host', 'value' => old('db_host', $db['host'] ?? 'localhost'), 'required' => true, 'hint' => 'Usually "localhost" on cPanel.']); ?>
      <?php MediFlow\Core\View::partial('field', ['name' => 'db_port', 'label' => 'Port', 'value' => old('db_port', (string) ($db['port'] ?? '3306')), 'type' => 'number', 'attrs' => 'min="1" max="65535"']); ?>
      <?php MediFlow\Core\View::partial('field', ['name' => 'db_name', 'label' => 'Database name', 'value' => old('db_name', $db['name'] ?? ''), 'required' => true, 'hint' => 'On cPanel this is prefixed, e.g. cpuser_mediflow.', 'attrs' => 'spellcheck="false"']); ?>
      <?php MediFlow\Core\View::partial('field', ['name' => 'db_user', 'label' => 'Database username', 'value' => old('db_user', $db['user'] ?? ''), 'required' => true, 'attrs' => 'autocomplete="off" spellcheck="false"']); ?>
      <div class="field span-2">
        <label for="f-db_pass">Database password</label>
        <div class="pw-wrap">
          <input class="input" type="password" id="f-db_pass" name="db_pass" autocomplete="new-password" aria-describedby="f-db_pass-hint">
          <button type="button" class="pw-toggle" data-pw-toggle aria-controls="f-db_pass" aria-pressed="false">Show</button>
        </div>
        <p class="hint" id="f-db_pass-hint">Stored only in the private <code>config/env.php</code> file on this server.<?= !empty($db) ? ' Re-enter it to change the connection.' : '' ?></p>
      </div>
    </div>
    <div class="form-actions">
      <a class="btn btn-ghost" href="<?= e(url('/install')) ?>">Back</a>
      <button type="submit" class="btn btn-primary" data-loading="Testing connection…"><span class="spinner" aria-hidden="true"></span><span data-label>Test &amp; continue</span></button>
    </div>
  </form>
</div>
