<?php
/** Appointment status badge — text label plus colour, never colour alone. Var: $status */
$map = [
    'scheduled'   => ['badge-info', 'Scheduled'],
    'checked_in'  => ['badge-warn', 'Checked in'],
    'in_progress' => ['badge-warn', 'With doctor'],
    'completed'   => ['badge-ok', 'Completed'],
    'cancelled'   => ['badge-muted', 'Cancelled'],
    'no_show'     => ['badge-err', 'Did not attend'],
];
[$cls, $label] = $map[$status] ?? ['badge-muted', $status];
?><span class="badge <?= $cls ?>"><?= e($label) ?></span>
