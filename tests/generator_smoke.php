<?php

declare(strict_types=1);

// Smoke test of the generator pipeline against the local DB, with a fake straight-line router.
// Usage: php tests/generator_smoke.php

use App\Services\Generator\TripGenerator;
use App\Services\Geo\GeoMath;
use App\Services\Routing\Route;
use App\Services\Routing\RoutingProvider;
use App\Services\Scoring\RouteScorer;

require __DIR__ . '/../app/bootstrap.php';

$fake = new class implements RoutingProvider {
    public int $calls = 0;
    public function many(array $requests): array
    {
        $out = [];
        foreach ($requests as $k => $body) {
            $this->calls++;
            $coords = $body['coordinates'];
            if (count($coords) === 1) {
                [$lng, $lat] = $coords[0];
                $coords = [[$lng, $lat], [$lng + 0.3, $lat + 0.1], [$lng + 0.1, $lat + 0.3], [$lng, $lat]];
            }
            $pts = [];
            $dist = 0.0;
            for ($i = 0; $i < count($coords) - 1; $i++) {
                [$lng1, $lat1] = $coords[$i];
                [$lng2, $lat2] = $coords[$i + 1];
                $d = GeoMath::distance($lat1, $lng1, $lat2, $lng2);
                $dist += $d;
                $n = max(2, (int) ($d / 100));
                for ($j = 0; $j < $n; $j++) {
                    $t = $j / $n;
                    $pts[] = [$lat1 + ($lat2 - $lat1) * $t, $lng1 + ($lng2 - $lng1) * $t, 300 + 80 * sin(count($pts) / 40)];
                }
            }
            $pts[] = [$coords[count($coords) - 1][1], $coords[count($coords) - 1][0], 300.0];
            $out[$k] = new Route($pts, $dist * 1.25, $dist * 1.25 / 14, 400, 400, [0, count($pts) - 1]);
        }
        return $out;
    }
};

$gen = new TripGenerator($fake, new RouteScorer(['curves' => 80, 'hills' => 50, 'views' => 50], 50));
$t = microtime(true);
$loops = $gen->loop([50.43, 15.35], 150000, ['highways']);
printf("loop: %d routes, %d router calls, %.2fs\n", count($loops), $fake->calls, microtime(true) - $t);
foreach ($loops as $r) {
    printf("  score %d  %.1f km  parts %s  stretches %d  pois %d  via %d  stages %d\n", $r['score'], $r['stats']['distance_km'],
        json_encode($r['parts']), count($r['stretches']), count($r['pois']), count($r['via']), count($r['links']['google_stages']));
}
echo '  google: ', $loops[0]['links']['google'], "\n";
$fake->calls = 0;
$ab = $gen->aToB([50.2, 15.0], [50.7, 15.7], 140000, []);
printf("a2b: %d routes, %d router calls\n", count($ab), $fake->calls);
foreach ($ab as $r) {
    printf("  score %d  %.1f km  stretches %d\n", $r['score'], $r['stats']['distance_km'], count($r['stretches']));
}
