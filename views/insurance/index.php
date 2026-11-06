<?php use MediFlow\Billing\InsuranceService as IS; /** $payers, $claims, $status, $payer */
$fields = static function (?array $y, string $pfx): void { ?>
  <div class="form-grid">
    <div class="field"><label for="<?= $pfx ?>-name">Name <span class="req" aria-hidden="true">*</span></label><input class="input" id="<?= $pfx ?>-name" name="name" required maxlength="150" value="<?= e($y['name'] ?? '') ?>"></div>
    <div class="field"><label for="<?= $pfx ?>-type">Type</label><select class="input" id="<?= $pfx ?>-type" name="type"><?php foreach (IS::PAYER_TYPES as $k => $l): ?><option value="<?= $k ?>" <?= ($y['type'] ?? 'hmo') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label for="<?= $pfx ?>-code">Code</label><input class="input" id="<?= $pfx ?>-code" name="code" maxlength="30" value="<?= e($y['code'] ?? '') ?>"></div>
    <div class="field"><label for="<?= $pfx ?>-pct">Default coverage (%)</label><input class="input" id="<?= $pfx ?>-pct" name="default_coverage_percent" type="number" min="1" max="100" required value="<?= (int) ($y['default_coverage_percent'] ?? 100) ?>"></div>
    <div class="field"><label for="<?= $pfx ?>-contact">Contact person</label><input class="input" id="<?= $pfx ?>-contact" name="contact_name" maxlength="120" value="<?= e($y['contact_name'] ?? '') ?>"></div>
    <div class="field"><label for="<?= $pfx ?>-phone">Phone</label><input class="input" id="<?= $pfx ?>-phone" name="phone" type="tel" maxlength="30" value="<?= e($y['phone'] ?? '') ?>"></div>
    <div class="field"><label for="<?= $pfx ?>-email">Claims email</label><input class="input" id="<?= $pfx ?>-email" name="email" type="email" maxlength="190" value="<?= e($y['email'] ?? '') ?>"></div>
    <div class="field"><label for="<?= $pfx ?>-addr">Address</label><input class="input" id="<?= $pfx ?>-addr" name="address" maxlength="255" value="<?= e($y['address'] ?? '') ?>"></div>
  </div>
<?php }; ?>
<div class="page-head">
  <div><h1>Insurance and HMOs</h1><p>Insurers, claims and what they still owe the hospital.</p></div>
  <a class="btn btn-ghost" href="<?= e(url('/insurance/claims.csv', array_filter(['status' => $status, 'payer' => $payer ?: null]))) ?>"><?= icon('download') ?> Export claims (CSV)</a>
</div>

<section class="card" style="margin-bottom:1rem">
  <h2>Claims</h2>
  <form class="filters" method="get" action="<?= e(url('/insurance')) ?>">
    <div class="field"><label for="f-st">Status</label><select class="input" id="f-st" name="status"><option value="">All</option><?php foreach (IS::CLAIM_STATUS as $k => $l): ?><option value="<?= $k ?>" <?= $status === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label for="f-py">Insurer</label><select class="input" id="f-py" name="payer"><option value="">All</option><?php foreach ($payers as $y): ?><option value="<?= (int) $y['id'] ?>" <?= $payer === (int) $y['id'] ? 'selected' : '' ?>><?= e($y['name']) ?></option><?php endforeach; ?></select></div>
    <div><button class="btn btn-ghost" type="submit">Filter</button></div>
  </form>
  <?php if (!$claims): ?><p class="muted">No claims. Claims are created from an issued invoice of a patient with active cover.</p><?php else: ?>
    <div class="table-wrap"><table class="table"><caption class="sr-only">Claims</caption>
      <thead><tr><th scope="col">Claim</th><th scope="col">Insurer</th><th scope="col">Patient</th><th scope="col">Invoice</th><th scope="col">Submitted</th><th scope="col" class="num">Claimed</th><th scope="col" class="num">Paid</th><th scope="col">Status</th></tr></thead><tbody>
      <?php foreach ($claims as $c): ?><tr>
        <td class="mono"><a href="<?= e(url('/insurance/claims/' . (int) $c['id'])) ?>"><?= e($c['ref']) ?></a></td><td><?= e($c['payer_name']) ?></td>
        <td><?= e($c['last_name'] . ', ' . $c['first_name']) ?> <span class="small muted mono"><?= e($c['patient_no']) ?></span></td>
        <td class="mono"><a href="<?= e(url('/billing/invoices/' . (int) $c['invoice_id'])) ?>"><?= e($c['invoice_no']) ?></a></td>
        <td class="small"><?= e(fmt_datetime($c['submitted_at'], false)) ?></td><td class="num"><?= e(money($c['amount_minor'])) ?></td><td class="num"><?= e(money($c['paid_minor'])) ?></td>
        <td><span class="badge <?= ['paid' => 'badge-ok', 'rejected' => 'badge-err', 'cancelled' => 'badge-muted'][$c['status']] ?? 'badge-info' ?>"><?= e(IS::CLAIM_STATUS[$c['status']]) ?></span></td></tr><?php endforeach; ?>
    </tbody></table></div>
  <?php endif; ?>
</section>

<section class="card" style="margin-bottom:1rem">
  <h2>Insurers</h2>
  <?php if (!$payers): ?><p class="muted">None yet. Add the HMOs and schemes your hospital works with below.</p><?php endif; ?>
  <?php foreach ($payers as $y): ?>
    <details id="payer<?= (int) $y['id'] ?>" style="border-top:1px solid var(--border);padding:.6rem 0">
      <summary><strong><?= e($y['name']) ?></strong> <span class="small muted">· <?= e(IS::PAYER_TYPES[$y['type']]) ?> · <?= (int) $y['members'] ?> covered patient<?= (int) $y['members'] === 1 ? '' : 's' ?> · owes <?= e(money($y['outstanding_minor'])) ?></span> <?= $y['is_active'] ? '' : '<span class="badge badge-muted">Inactive</span>' ?></summary>
      <form method="post" action="<?= e(url('/insurance/payers/' . (int) $y['id'])) ?>" style="margin-top:.75rem">
        <?= csrf_field() ?>
        <?php $fields($y, 'y' . (int) $y['id']); ?>
        <div class="check"><input type="checkbox" id="ya<?= (int) $y['id'] ?>" name="is_active" value="1" <?= $y['is_active'] ? 'checked' : '' ?>><label for="ya<?= (int) $y['id'] ?>">Active</label></div>
        <div class="form-actions" style="justify-content:flex-start"><button class="btn btn-primary" type="submit">Save</button></div>
      </form>
    </details>
  <?php endforeach; ?>
</section>
<section class="card">
  <h2>Add an insurer</h2>
  <form method="post" action="<?= e(url('/insurance/payers')) ?>"><?= csrf_field() ?><?php $fields(null, 'new'); ?>
    <div class="form-actions" style="justify-content:flex-start"><button class="btn btn-primary" type="submit">Add insurer</button></div></form>
</section>
