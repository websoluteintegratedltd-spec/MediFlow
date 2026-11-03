<h1>Dashboard</h1>
<div class="grid">
  <div class="card"><div class="muted small">Active licences</div><div style="font-size:1.6rem;font-weight:700"><?= (int) $counts['a'] ?></div></div>
  <div class="card"><div class="muted small">Expiring in 30 days</div><div style="font-size:1.6rem;font-weight:700"><?= (int) $counts['s'] ?></div></div>
  <div class="card"><div class="muted small">Expired</div><div style="font-size:1.6rem;font-weight:700"><?= (int) $counts['x'] ?></div></div>
  <div class="card"><div class="muted small">Latest published release</div><div style="font-size:1.6rem;font-weight:700"><?= e($counts['v'] ?? '—') ?></div></div>
</div>
<div class="card">
  <h2>Recent check-ins</h2>
  <p class="small muted">Installations send only their installation ID, licence key, MediFlow version and PHP version.</p>
  <table><thead><tr><th>When (UTC)</th><th>Hospital</th><th>Endpoint</th><th>Version</th><th>Outcome</th><th>IP</th></tr></thead><tbody>
    <?php foreach ($checkins as $c): ?><tr><td><?= e($c['created_at']) ?></td><td><?= e($c['hospital_name'] ?? '—') ?></td><td class="mono"><?= e($c['endpoint']) ?></td><td><?= e($c['version']) ?></td><td><?= e($c['outcome']) ?></td><td class="mono"><?= e($c['ip']) ?></td></tr><?php endforeach; ?>
  </tbody></table>
</div>
