<?php
/** @var string $geometry */
$points = implode(' ', array_map(static fn (array $p): string => $p[0] . ',' . $p[1], \App\Services\Data\RouteRepository::shape($geometry, 120, 90, 8)));
?>
<svg class="trip-card__thumb" viewBox="0 0 120 90" aria-hidden="true" focusable="false"><polyline points="<?= e($points) ?>"/></svg>
