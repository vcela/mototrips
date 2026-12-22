<?php

declare(strict_types=1);

namespace App\Services\Scoring;

use App\Services\Geo\GeoMath;

/** Weighted curve length, same model as tools/osm-import/build_dataset.py. */
final class Curvature
{
    private const WEIGHTS = [[30.0, 2.0], [60.0, 1.6], [100.0, 1.3], [175.0, 1.0]];

    /**
     * @param list<array> $points [lat, lng, ...]
     * @return array{length:float, curvy:float}
     */
    public static function measure(array $points): array
    {
        $n = count($points);
        if ($n < 2) {
            return ['length' => 0.0, 'curvy' => 0.0];
        }
        $seg = [];
        for ($i = 0; $i < $n - 1; $i++) {
            $seg[] = GeoMath::distance($points[$i][0], $points[$i][1], $points[$i + 1][0], $points[$i + 1][1]);
        }
        $radii = array_fill(0, $n - 1, INF);
        for ($i = 1; $i < $n - 1; $i++) {
            $a = $seg[$i - 1];
            $b = $seg[$i];
            if ($a < 1.0 || $b < 1.0) {
                continue;
            }
            $c = GeoMath::distance($points[$i - 1][0], $points[$i - 1][1], $points[$i + 1][0], $points[$i + 1][1]);
            $r = self::circumradius($a, $b, $c);
            $radii[$i - 1] = min($radii[$i - 1], $r);
            $radii[$i] = min($radii[$i], $r);
        }
        $curvy = 0.0;
        foreach ($seg as $k => $len) {
            foreach (self::WEIGHTS as [$limit, $w]) {
                if ($radii[$k] < $limit) {
                    $curvy += $len * $w;
                    break;
                }
            }
        }
        return ['length' => array_sum($seg), 'curvy' => $curvy];
    }

    private static function circumradius(float $a, float $b, float $c): float
    {
        $s = ($a + $b + $c) / 2;
        $areaSq = $s * ($s - $a) * ($s - $b) * ($s - $c);
        return $areaSq <= 1e-9 ? INF : ($a * $b * $c) / (4 * sqrt($areaSq));
    }
}
