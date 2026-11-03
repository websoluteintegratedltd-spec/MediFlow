<?php
/** Accessible SVG line/area chart. Vars: $id, $title, $data (label => int) */
$labels = array_keys($data);
$values = array_values($data);
$n = count($values);
$max = max(4, ...$values);
$W = 640; $H = 220; $padL = 34; $padB = 28; $padT = 18;
$plotW = $W - $padL - 16; $plotH = $H - $padB - $padT;
$pt = static fn (int $i, int $v) => [round($padL + ($n > 1 ? $plotW * $i / ($n - 1) : $plotW / 2), 1), round($padT + $plotH - $plotH * $v / $max, 1)];
$points = [];
foreach ($values as $i => $v) {
    $points[] = $pt($i, $v);
}
$path = implode(' ', array_map(static fn ($p) => $p[0] . ',' . $p[1], $points));
$area = $points ? 'M' . $points[0][0] . ',' . ($padT + $plotH) . ' L' . $path . ' L' . end($points)[0] . ',' . ($padT + $plotH) . ' Z' : '';
?>
<figure style="margin:0">
  <svg class="chart" viewBox="0 0 <?= $W ?> <?= $H ?>" role="img" aria-labelledby="<?= e($id) ?>-t <?= e($id) ?>-d">
    <title id="<?= e($id) ?>-t"><?= e($title) ?></title>
    <desc id="<?= e($id) ?>-d">Total <?= array_sum($values) ?> over <?= $n ?> periods. Full figures in the data table below.</desc>
    <defs><linearGradient id="mf-area" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#22d3ee" stop-opacity=".35"/><stop offset="1" stop-color="#22d3ee" stop-opacity="0"/></linearGradient></defs>
    <?php for ($g = 0; $g <= 4; $g++): $y = $padT + $plotH - ($plotH * $g / 4); ?>
      <line class="grid-line" x1="<?= $padL ?>" x2="<?= $W - 8 ?>" y1="<?= round($y, 1) ?>" y2="<?= round($y, 1) ?>"/>
      <text x="<?= $padL - 6 ?>" y="<?= round($y + 4, 1) ?>" text-anchor="end"><?= round($max * $g / 4) ?></text>
    <?php endfor; ?>
    <?php if ($area): ?><path class="area" d="<?= $area ?>"/><polyline class="line" points="<?= $path ?>"/><?php endif; ?>
    <?php foreach ($points as $i => [$x, $y]): ?>
      <circle class="dot" cx="<?= $x ?>" cy="<?= $y ?>" r="4"><title><?= e($labels[$i]) ?>: <?= (int) $values[$i] ?></title></circle>
      <text class="value" x="<?= $x ?>" y="<?= $y - 9 ?>" text-anchor="middle"><?= (int) $values[$i] ?></text>
      <text x="<?= $x ?>" y="<?= $H - 8 ?>" text-anchor="middle"><?= e($labels[$i]) ?></text>
    <?php endforeach; ?>
  </svg>
  <details class="data-table"><summary>Show data table</summary>
    <table class="table"><thead><tr><th scope="col">Month</th><th scope="col" class="num">Registrations</th></tr></thead>
      <tbody><?php foreach ($data as $l => $v): ?><tr><td><?= e($l) ?></td><td class="num"><?= (int) $v ?></td></tr><?php endforeach; ?></tbody></table>
  </details>
</figure>
