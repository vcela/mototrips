<?php

declare(strict_types=1);

namespace App\Services\Generator;

use App\Services\Data\SegmentRepository;
use App\Services\Export\NavLinks;
use App\Services\Geo\GeoMath;
use App\Services\Geo\Polyline;
use App\Services\Routing\OrsClient;
use App\Services\Routing\RoutingProvider;
use App\Services\Routing\Route;
use App\Services\Routing\RoutingException;
use App\Services\Scoring\RouteScorer;

/**
 * Builds candidate trips by chaining pre-computed fun road stretches, routes them
 * through openrouteservice and returns the best-scoring distinct variants.
 */
final class TripGenerator
{
    private const ROAD_FACTOR = 1.3;
    private const MAX_CANDIDATES = 8;
    private const RESULTS = 3;
    private const GOOD_SCORE = 80;
    private const LONGER = [1.5, 2.0];

    /** @param list<int> $exclude stretches already offered: "more trips" must not come back with the same roads */
    public function __construct(
        private readonly RoutingProvider $ors,
        private readonly RouteScorer $scorer,
        private readonly array $exclude = [],
    ) {}

    private function pool(array $bbox, int $limit): array
    {
        $pool = SegmentRepository::midInBbox($bbox, 20.0, $limit);
        $skip = array_flip($this->exclude);
        return $skip ? array_values(array_filter($pool, static fn (array $s): bool => !isset($skip[$s['id']]))) : $pool;
    }

    /**
     * @param array{0:float,1:float} $start
     * @param list<string> $avoid
     * @return list<array<string,mixed>>
     */
    public function loop(array $start, float $targetM, array $avoid): array
    {
        $build = fn (float $t, int $max) => $this->loopCandidates($start, $t, $avoid, $max);
        return $this->evaluate($build, $start, $start, $targetM, 'loop');
    }

    /**
     * @param array{0:float,1:float} $a
     * @param array{0:float,1:float} $b
     * @param list<string> $avoid
     * @return list<array<string,mixed>>
     */
    public function aToB(array $a, array $b, float $targetM, array $avoid): array
    {
        $build = fn (float $t, int $max) => $this->aToBCandidates($a, $b, $t, $avoid, $max);
        return $this->evaluate($build, $a, $b, $targetM, 'a2b',
            ['direct' => OrsClient::viaRequest([$a, $b], ['avoid' => $avoid])]);
    }

    /** @return array{0:array<string,array>,1:array<string,array>} ORS requests and their plans, by key */
    private function loopCandidates(array $start, float $targetM, array $avoid, int $max): array
    {
        $r = $targetM / (2 * M_PI * self::ROAD_FACTOR);
        $pool = $this->pool(GeoMath::bbox($start[0], $start[1], 2.4 * $r), 900);
        $k = (int) max(2, min(5, round($targetM / 60000) + 2));
        $offset = random_int(0, 44);
        $plans = [];
        foreach (range(0, 7) as $i) {
            $phi = fmod($offset + $i * 45.0, 360.0);
            $plan = $this->loopPlan($start, $phi, $r, $k, $pool, $i % 2 === 0, $targetM);
            if ($plan !== null) {
                $plans[self::planKey($plan)] = $plan;
            }
        }
        $plans = array_slice($plans, 0, $max, true);
        $requests = [];
        foreach ($plans as $key => $plan) {
            $requests[$key] = OrsClient::viaRequest(self::planPoints($start, $plan, $start), ['avoid' => $avoid]);
            $plans[$key]['_pts'] = self::planPoints($start, $plan, $start);
        }
        if (count($requests) < 3 && $targetM <= 100000) {
            foreach ([1, 2, 3] as $seed) {
                $key = 'rt' . $seed . '-' . random_int(1, 9999);
                $requests[$key] = OrsClient::roundTripRequest($start[0], $start[1], (int) ($targetM / 1.05), random_int(1, 90), ['avoid' => $avoid]);
                $plans[$key] = [];
            }
        }
        return [$requests, $plans];
    }

    /** @return array{0:array<string,array>,1:array<string,array>} */
    private function aToBCandidates(array $a, array $b, float $targetM, array $avoid, int $max): array
    {
        $direct = GeoMath::distance($a[0], $a[1], $b[0], $b[1]);
        $budget = max($direct * 1.15, $targetM / self::ROAD_FACTOR);
        $mid = [($a[0] + $b[0]) / 2, ($a[1] + $b[1]) / 2];
        $pool = $this->pool(GeoMath::bbox($mid[0], $mid[1], $budget / 2 + 5000), 1200);

        $axis = GeoMath::bearing($a[0], $a[1], $b[0], $b[1]);
        $inside = [];
        foreach ($pool as $s) {
            $sum = GeoMath::distance($a[0], $a[1], $s['mid_lat'], $s['mid_lng'])
                + GeoMath::distance($s['mid_lat'], $s['mid_lng'], $b[0], $b[1]);
            if ($sum > $budget || $direct < 1) {
                continue;
            }
            $s['t'] = self::progress($a, $b, $s['mid_lat'], $s['mid_lng']);
            $s['side'] = GeoMath::angleDiff($axis, GeoMath::bearing($a[0], $a[1], $s['mid_lat'], $s['mid_lng'])) * (self::isLeft($a, $b, $s) ? -1 : 1);
            if ($s['t'] > 0.03 && $s['t'] < 0.97) {
                $inside[] = $s;
            }
        }

        $k = (int) max(1, min(5, round($targetM / 60000) + 1));
        $plans = [];
        foreach (['all', 'left', 'right', 'all', 'left', 'right'] as $i => $variant) {
            $subset = array_values(array_filter($inside, static fn ($s) => $variant === 'all'
                || ($variant === 'left' ? $s['side'] <= 5 : $s['side'] >= -5)));
            $plan = $this->chainPlan($subset, $k, static fn ($s) => $s['t'], $i >= 3, $targetM * 0.65);
            if ($plan) {
                $plans[self::planKey($plan)] = $plan;
            }
        }
        $plans = array_slice($plans, 0, $max, true);
        $requests = [];
        foreach ($plans as $key => $plan) {
            $requests[$key] = OrsClient::viaRequest(self::planPoints($a, $plan, $b), ['avoid' => $avoid]);
            $plans[$key]['_pts'] = self::planPoints($a, $plan, $b);
        }
        return [$requests, $plans];
    }

    private function loopPlan(array $start, float $phi, float $r, int $k, array $pool, bool $clockwise, float $targetM): ?array
    {
        $c = GeoMath::destination($start[0], $start[1], $phi, $r);
        $startAngle = GeoMath::bearing($c[0], $c[1], $start[0], $start[1]);
        $ring = [];
        foreach ($pool as $s) {
            $d = GeoMath::distance($c[0], $c[1], $s['mid_lat'], $s['mid_lng']);
            if ($d < 0.5 * $r || $d > 1.5 * $r) {
                continue;
            }
            $ang = GeoMath::bearing($c[0], $c[1], $s['mid_lat'], $s['mid_lng']);
            $rel = fmod(($clockwise ? $ang - $startAngle : $startAngle - $ang) + 720.0, 360.0);
            if ($rel < 20 || $rel > 340) {
                continue;
            }
            $s['t'] = $rel / 360.0;
            $ring[] = $s;
        }
        $plan = $this->chainPlan($ring, $k, static fn ($s) => $s['t'], !$clockwise, $targetM * 0.6);
        return $plan ?: null;
    }

    /**
     * Picks up to $k stretches spread along $progress, best score first, and orients each in travel order.
     *
     * @return list<array<string,mixed>>
     */
    private function chainPlan(array $cands, int $k, callable $progress, bool $shuffle, float $maxStretchM): array
    {
        if (!$cands) {
            return [];
        }
        usort($cands, static fn ($a, $b) => $b['fun_score'] <=> $a['fun_score']);
        if ($shuffle) {
            $top = array_slice($cands, 0, 40);
            shuffle($top);
            $cands = $top;
        }
        $minGap = 0.6 / ($k + 1);
        $chosen = [];
        $total = 0;
        foreach ($cands as $s) {
            $t = $progress($s);
            foreach ($chosen as $c) {
                if (abs($progress($c) - $t) < $minGap) {
                    continue 2;
                }
            }
            if ($total + $s['length_m'] > $maxStretchM) {
                continue;
            }
            $chosen[] = $s;
            $total += $s['length_m'];
            if (count($chosen) >= $k) {
                break;
            }
        }
        usort($chosen, static fn ($a, $b) => $progress($a) <=> $progress($b));

        $out = [];
        $prev = null;
        foreach ($chosen as $s) {
            $entry = [$s['start_lat'], $s['start_lng']];
            $exit = [$s['end_lat'], $s['end_lng']];
            if (!$s['oneway'] && $prev !== null
                && GeoMath::distance($prev[0], $prev[1], $exit[0], $exit[1]) < GeoMath::distance($prev[0], $prev[1], $entry[0], $entry[1])) {
                [$entry, $exit] = [$exit, $entry];
            }
            $s['entry'] = $entry;
            $s['exit'] = $exit;
            $out[] = $s;
            $prev = $exit;
        }
        return $out;
    }

    /**
     * Waypoints with a role: s = start/end, in/mid/out = a fun stretch, v = a single via point, poi = a stop the rider added.
     *
     * @return list<array{0:float,1:float,2:string}>
     */
    private static function planPoints(array $from, array $plan, array $to): array
    {
        $pts = [[$from[0], $from[1], 's']];
        foreach ($plan as $s) {
            if ($s['length_m'] < 600) {
                $pts[] = [$s['mid_lat'], $s['mid_lng'], 'v'];
                continue;
            }
            $pts[] = [$s['entry'][0], $s['entry'][1], 'in'];
            $pts[] = [$s['mid_lat'], $s['mid_lng'], 'mid'];
            $pts[] = [$s['exit'][0], $s['exit'][1], 'out'];
        }
        $pts[] = [$to[0], $to[1], 's'];
        return $pts;
    }

    /**
     * Re-routes a trip with one more stop (a POI), put where it adds the least detour and never inside a fun stretch.
     *
     * @param list<array{0:float,1:float,2:string}> $pts
     * @param array{0:float,1:float} $poi
     */
    public function withStop(array $pts, array $poi, float $targetM, array $avoid, string $mode, string $kind): array
    {
        $best = null;
        for ($i = 1, $n = count($pts); $i < $n; $i++) {
            if (in_array($pts[$i - 1][2], ['in', 'mid'], true) || in_array($pts[$i][2], ['mid', 'out'], true)) {
                continue;
            }
            $cost = GeoMath::distance($pts[$i - 1][0], $pts[$i - 1][1], $poi[0], $poi[1])
                + GeoMath::distance($poi[0], $poi[1], $pts[$i][0], $pts[$i][1])
                - GeoMath::distance($pts[$i - 1][0], $pts[$i - 1][1], $pts[$i][0], $pts[$i][1]);
            if ($best === null || $cost < $best[0]) {
                $best = [$cost, $i];
            }
        }
        if ($best === null) {
            throw new RoutingException('Místo se do trasy nepodařilo zařadit.');
        }
        array_splice($pts, $best[1], 0, [[$poi[0], $poi[1], 'poi']]);
        try {
            $route = $this->ors->one(OrsClient::viaRequest($pts, ['avoid' => $avoid]));
        } catch (RoutingException) {
            // Peaks and viewpoints off the road network: the nearest road within 2 km will do.
            $route = $this->ors->one(OrsClient::viaRequest($pts, ['avoid' => $avoid, 'poi_radius' => 2000]));
        }
        $c = $this->scorer->score($route, $targetM) + ['route' => $route, 'plan' => [], 'key' => 'stop', 'kind' => $kind, 'waypoints' => $pts];
        return $this->present($c, [$pts[0][0], $pts[0][1]], [$pts[count($pts) - 1][0], $pts[count($pts) - 1][1]], $mode);
    }

    private static function planKey(array $plan): string
    {
        return 'p' . implode('-', array_column($plan, 'id'));
    }

    /**
     * Routes the candidates, returns the best distinct ones (kind "fun"); when none reaches GOOD_SCORE,
     * one more round with a longer target may add a "long" variant; for A→B the plain fastest route
     * comes last (kind "baseline") so every variant can show what it costs extra.
     *
     * @param callable(float,int):array $build
     * @return list<array<string,mixed>>
     */
    private function evaluate(callable $build, array $from, array $to, float $targetM, string $mode, array $baselineReq = []): array
    {
        [$requests, $plans] = $build($targetM, self::MAX_CANDIDATES);
        if (!$requests) {
            throw new RoutingException($this->exclude
                ? 'Další zábavné silnice už v okolí nejsou. Zkus jinou délku nebo jiný start.'
                : 'V okolí jsem nenašel žádné zábavné silnice. Zkus jiný start nebo delší trasu.');
        }
        $results = $this->ors->many($requests + $baselineReq);
        $errors = [];
        $scored = $this->scoreAll($results, $plans, $targetM, $errors, array_keys($baselineReq));
        $baseline = null;
        if ($baselineReq && ($results['direct'] ?? null) instanceof Route) {
            // Scored against its own length: no penalty for missing the requested trip length.
            $baseline = $this->scorer->score($results['direct'], $results['direct']->distance) + ['route' => $results['direct'], 'plan' => [], 'key' => 'direct'];
        }
        if (!$scored) {
            throw new RoutingException($errors[0] ?? 'Trasu se nepodařilo spočítat.');
        }

        $picked = self::pickDistinct($scored, [], self::RESULTS);
        foreach ($picked as &$p) {
            $p['kind'] = 'fun';
        }
        unset($p);

        if (max(array_column($picked, 'fun')) < self::GOOD_SCORE) {
            // ponytail: two fixed stretch factors, ~8 extra ORS calls; a search loop if users want "at least N" for any N.
            $requests = [];
            $plans = [];
            $targets = [];
            foreach (self::LONGER as $f) {
                [$req, $pl] = $build($targetM * $f, 4);
                foreach ($req as $key => $body) {
                    $requests["x$f-$key"] = $body;
                    $plans["x$f-$key"] = $pl[$key] ?? [];
                    $targets["x$f-$key"] = $targetM * $f;
                }
            }
            if ($requests) {
                $longer = [];
                foreach ($this->ors->many($requests) as $key => $route) {
                    if ($route instanceof Route) {
                        $longer = array_merge($longer, $this->scoreAll([$key => $route], $plans, $targets[$key], $errors));
                    }
                }
                // The shortest detour that is fun enough, not the longest ride.
                $longer = array_filter($longer, static fn ($c) => $c['fun'] >= self::GOOD_SCORE);
                usort($longer, static fn ($a, $b) => $a['route']->distance <=> $b['route']->distance);
                foreach (self::pickDistinct($longer, $picked, 1) as $c) {
                    $picked[] = $c + ['kind' => 'long'];
                }
            }
        }
        if ($baseline !== null) {
            $picked[] = $baseline + ['kind' => 'baseline'];
        }

        $out = array_map(fn ($c) => $this->present($c, $from, $to, $mode), $picked);
        $ref = $baseline !== null ? $baseline['stats'] : null;
        foreach ($out as &$r) {
            $r['extra'] = $ref === null || $r['kind'] === 'baseline' ? null : [
                'km'  => round($r['stats']['distance_km'] - $ref['distance_km'], 1),
                'min' => $r['stats']['duration_min'] - $ref['duration_min'],
            ];
        }
        unset($r);
        return $out;
    }

    /** @return list<array<string,mixed>> scored routes, best first */
    private function scoreAll(array $results, array $plans, float $targetM, array &$errors, array $skip = []): array
    {
        $scored = [];
        foreach ($results as $key => $route) {
            if (in_array($key, $skip, true)) {
                continue;
            }
            if ($route instanceof RoutingException) {
                $errors[] = $route->getMessage();
                continue;
            }
            $s = $this->scorer->score($route, $targetM);
            $s['route'] = $route;
            $plan = $plans[$key] ?? [];
            $s['waypoints'] = $plan['_pts'] ?? null;
            unset($plan['_pts']);
            $s['plan'] = $plan;
            $s['key'] = (string) $key;
            $scored[] = $s;
        }
        usort($scored, static fn ($a, $b) => $b['score'] <=> $a['score']);
        return $scored;
    }

    /** Best candidates that differ from each other and from $taken. */
    private static function pickDistinct(array $cands, array $taken, int $n): array
    {
        $picked = [];
        foreach ($cands as $cand) {
            foreach ([...$taken, ...$picked] as $p) {
                if (self::similarity($cand['route'], $p['route']) > 0.6) {
                    continue 2;
                }
            }
            $picked[] = $cand;
            if (count($picked) >= $n) {
                break;
            }
        }
        return $picked;
    }

    private function present(array $c, array $from, array $to, string $mode): array
    {
        /** @var Route $route */
        $route = $c['route'];
        $wps = $c['waypoints'] ?? null;
        if (!$wps) {
            $wps = array_merge([[$from[0], $from[1], 's']],
                array_map(static fn ($p) => [$p[0], $p[1], 'v'], self::viaFromGeometry($route, $mode === 'loop' ? 4 : 2)),
                [[$to[0], $to[1], 's']]);
        }
        $via = array_values(array_map(static fn ($p) => [$p[0], $p[1]],
            array_filter($wps, static fn ($p) => in_array($p[2], ['mid', 'v', 'poi'], true))));
        return [
            'id'        => bin2hex(random_bytes(8)),
            'mode'      => $mode,
            'kind'      => $c['kind'],
            'score'     => $c['fun'],
            'parts'     => $c['parts'],
            'stats'     => $c['stats'],
            'geometry'  => Polyline::encode(array_map(static fn ($p) => [$p[0], $p[1]], $route->points)),
            'profile'   => self::profile($route),
            'from'      => $from,
            'to'        => $to,
            'via'       => $via,
            'waypoints' => array_map(static fn ($p) => [round($p[0], 6), round($p[1], 6), $p[2]], $wps),
            'stretches' => array_map(static fn ($s) => [
                'id'    => $s['id'],
                'name'  => trim($s['ref'] . ' ' . $s['name']),
                'km'    => round($s['length_m'] / 1000, 1),
                'score' => $s['fun_score'],
            ], $c['plan']),
            'pois'      => $c['pois'],
            'links'     => NavLinks::build($from, $via, $to),
        ];
    }

    /** @return list<array{0:float,1:float}> */
    private static function viaFromGeometry(Route $route, int $n): array
    {
        $count = count($route->points);
        $out = [];
        for ($i = 1; $i <= $n; $i++) {
            $p = $route->points[(int) floor($count * $i / ($n + 1))];
            $out[] = [$p[0], $p[1]];
        }
        return $out;
    }

    /** @return list<array{0:float,1:int}> [km, elevation] */
    private static function profile(Route $route): array
    {
        $pts = $route->points;
        $n = count($pts);
        if ($n < 2) {
            return [];
        }
        $step = max(1, intdiv($n, 160));
        $out = [];
        $dist = 0.0;
        for ($i = 0; $i < $n; $i++) {
            if ($i > 0) {
                $dist += GeoMath::distance($pts[$i - 1][0], $pts[$i - 1][1], $pts[$i][0], $pts[$i][1]);
            }
            if ($i % $step === 0 || $i === $n - 1) {
                $out[] = [round($dist / 1000, 2), (int) round($pts[$i][2])];
            }
        }
        return $out;
    }

    private static function similarity(Route $a, Route $b): float
    {
        $cells = static function (Route $r): array {
            $set = [];
            foreach (RouteScorer::resample($r->points, 150.0) as [$lat, $lng]) {
                $set[(int) floor($lat / 0.0015) . ':' . (int) floor($lng / 0.0022)] = true;
            }
            return $set;
        };
        $ca = $cells($a);
        $cb = $cells($b);
        $inter = count(array_intersect_key($ca, $cb));
        $min = max(1, min(count($ca), count($cb)));
        return $inter / $min;
    }

    private static function progress(array $a, array $b, float $lat, float $lng): float
    {
        $cos = cos(deg2rad(($a[0] + $b[0]) / 2));
        $bx = ($b[1] - $a[1]) * $cos;
        $by = $b[0] - $a[0];
        $px = ($lng - $a[1]) * $cos;
        $py = $lat - $a[0];
        $len2 = $bx * $bx + $by * $by;
        return $len2 > 0 ? ($px * $bx + $py * $by) / $len2 : 0.0;
    }

    private static function isLeft(array $a, array $b, array $s): bool
    {
        return (($b[1] - $a[1]) * ($s['mid_lat'] - $a[0]) - ($b[0] - $a[0]) * ($s['mid_lng'] - $a[1])) > 0;
    }
}
