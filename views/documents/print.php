<?php use MediFlow\Clinical\DocumentService; use MediFlow\Services\PatientService; /** $d, $staff */
$age = age_from_dob($d['date_of_birth']);
MediFlow\Core\View::partial('print_header', ['title' => DocumentService::TYPES[$d['type']], 'ref' => $d['ref'], 'date' => $d['issued_at']]); ?>
<?php if ($d['status'] === 'revoked'): ?>
  <div class="alert alert-error" role="alert"><strong>REVOKED</strong> on <?= e(fmt_datetime($d['revoked_at'])) ?><?= $staff ? ' by ' . e($d['revoked_by_name'] ?? '') . ': ' . e($d['revoked_reason']) : '' ?>. This document is no longer valid.</div>
<?php endif; ?>
<section style="margin:1rem 0">
  <dl class="kv">
    <dt>Patient</dt><dd><strong><?= e(trim($d['first_name'] . ' ' . ($d['middle_name'] ?? '') . ' ' . $d['last_name'])) ?></strong> · <span class="mono"><?= e($d['patient_no']) ?></span></dd>
    <dt>Sex / age</dt><dd><?= e(PatientService::SEX[$d['sex']] ?? '') ?><?= $age !== null ? ' · ' . $age . ' years' : '' ?><?= $d['date_of_birth'] ? ' (DOB ' . e($d['date_of_birth']) . ')' : '' ?></dd>
    <?php if ($d['recipient']): ?><dt>To</dt><dd><?= nl2br(e($d['recipient'])) ?></dd><?php endif; ?>
    <?php if ($d['valid_from'] || $d['valid_to']): ?><dt>Period</dt><dd><?= e($d['valid_from'] ?: '…') ?> to <?= e($d['valid_to'] ?: '…') ?><?php
      if ($d['valid_from'] && $d['valid_to']) { $days = (new DateTimeImmutable($d['valid_from']))->diff(new DateTimeImmutable($d['valid_to']))->days + 1; echo ' (' . $days . ' day' . ($days === 1 ? '' : 's') . ')'; } ?></dd><?php endif; ?>
  </dl>
</section>
<h2 style="font-size:1.1rem"><?= e($d['title']) ?></h2>
<div class="prose" style="white-space:pre-wrap"><?= e($d['body']) ?></div>
<section style="margin-top:2.5rem">
  <p style="margin:0">______________________________</p>
  <p style="margin:.25rem 0 0"><strong><?= e($d['author_name']) ?></strong><?= $d['author_title'] ? ', ' . e($d['author_title']) : '' ?></p>
  <?php if ($d['author_licence']): ?><p class="small" style="margin:0">Licence no. <?= e($d['author_licence']) ?></p><?php endif; ?>
  <p class="small muted">Issued electronically on <?= e(fmt_datetime($d['issued_at'])) ?>. To confirm this document is genuine, contact <?= e(hospital_name()) ?> quoting <span class="mono"><?= e($d['ref']) ?></span>.</p>
</section>
