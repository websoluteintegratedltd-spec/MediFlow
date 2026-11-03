<h1>Licences</h1>
<div class="card">
  <table><thead><tr><th>Ref</th><th>Hospital</th><th>Plan</th><th>Period</th><th>Status</th><th>Last check-in</th></tr></thead><tbody>
    <?php foreach ($rows as $l): $exp = $l['expires_on'] < gmdate('Y-m-d'); ?>
      <tr><td class="mono"><a href="<?= e(u('/licences/' . (int) $l['id'])) ?>"><?= e($l['licence_ref']) ?></a></td><td><?= e($l['hospital_name']) ?></td><td><?= e($l['plan_name']) ?></td>
        <td><?= e($l['starts_on']) ?> → <?= e($l['expires_on']) ?></td>
        <td><span class="badge <?= $l['status'] === 'suspended' ? 'b-err' : ($exp ? 'b-warn' : 'b-ok') ?>"><?= e($l['status'] === 'suspended' ? 'Suspended' : ($exp ? 'Expired' : 'Active')) ?></span></td>
        <td class="small"><?= e($l['last_checkin_at'] ?? 'never') ?> <?= $l['last_version'] ? '· v' . e($l['last_version']) : '' ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6" class="muted">No licences yet.</td></tr><?php endif; ?>
  </tbody></table>
</div>
<form class="card" method="post" action="<?= e(u('/licences')) ?>">
  <input type="hidden" name="_token" value="<?= e($_SESSION['csrf']) ?>">
  <h2>Issue a new licence</h2>
  <div class="grid">
    <div><label for="hn">Hospital name</label><input id="hn" name="hospital_name" required maxlength="190"></div>
    <div><label for="iid">Installation ID</label><input id="iid" name="installation_id" required class="mono" placeholder="from the hospital's Licence page"></div>
    <div><label for="pl">Plan</label><select id="pl" name="plan_id" required><?php foreach ($plans as $p): ?><option value="<?= (int) $p['id'] ?>"><?= e($p['name']) ?></option><?php endforeach; ?></select></div>
    <div><label for="ul">Staff limit override</label><input id="ul" type="number" min="0" name="user_limit" placeholder="blank = plan default"></div>
    <div><label for="so">Starts</label><input id="so" type="date" name="starts_on" required value="<?= e(gmdate('Y-m-d')) ?>"></div>
    <div><label for="eo">Expires</label><input id="eo" type="date" name="expires_on" required></div>
    <div><label for="gd">Grace days</label><input id="gd" type="number" min="0" max="365" name="grace_days" value="30"></div>
    <div><label for="su">Support &amp; updates until</label><input id="su" type="date" name="support_until"></div>
    <div><label for="cn">Contact name</label><input id="cn" name="contact_name"></div>
    <div><label for="ce">Contact email</label><input id="ce" type="email" name="contact_email"></div>
    <div><label for="cp">Contact phone</label><input id="cp" name="contact_phone"></div>
  </div>
  <label for="nt">Notes</label><textarea id="nt" name="notes" rows="2"></textarea>
  <button type="submit">Issue licence</button>
</form>
