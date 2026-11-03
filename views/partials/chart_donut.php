<?php
/** Accessible SVG donut with a labelled legend (status shown by text, not colour alone). Vars: $id, $title, $data (label => [count, colour]) */
$total = array_sum(array_column($data, 0));
$r = 52; $c = 2 * M_PI * $r; $offset = 0;
?>
<div class="donut-wrap">
  <svg viewBox="0 0 140 140" role="img" aria-labelledby="<?= e($id) ?>-t">
    <title id="<?= e($id) ?>-t"><?= e($title) ?>: <?= implode(', ', array_map(static fn ($l, $d) => $l . ' ' . $d[0], array_keys($data), $data)) ?></title>
    <circle cx="70" cy="70" r="<?= $r ?>" fill="none" stroke="var(--surface-2)" stroke-width="18"/>
    <?php if ($total > 0): foreach ($data as $label => [$n, $color]): if ($n <= 0) { continue; } $len = $c * $n / $total; ?>
      <circle cx="70" cy="70" r="<?= $r ?>" fill="none" stroke="<?= e($color) ?>" stroke-width="18"
              stroke-dasharray="<?= round($len, 2) ?> <?= round($c - $len, 2) ?>" stroke-dashoffset="<?= round(-$offset, 2) ?>" transform="rotate(-90 70 70)"/>
    <?php $offset += $len; endforeach; endif; ?>
    <text x="70" y="68" text-anchor="middle" style="font-size:24px;font-weight:750;fill:var(--text)"><?= (int) $total ?></text>
    <text x="70" y="86" text-anchor="middle" style="font-size:10px;fill:var(--muted)">total</text>
  </svg>
  <ul class="legend" style="flex-direction:column;margin:0">
    <?php foreach ($data as $label => [$n, $color]): ?>
      <li><i style="background:<?= e($color) ?>"></i><?= e($label) ?> <strong><?= (int) $n ?></strong></li>
    <?php endforeach; ?>
  </ul>
</div>
