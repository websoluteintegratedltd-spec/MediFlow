<h1>Plans &amp; prices</h1>
<p class="muted">Prices are monthly licence fees (excluding installation, hosting and training, which are separate services). Changes apply to new and renewed licences.</p>
<?php foreach ($plans as $p): ?>
  <form class="card" method="post" action="<?= e(u('/plans')) ?>">
    <input type="hidden" name="_token" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
    <h2><?= e($p['name']) ?> <span class="mono muted">(<?= e($p['code']) ?>)</span></h2>
    <div class="grid">
      <div><label for="n<?= (int) $p['id'] ?>">Name</label><input id="n<?= (int) $p['id'] ?>" name="name" value="<?= e($p['name']) ?>" required maxlength="100"></div>
      <div><label for="p<?= (int) $p['id'] ?>">Monthly price (₦)</label><input id="p<?= (int) $p['id'] ?>" name="price" value="<?= $p['monthly_price_minor'] === null ? '' : e(number_format($p['monthly_price_minor'] / 100, 2, '.', '')) ?>" placeholder="Blank = by quotation"></div>
      <div><label for="l<?= (int) $p['id'] ?>">Staff account limit</label><input id="l<?= (int) $p['id'] ?>" type="number" min="0" name="user_limit" value="<?= (int) $p['user_limit'] ?>"><span class="small muted">0 = unlimited</span></div>
      <div><label for="s<?= (int) $p['id'] ?>">Support</label><input id="s<?= (int) $p['id'] ?>" name="support_level" value="<?= e($p['support_level']) ?>" maxlength="255"></div>
    </div>
    <label for="m<?= (int) $p['id'] ?>">Modules (comma-separated)</label><input id="m<?= (int) $p['id'] ?>" name="modules" value="<?= e($p['modules']) ?>">
    <label><input type="checkbox" name="is_active" value="1" <?= $p['is_active'] ? 'checked' : '' ?> style="width:auto"> Available for new licences</label>
    <button type="submit">Save</button>
  </form>
<?php endforeach; ?>
