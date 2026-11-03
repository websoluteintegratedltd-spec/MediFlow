<div class="page-head"><div><h1>My account</h1><p>Your profile and sign-in security.</p></div></div>
<div class="grid grid-2">
  <section class="card" aria-labelledby="h-profile">
    <h2 id="h-profile">Profile</h2>
    <form method="post" action="<?= e(url('/account')) ?>" novalidate>
      <?= csrf_field() ?>
      <div class="form-grid">
        <?php MediFlow\Core\View::partial('field', ['name' => 'first_name', 'label' => 'First name', 'value' => old('first_name', $user['first_name']), 'required' => true, 'autocomplete' => 'given-name']); ?>
        <?php MediFlow\Core\View::partial('field', ['name' => 'last_name', 'label' => 'Last name', 'value' => old('last_name', $user['last_name']), 'required' => true, 'autocomplete' => 'family-name']); ?>
        <?php MediFlow\Core\View::partial('field', ['name' => 'phone', 'label' => 'Phone', 'type' => 'tel', 'value' => old('phone', (string) $user['phone']), 'autocomplete' => 'tel', 'class' => 'span-2']); ?>
      </div>
      <div class="form-actions"><button type="submit" class="btn btn-primary">Save profile</button></div>
    </form>
  </section>
  <div class="grid">
    <section class="card" aria-labelledby="h-acct">
      <h2 id="h-acct">Account details</h2>
      <dl class="kv">
        <dt>Email</dt><dd><?= e($user['email']) ?></dd>
        <dt>Role</dt><dd><?= e($user['role_name']) ?></dd>
        <dt>Department</dt><dd><?= e($user['department_name'] ?? '—') ?></dd>
        <dt>Last sign-in</dt><dd><?= e(fmt_datetime($user['last_login_at'])) ?></dd>
        <dt>Password changed</dt><dd><?= e(fmt_datetime($user['password_changed_at'])) ?></dd>
      </dl>
      <p class="small muted" style="margin-top:.75rem">Email and role can only be changed by a hospital administrator.</p>
    </section>
    <section class="card" aria-labelledby="h-sec">
      <h2 id="h-sec">Security</h2>
      <div class="form-actions" style="justify-content:flex-start">
        <a class="btn btn-ghost" href="<?= e(url('/account/password')) ?>"><?= icon('key') ?> Change password</a>
        <a class="btn btn-ghost" href="<?= e(url('/account/mfa')) ?>"><?= icon('shield') ?> Two-factor sign-in: <?= \MediFlow\Auth\Mfa::enabled($user) ? 'on' : 'off' ?></a>
        <form method="post" action="<?= e(url('/account/logout-everywhere')) ?>" data-confirm="Sign out of MediFlow on every other device and browser? This device stays signed in.">
          <?= csrf_field() ?>
          <button type="submit" class="btn btn-ghost"><?= icon('logout') ?> Sign out other devices</button>
        </form>
      </div>
    </section>
  </div>
</div>

<section class="card" style="margin-top:1rem" aria-labelledby="h-incident">
  <details>
    <summary><h2 id="h-incident" style="display:inline;font-size:1rem"><?= icon('alert') ?> Report a data-protection incident</h2></summary>
    <p class="small muted" style="margin-top:.75rem">Lost device, information sent to the wrong person, a suspicious sign-in, records seen by someone who should not have seen them — report it straight away, even if you are not sure. The data protection team will assess it.</p>
    <?php MediFlow\Core\View::partial('incident_form'); ?>
  </details>
</section>
