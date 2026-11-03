<?php /** Printed-document header with hospital branding. Vars: $title, $ref, $date (UTC) */ ?>
<header class="print-header">
  <div style="display:flex;gap:1rem;align-items:center">
    <?php if (setting('hospital.logo')): ?><img src="<?= e(url('/branding/logo')) ?>" alt="" style="max-height:64px;width:auto"><?php endif; ?>
    <div>
      <strong style="font-size:1.2rem"><?= e(hospital_name()) ?></strong>
      <div class="small"><?= e((string) setting('hospital.address', '')) ?></div>
      <div class="small"><?= e(implode(' · ', array_filter([(string) setting('hospital.phone', ''), (string) setting('hospital.email', '')]))) ?></div>
    </div>
  </div>
  <div style="text-align:right">
    <h1 style="margin:0;font-size:1.3rem"><?= e($title) ?></h1>
    <div class="mono"><?= e($ref) ?></div>
    <div class="small"><?= e(fmt_datetime($date)) ?></div>
  </div>
</header>
