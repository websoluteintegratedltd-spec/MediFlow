<h1>Releases</h1>
<form class="card" method="post" action="<?= e(u('/releases')) ?>" enctype="multipart/form-data">
  <input type="hidden" name="_token" value="<?= e($_SESSION['csrf']) ?>">
  <h2>Upload a release</h2>
  <p class="small muted">Build with <span class="mono">php tools/build-release.php --min-from=X.Y.Z</span>, then upload the package and its manifest. The server checks the hash and signs the manifest. New releases start unpublished — install on a test copy first.</p>
  <div class="grid">
    <div><label for="pk">Package (.tar.gz)</label><input id="pk" type="file" name="package" required></div>
    <div><label for="mf">Manifest (.manifest.json)</label><input id="mf" type="file" name="manifest" required></div>
  </div>
  <button type="submit">Upload &amp; sign</button>
</form>
<div class="card">
  <table><thead><tr><th>Version</th><th>From</th><th>Size</th><th>SHA-256</th><th>Uploaded</th><th>Status</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?>
      <tr><td><strong><?= e($r['version']) ?></strong><?= $r['notes'] ? '<div class="small muted">' . e($r['notes']) . '</div>' : '' ?></td><td>≥ <?= e($r['min_from_version']) ?></td><td><?= e(number_format($r['size'] / 1024)) ?> KB</td>
        <td class="mono small"><?= e(substr($r['sha256'], 0, 16)) ?>…</td><td class="small"><?= e($r['created_at']) ?></td>
        <td><span class="badge <?= $r['is_published'] ? 'b-ok' : 'b-warn' ?>"><?= $r['is_published'] ? 'Published' : 'Draft' ?></span></td>
        <td><form method="post" action="<?= e(u('/releases/' . (int) $r['id'] . '/publish')) ?>" style="margin:0"><input type="hidden" name="_token" value="<?= e($_SESSION['csrf']) ?>"><button class="btn-ghost" style="margin:0" type="submit"><?= $r['is_published'] ? 'Unpublish' : 'Publish' ?></button></form>
          <details><summary class="small">Signed manifest</summary><textarea class="mono" rows="3" readonly><?= e($r['manifest_token']) ?></textarea></details></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="7" class="muted">No releases yet.</td></tr><?php endif; ?>
  </tbody></table>
</div>
