<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title><?= e($title ?? 'Licensing') ?> · MediFlow Licensing — Web Solute</title>
<style>
  :root { --navy: #0a1530; --blue: #2453d6; --cyan: #06b6d4; --bg: #eef2f9; --card: #fff; --text: #0d1a3a; --muted: #5d6a86; --border: #d5dbe8; --ok: #0f7a4f; --err: #b42318; --warn: #8a5300; }
  * { box-sizing: border-box; } body { margin: 0; font: 15px/1.5 "Segoe UI", system-ui, sans-serif; background: var(--bg); color: var(--text); }
  header { background: linear-gradient(90deg, var(--navy), #16295c); color: #fff; padding: .7rem 1rem; display: flex; gap: 1rem; align-items: center; flex-wrap: wrap; }
  header a { color: #cfe0ff; text-decoration: none; font-weight: 600; } header a:hover { color: #fff; } header strong { margin-right: auto; }
  main { max-width: 1100px; margin: 0 auto; padding: 1.25rem 1rem; }
  .card { background: var(--card); border: 1px solid var(--border); border-radius: 12px; padding: 1.1rem; margin-bottom: 1rem; overflow-x: auto; }
  h1 { font-size: 1.4rem; margin: 0 0 1rem; } h2 { font-size: 1.1rem; margin: 0 0 .75rem; }
  table { width: 100%; border-collapse: collapse; font-size: .9rem; } th, td { text-align: left; padding: .5rem .6rem; border-top: 1px solid var(--border); vertical-align: top; } th { background: #f3f6fb; font-size: .78rem; text-transform: uppercase; color: var(--muted); }
  label { display: block; font-weight: 600; font-size: .85rem; margin: .5rem 0 .2rem; }
  input, select, textarea { width: 100%; padding: .55rem .65rem; border: 1px solid var(--border); border-radius: 8px; font: inherit; }
  input:focus, select:focus, textarea:focus, button:focus, a:focus { outline: 3px solid var(--cyan); outline-offset: 1px; }
  .grid { display: grid; gap: .5rem 1rem; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); }
  button, .btn { display: inline-block; background: var(--blue); color: #fff; border: 0; border-radius: 8px; padding: .55rem 1rem; font: inherit; font-weight: 600; cursor: pointer; text-decoration: none; margin-top: .75rem; }
  .btn-ghost { background: #fff; color: var(--text); border: 1px solid var(--border); }
  .msg { padding: .7rem 1rem; border-radius: 8px; margin-bottom: 1rem; } .msg-success { background: #e3f6ed; color: var(--ok); } .msg-error { background: #fde8e6; color: var(--err); }
  .badge { display: inline-block; padding: .1rem .5rem; border-radius: 99px; font-size: .75rem; font-weight: 700; background: #eef2f9; }
  .b-ok { background: #e3f6ed; color: var(--ok); } .b-err { background: #fde8e6; color: var(--err); } .b-warn { background: #fff3dc; color: var(--warn); }
  .mono { font-family: Consolas, ui-monospace, monospace; font-size: .85rem; word-break: break-all; } .muted { color: var(--muted); } .small { font-size: .85rem; }
  .secret { background: #fff3dc; border: 2px dashed var(--warn); padding: 1rem; border-radius: 10px; }
</style>
</head>
<body>
<header>
  <strong>MediFlow Licensing · Web Solute Integrated Ltd</strong>
  <?php if (!empty($_SESSION['admin_id'])): ?>
    <a href="<?= e(u('/')) ?>">Dashboard</a><a href="<?= e(u('/licences')) ?>">Licences</a><a href="<?= e(u('/plans')) ?>">Plans</a><a href="<?= e(u('/releases')) ?>">Releases</a>
    <form method="post" action="<?= e(u('/logout')) ?>" style="margin:0"><input type="hidden" name="_token" value="<?= e($_SESSION['csrf']) ?>"><button style="margin:0;padding:.35rem .7rem" type="submit">Sign out</button></form>
  <?php endif; ?>
</header>
<main>
  <?php foreach ($flash as [$t, $m]): ?><div class="msg msg-<?= e($t) ?>" role="<?= $t === 'error' ? 'alert' : 'status' ?>"><?= e($m) ?></div><?php endforeach; ?>
  <?= $content ?>
</main>
</body>
</html>
