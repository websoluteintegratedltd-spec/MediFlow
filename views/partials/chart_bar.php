<?php
/**
 * Accessible server-rendered SVG bar chart (no JS, no CDN, CSP-safe).
 * Vars: $id, $title, $data (label => int), $labelEvery (int, default 1)
 */
$labels = array_keys($data);
$values = array_values($data);
$n = max(1, count($values));
$max = max(1, ...$values);
$niceMax = (int) (ceil($max / max(1, 10 ** (strlen((string) $max) - 1))) * max(1, 10 ** (strlen((string) $max) - 1)));
$niceMax = max($niceMax, 4);
$W = 640; $H = 220; $padL = 34; $padB = 28; $padT = 14;
$plotW = $W - $padL - 8; $plotH = $H - $padB - $padT;
$bw = $plotW / $n;
$every = $labelEvery ?? 1;
?>
<figure style="margin:0">
  <svg class="chart" viewBox="0 0 <?= $W ?> <?= $H ?>" role="img" aria-labelledby="<?= e($id) ?>-t <?= e($id) ?>-d">
    <title id="<?= e($id) ?>-t"><?= e($title) ?></title>
    <desc id="<?= e($id) ?>-d">Total <?= array_sum($values) ?>. Highest <?= $max ?>. Full figures in the data table below.</desc>
    <defs><linearGradient id="mf-bar" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#22d3ee"/><stop offset="1" stop-color="#3b6cf6"/></linearGradient></defs>
    <?php for ($g = 0; $g <= 4; $g++): $y = $padT + $plotH - ($plotH * $g / 4); ?>
      <line class="grid-line" x1="<?= $padL ?>" x2="<?= $W - 8 ?>" y1="<?= round($y, 1) ?>" y2="<?= round($y, 1) ?>"/>
      <text x="<?= $padL - 6 ?>" y="<?= round($y + 4, 1) ?>" text-anchor="end"><?= round($niceMax * $g / 4) ?></text>
    <?php endfor; ?>
    <?php foreach ($values as $i => $v): $h = $plotH * $v / $niceMax; $x = $padL + $i * $bw + $bw * 0.18; ?>
      <rect class="bar" x="<?= round($x, 1) ?>" y="<?= round($padT + $plotH - $h, 1) ?>" width="<?= round($bw * 0.64, 1) ?>" height="<?= round(max($h, $v > 0 ? 2 : 0), 1) ?>" rx="4"><title><?= e($labels[$i]) ?>: <?= (int) $v ?></title></rect>
      <?php if ($i % $every === 0): ?><text x="<?= round($padL + $i * $bw + $bw / 2, 1) ?>" y="<?= $H - 8 ?>" text-anchor="middle"><?= e($labels[$i]) ?></text><?php endif; ?>
    <?php endforeach; ?>
  </svg>
  <details class="data-table"><summary>Show data table</summary>
    <table class="table"><thead><tr><th scope="col">Period</th><th scope="col" class="num">Count</th></tr></thead>
      <tbody><?php foreach ($data as $l => $v): ?><tr><td><?= e($l) ?></td><td class="num"><?= (int) $v ?></td></tr><?php endforeach; ?></tbody></table>
  </details>
</figure>
