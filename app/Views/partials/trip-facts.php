<?php /** @var array $trip */ $min = intdiv($trip['duration_s'], 60); ?>
<p class="trip-card__facts"><span><b><?= round($trip['distance_m'] / 1000) ?> km</b></span><span><b><?= intdiv($min, 60) ?> h <?= sprintf('%02d', $min % 60) ?> min</b></span><span>↗ <b><?= number_format($trip['ascent_m'], 0, ',', "\u{00A0}") ?> m</b></span><span>zábava <b><?= $trip['fun_score'] ?></b>/100</span></p>
