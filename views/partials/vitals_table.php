<?php
/** Vital signs history. Vars: $vitals, $patientId */
use MediFlow\Clinical\ClinicalService;
?>
<?php if (!$vitals): ?>
  <p class="muted">No vital signs recorded.</p>
<?php else: ?>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th scope="col">When</th><th scope="col" class="num">Temp</th><th scope="col" class="num">Pulse</th><th scope="col" class="num">RR</th><th scope="col" class="num">BP</th><th scope="col" class="num">SpO₂</th><th scope="col" class="num">Wt</th><th scope="col" class="num">BMI</th><th scope="col">Attention</th><th scope="col">By</th></tr></thead>
      <tbody>
        <?php foreach ($vitals as $v): $err = $v['status'] === 'entered_in_error'; $flags = $err ? [] : ClinicalService::vitalFlags($v); ?>
          <tr class="<?= $err ? 'is-error' : '' ?>">
            <td style="white-space:nowrap"><?= e(fmt_datetime($v['recorded_at'])) ?><?= $err ? '<div class="badge badge-muted">Entered in error</div><div class="small muted">' . e($v['status_reason']) . '</div>' : '' ?></td>
            <td class="num"><?= e($v['temperature_c'] ?? '—') ?></td>
            <td class="num"><?= e($v['pulse_bpm'] ?? '—') ?></td>
            <td class="num"><?= e($v['resp_rate'] ?? '—') ?></td>
            <td class="num"><?= $v['bp_systolic'] ? e($v['bp_systolic'] . '/' . $v['bp_diastolic']) : '—' ?></td>
            <td class="num"><?= e($v['spo2'] ?? '—') ?></td>
            <td class="num"><?= e($v['weight_kg'] !== null ? rtrim(rtrim($v['weight_kg'], '0'), '.') : '—') ?></td>
            <td class="num"><?= e($v['bmi'] ?? '—') ?></td>
            <td><?php foreach ($flags as $f): ?><span class="badge badge-warn"><?= e($f) ?></span> <?php endforeach; ?><?= $v['notes'] ? '<div class="small muted">' . e($v['notes']) . '</div>' : '' ?></td>
            <td class="small"><?= e($v['recorded_by_name']) ?>
              <?php if (!$err && can('vitals.record')): ?>
                <?php MediFlow\Core\View::partial('entry_status', ['patientId' => $patientId, 'kind' => 'vitals', 'entryId' => $v['id'], 'options' => ['entered_in_error' => 'Entered in error'], 'label' => 'Correct']); ?>
              <?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <p class="hint">“Attention” marks readings outside typical adult ranges. They are prompts, not diagnoses, and are not adjusted for children or pregnancy.</p>
<?php endif; ?>
