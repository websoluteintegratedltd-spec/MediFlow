<h1><?= e($l['hospital_name']) ?> <span class="mono muted"><?= e($l['licence_ref']) ?></span></h1>
<?php if ($newKey): ?>
  <div class="secret" role="alert"><strong>Licence key (shown once):</strong> <span class="mono" style="font-size:1.2rem"><?= e($newKey) ?></span><br>
    Give it to the hospital's Super Administrator securely. Only its hash is stored here.</div>
<?php endif; ?>
<div class="card">
  <p>Status: <span class="badge <?= $l['status'] === 'active' ? 'b-ok' : 'b-err' ?>"><?= e($l['status']) ?></span> · Updates: <?= $updates ? '<span class="badge b-ok">included</span>' : '<span class="badge b-warn">not included</span>' ?>
    · Key starts <span class="mono"><?= e($l['key_hint']) ?>…</span> · Installation <span class="mono"><?= e($l['installation_id']) ?></span> · Last check-in <?= e($l['last_checkin_at'] ?? 'never') ?></p>
  <form method="post" action="<?= e(u('/licences/' . (int) $l['id'])) ?>" style="display:inline">
    <input type="hidden" name="_token" value="<?= e($_SESSION['csrf']) ?>">
    <button name="action" value="<?= $l['status'] === 'active' ? 'suspend' : 'reactivate' ?>" class="btn-ghost" type="submit"><?= $l['status'] === 'active' ? 'Suspend' : 'Reactivate' ?></button>
    <button name="action" value="new_key" class="btn-ghost" type="submit">Issue a new licence key</button>
  </form>
  <p class="small muted">Suspension and expiry only stop software updates for the hospital. MediFlow never locks a hospital out of its patient records.</p>
</div>
<form class="card" method="post" action="<?= e(u('/licences/' . (int) $l['id'])) ?>">
  <input type="hidden" name="_token" value="<?= e($_SESSION['csrf']) ?>">
  <h2>Terms / renewal</h2>
  <div class="grid">
    <div><label for="hn">Hospital name</label><input id="hn" name="hospital_name" value="<?= e($l['hospital_name']) ?>" required></div>
    <div><label for="pl">Plan</label><select id="pl" name="plan_id"><?php foreach ($plans as $p): ?><option value="<?= (int) $p['id'] ?>" <?= (int) $p['id'] === (int) $l['plan_id'] ? 'selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?></select></div>
    <div><label for="ul">Staff limit override</label><input id="ul" type="number" min="0" name="user_limit" value="<?= e($l['user_limit']) ?>"></div>
    <div><label for="so">Starts</label><input id="so" type="date" name="starts_on" value="<?= e($l['starts_on']) ?>"></div>
    <div><label for="eo">Expires</label><input id="eo" type="date" name="expires_on" value="<?= e($l['expires_on']) ?>"></div>
    <div><label for="gd">Grace days</label><input id="gd" type="number" name="grace_days" value="<?= (int) $l['grace_days'] ?>"></div>
    <div><label for="su">Support &amp; updates until</label><input id="su" type="date" name="support_until" value="<?= e($l['support_until']) ?>"></div>
    <div><label for="cn">Contact name</label><input id="cn" name="contact_name" value="<?= e($l['contact_name']) ?>"></div>
    <div><label for="ce">Contact email</label><input id="ce" name="contact_email" value="<?= e($l['contact_email']) ?>"></div>
    <div><label for="cp">Contact phone</label><input id="cp" name="contact_phone" value="<?= e($l['contact_phone']) ?>"></div>
  </div>
  <label for="nt">Notes</label><textarea id="nt" name="notes" rows="2"><?= e($l['notes']) ?></textarea>
  <button type="submit">Save terms</button>
</form>
<div class="card">
  <h2>Licence text for manual installation</h2>
  <p class="small muted">For hospitals without internet access: send this text; they paste it into Licence → Install a licence manually. It is signed and cannot be altered.</p>
  <textarea class="mono" rows="5" readonly><?= e($token) ?></textarea>
</div>
<div class="card"><h2>Check-ins</h2>
  <table><thead><tr><th>When (UTC)</th><th>Endpoint</th><th>Version</th><th>PHP</th><th>Outcome</th></tr></thead><tbody>
    <?php foreach ($checkins as $c): ?><tr><td><?= e($c['created_at']) ?></td><td class="mono"><?= e($c['endpoint']) ?></td><td><?= e($c['version']) ?></td><td><?= e($c['php']) ?></td><td><?= e($c['outcome']) ?></td></tr><?php endforeach; ?>
  </tbody></table>
</div>
