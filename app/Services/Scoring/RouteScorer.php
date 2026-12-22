<?php

declare(strict_types=1);

namespace App\Services\Scoring;

use App\Services\Data\PoiRepository;
use App\Services\Geo\GeoMath;
use App\Services\Routing\Route;

/** "Zatáčkometr": 0–100 fun score of a routed trip. */
final class RouteScorer
{
    private const BASE_WEIGHTS = ['curves' => 45.0, 'hills' => 20.0, 'views' => 15.0, 'calm' => 20.0];

    /** @param array{curves:int,hills:int,views:int} $prefs sliders 0–100 */
    public function __construct(private readonly array $prefs, private readonly float $avgKmh)
    {
    }

    /** @return array<string,mixed> */
    public function score(Route $route, float $targetM): array
    {
        $km = max(0.1, $route->distance / 1000);
        $curv = Curvature::measure($route->points);
        $cpk = $curv['length'] > 0 ? $curv['curvy'] / $curv['length'] * 1000 : 0.0;

        $curves = min(1.0, $cpk / 320.0) ** 0.8;
        $hills = min(1.0, ($route->ascent + $route->descent) / ($km * 35.0));
        $pois = $this->poisAlong($route->points);
        $viewSum = array_sum(array_map(static fn ($p) => $p['offset_m'] <= 1500 ? $p['quality'] : 0.0, $pois));
        $views = min(1.0, $viewSum / (4.0 + $km * 0.12));
        $overlap = self::overlap($route->points);
        $orsKmh = $route->duration > 0 ? $route->distance / $route->duration * 3.6 : 50.0;
        $fastRoads = max(0.0, min(1.0, ($orsKmh - 55.0) / 30.0));
        $calm = max(0.0, 1.0 - $overlap * 2.0) * (1.0 - 0.6 * $fastRoads);

        $parts = ['curves' => $curves, 'hills' => $hills, 'views' => $views, 'calm' => $calm];
        $weights = self::BASE_WEIGHTS;
        foreach (['curves', 'hills', 'views'] as $k) {
            $weights[$k] *= 0.25 + 1.5 * (max(0, min(100, $this->prefs[$k] ?? 50)) / 100);
        }
        $total = 0.0;
        foreach ($parts as $k => $v) {
            $total += $v * $weights[$k];
        }
        $total /= array_sum($weights);

        $deviation = $targetM > 0 ? abs($route->distance - $targetM) / $targetM : 0.0;
        $fit = max(0.4, 1.0 - max(0.0, $deviation - 0.12) * 1.5);

        return [
            'score'      => (int) round(100 * $total * $fit), // ranking: fun, and close to the asked length
            'fun'        => (int) round(100 * $total),         // shown to the rider
            'parts'      => array_map(static fn ($v) => (int) round($v * 100), $parts),
            'stats'      => [
                'distance_km'  => round($km, 1),
                'duration_min' => (int) round(max($km / $this->avgKmh * 60, $route->duration / 60 * 1.1)),
                'ascent_m'     => (int) round($route->ascent),
                'descent_m'    => (int) round($route->descent),
                'curvy_km'     => round($curv['curvy'] / 1000 / 1.4, 1),
                'curvy_per_km' => (int) round($cpk),
                'overlap_pct'  => (int) round($overlap * 100),
            ],
            'pois'       => array_slice($pois, 0, 25),
            'deviation'  => $deviation,
        ];
    }

    /** @return list<array<string,mixed>> POIs within 5 km of the route, with offset and position along it */
    private function poisAlong(array $points): array
    {
        $samples = self::resample($points, 250.0);
        if (!$samples) {
            return [];
        }
        $lats = array_column($samples, 0);
        $lngs = array_column($samples, 1);
        $pad = 0.05;
        $candidates = PoiRepository::inBbox(min($lats) - $pad, min($lngs) - $pad * 1.5, max($lats) + $pad, max($lngs) + $pad * 1.5, 2.0, 1500);
        $cos = cos(deg2rad($lats[0]));
        // Samples sorted into cells of 5.5 km: anything within 5 km of a place is in its cell or next to it.
        $cellLng = $pad / $cos;
        $grid = [];
        foreach ($samples as $i => $s) {
            $grid[(int) floor($s[0] / $pad) . ':' . (int) floor($s[1] / $cellLng)][] = $i;
        }
        $out = [];
        foreach ($candidates as $poi) {
            $near = [];
            [$cy, $cx] = [(int) floor($poi['lat'] / $pad), (int) floor($poi['lng'] / $cellLng)];
            foreach ([-1, 0, 1] as $y) {
                foreach ([-1, 0, 1] as $x) {
                    foreach ($grid[($cy + $y) . ':' . ($cx + $x)] ?? [] as $i) {
                        $near[] = $i;
                    }
                }
            }
            $best = INF;
            $bestIdx = 0;
            foreach ($near as $i) {
                $s = $samples[$i];
                $dy = ($poi['lat'] - $s[0]) * 111195;
                $dx = ($poi['lng'] - $s[1]) * 111195 * $cos;
                $d = $dx * $dx + $dy * $dy;
                if ($d < $best || ($d === $best && $i < $bestIdx)) {
                    $best = $d;
                    $bestIdx = $i;
                }
            }
            $offset = sqrt($best);
            if ($offset > 5000) {
                continue;
            }
            $poi['offset_m'] = (int) round($offset);
            $poi['along_km'] = round($bestIdx * 0.25, 1);
            $poi['detour_km'] = round($offset * 2 * 1.4 / 1000, 1);
            $poi['side'] = self::side($samples, $bestIdx, $poi['lat'], $poi['lng']);
            $out[] = $poi;
        }
        usort($out, static fn ($a, $b) => ($b['quality'] - $b['offset_m'] / 1500) <=> ($a['quality'] - $a['offset_m'] / 1500));
        return $out;
    }

    private static function side(array $samples, int $i, float $lat, float $lng): string
    {
        $a = $samples[max(0, $i - 1)];
        $b = $samples[min(count($samples) - 1, $i + 1)];
        $cross = ($b[1] - $a[1]) * ($lat - $a[0]) - ($b[0] - $a[0]) * ($lng - $a[1]);
        return $cross > 0 ? 'left' : 'right';
    }

    /** Share of the route that drives a road already driven earlier (out-and-back sections). */
    private static function overlap(array $points): float
    {
        $samples = self::resample($points, 60.0);
        $n = count($samples);
        if ($n < 10) {
            return 0.0;
        }
        $seen = [];
        $repeat = 0;
        foreach ($samples as $i => [$lat, $lng]) {
            $key = (int) floor($lat / 0.0008) . ':' . (int) floor($lng / 0.0012);
            if (isset($seen[$key]) && $i - $seen[$key] > 25) {
                $repeat++;
            } elseif (!isset($seen[$key])) {
                $seen[$key] = $i;
            }
        }
        return $repeat / $n;
    }

    /** @return list<array{0:float,1:float}> points every $step metres */
    public static function resample(array $points, float $step): array
    {
        if (!$points) {
            return [];
        }
        $out = [[$points[0][0], $points[0][1]]];
        $carry = 0.0;
        for ($i = 1, $n = count($points); $i < $n; $i++) {
            [$lat1, $lng1] = $points[$i - 1];
            [$lat2, $lng2] = $points[$i];
            $d = GeoMath::distance($lat1, $lng1, $lat2, $lng2);
            while ($carry + $d >= $step && $d > 0) {
                $t = ($step - $carry) / $d;
                $lat1 += ($lat2 - $lat1) * $t;
                $lng1 += ($lng2 - $lng1) * $t;
                $d -= $step - $carry;
                $carry = 0.0;
                $out[] = [$lat1, $lng1];
            }
            $carry += $d;
        }
        return $out;
    }
}
