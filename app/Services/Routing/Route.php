<?php

declare(strict_types=1);

namespace App\Services\Routing;

final class Route
{
    /**
     * @param list<array{0:float,1:float,2:float}> $points [lat, lng, ele]
     * @param list<int> $wayPoints indexes into $points
     */
    public function __construct(
        public readonly array $points,
        public readonly float $distance,
        public readonly float $duration,
        public readonly float $ascent,
        public readonly float $descent,
        public readonly array $wayPoints,
    ) {}
}
