<div class="card" style="max-width:420px;margin:2rem auto">
  <h1>Staff sign in</h1>
  <?php if (!empty($error)): ?><div class="msg msg-error" role="alert"><?= e($error) ?></div><?php endif; ?>
  <form method="post" action="<?= e(u('/login')) ?>">
    <input type="hidden" name="_token" value="<?= e($_SESSION['csrf']) ?>">
    <label for="em">Email</label><input id="em" type="email" name="email" required autocomplete="username">
    <label for="pw">Password</label><input id="pw" type="password" name="password" required autocomplete="current-password">
    <button type="submit">Sign in</button>
  </form>
</div>
