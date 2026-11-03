<?php /** $p, $preview */ ?>
<div class="page-head">
  <div><h1><?= e($p['title']) ?></h1>
    <p><?= $p['is_published'] ? 'Published' : 'Not published' ?><?= $p['version'] ? ' · version ' . (int) $p['version'] : ' · default template' ?><?= $p['updated_at'] ? ' · updated ' . e(fmt_datetime($p['updated_at'])) : '' ?></p></div>
  <a class="btn btn-ghost" href="<?= e(url('/privacy/legal')) ?>">All legal pages</a>
</div>
<div class="grid grid-2">
  <section class="card">
    <h2>Edit</h2>
    <form method="post" action="<?= e(url('/privacy/legal/' . $p['slug'])) ?>">
      <?= csrf_field() ?>
      <?php MediFlow\Core\View::partial('field', ['name' => 'title', 'label' => 'Title', 'value' => old('title', $p['title']), 'required' => true, 'attrs' => 'maxlength="150"']); ?>
      <div class="field">
        <label for="f-body">Content <span class="req" aria-hidden="true">*</span></label>
        <textarea class="input mono" id="f-body" name="body" rows="24" required aria-describedby="f-body-hint"<?= aria_err('body') ?>><?= e(old('body', $p['body'])) ?></textarea>
        <p class="hint" id="f-body-hint">Formatting: <span class="mono">## Heading</span>, <span class="mono">### Sub-heading</span>, <span class="mono">- list item</span>, <span class="mono">**bold**</span>, <span class="mono">[link text](https://…)</span>. Placeholders filled automatically: <span class="mono">{{hospital_name}} {{hospital_address}} {{hospital_email}} {{hospital_phone}} {{dpo_name}} {{dpo_email}} {{today}}</span>. HTML is not allowed.</p>
        <?= field_error('body') ?>
      </div>
      <div class="form-actions" style="justify-content:flex-start">
        <button class="btn btn-ghost" type="submit" name="publish" value="0">Save as draft</button>
        <button class="btn btn-primary" type="submit" name="publish" value="1" data-confirm-click="Publish this page? It will be visible to everyone, including patients and the public.">Save and publish</button>
      </div>
    </form>
  </section>
  <section class="card">
    <h2>Preview <span class="small muted">(last saved version)</span></h2>
    <div class="prose"><?= $preview ?></div>
  </section>
</div>
