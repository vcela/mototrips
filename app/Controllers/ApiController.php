<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;
use App\Services\Auth\Accounts;
use App\Services\Auth\Auth;
use App\Services\Data\PoiPhoto;
use App\Services\Data\PoiRatings;
use App\Services\Data\PoiRepository;
use App\Services\Data\RouteRepository;
use App\Services\Data\SegmentRepository;
use App\Services\Generator\TripGenerator;
use App\Services\Geo\Geocoder;
use App\Services\Routing\OrsClient;
use App\Services\Routing\RoutingException;
use App\Services\Scoring\RouteScorer;

final class ApiController extends Controller
{
    private const AVOID = ['highways', 'tollways', 'ferries'];
    // Per IP and day for visitors who are not logged in. One generation is up to ~17 ORS calls, a reroute 1.
    private const ANON_ROUTES = 30;
    private const ANON_GEOCODES = 300;
    private const ANON_PHOTOS = 400;
    private const USER_ROUTES = 100;
    private const USER_OTHER = 2000;

    public function segments(Request $request): Response
    {
        $bbox = self::bbox($request);
        if ($bbox === null) {
            return Response::json(['error' => 'Neplatný výřez mapy.'], 422);
        }
        $minScore = max(0.0, min(100.0, (float) $request->query('min', 30)));
        $rows = SegmentRepository::inBbox(...[...$bbox, $minScore, 1500]);
        $out = array_map(static fn ($s) => [
            'id'    => $s['id'],
            'name'  => trim($s['ref'] . ' ' . $s['name']),
            'km'    => round($s['length_m'] / 1000, 1),
            'cpk'   => $s['curvy_per_km'],
            'score' => $s['fun_score'],
            'geom'  => $s['geometry'],
        ], $rows);
        return Response::json(['segments' => $out]);
    }

    public function pois(Request $request): Response
    {
        $bbox = self::bbox($request);
        if ($bbox === null) {
            return Response::json(['error' => 'Neplatný výřez mapy.'], 422);
        }
        return Response::json(['pois' => PoiRepository::inBbox(...[...$bbox, 2.5, 600])]);
    }

    public function geocode(Request $request): Response
    {
        if ($deny = $this->guardApi($request, 'geo', self::ANON_GEOCODES, self::USER_OTHER)) {
            return $deny;
        }
        return Response::json(['items' => Geocoder::search((string) $request->query('q', ''), (string) config('mapy_key'))]);
    }

    public function generate(Request $request): Response
    {
        $exclude = array_slice(array_map('intval', array_filter((array) $request->input('exclude', []), 'is_numeric')), 0, 300);
        if ($exclude && Auth::user() === null) {
            return Response::json(['error' => 'Další návrhy jsou jen pro přihlášené.'], 403);
        }
        if ($deny = $this->guardApi($request, 'gen', self::ANON_ROUTES, self::USER_ROUTES)) {
            return $deny;
        }
        $mode = $request->input('mode') === 'a2b' ? 'a2b' : 'loop';
        $start = self::point($request->input('start'));
        $end = self::point($request->input('end'));
        if ($start === null || ($mode === 'a2b' && $end === null)) {
            return Response::json(['error' => $mode === 'a2b' ? 'Vyber start i cíl.' : 'Vyber start.'], 422);
        }

        [$targetM, $prefs, $avoid, $avgKmh] = self::tripParams($request);

        set_time_limit(60);
        try {
            $generator = new TripGenerator(new OrsClient((string) config('ors_key')), new RouteScorer($prefs, $avgKmh), $exclude);
            $routes = $mode === 'a2b'
                ? $generator->aToB($start, $end, $targetM, $avoid)
                : $generator->loop($start, $targetM, $avoid);
        } catch (RoutingException $e) {
            return Response::json(['error' => $e->getMessage()], 422);
        }
        if ($exclude) {
            // The comparison route is already on the rider's list.
            $routes = array_values(array_filter($routes, static fn (array $r): bool => $r['kind'] !== 'baseline'));
        }
        $this->remember($request, $routes);
        if ($user = Auth::user()) {
            $label = trim((string) $request->input('start_label', ''));
            $settings = [
                'mode'         => $mode,
                'start'        => ['lat' => $start[0], 'lng' => $start[1], 'label' => mb_substr($label, 0, 120)],
                'target_type'  => $request->input('target_type') === 'km' ? 'km' : 'time',
                'target_value' => (float) $request->input('target_value', 0),
                'prefs'        => $prefs,
                'avoid'        => $avoid,
            ];
            try {
                Accounts::saveSettings($user['id'], $settings);
            } catch (\PDOException $e) {
                // Remembering the form must not cost the rider the finished trips (e.g. before migration 002).
                error_log((string) $e);
            }
        }
        return Response::json(['target_km' => round($targetM / 1000), 'routes' => $routes]);
    }

    public function photo(Request $request): Response
    {
        if ($deny = $this->guardApi($request, 'img', self::ANON_PHOTOS, self::USER_OTHER)) {
            return $deny;
        }
        return Response::json(['photo' => PoiPhoto::forWikidata((string) $request->query('q', ''))]);
    }

    /** Adds a POI to a generated trip as an extra stop and re-routes it (one ORS call). */
    public function stop(Request $request): Response
    {
        if ($deny = $this->guardApi($request, 'gen', self::ANON_ROUTES, self::USER_ROUTES)) {
            return $deny;
        }
        $poi = self::point($request->input('poi'));
        $pts = [];
        foreach ((array) $request->input('waypoints', []) as $w) {
            $p = is_array($w) && count($w) === 3 ? self::point(['lat' => $w[0], 'lng' => $w[1]]) : null;
            if ($p === null || !in_array($w[2], ['s', 'in', 'mid', 'out', 'v', 'poi'], true)) {
                return Response::json(['error' => 'Neplatná trasa.'], 422);
            }
            $pts[] = [$p[0], $p[1], $w[2]];
        }
        if ($poi === null || count($pts) < 2 || count($pts) > 45) {
            return Response::json(['error' => count($pts) > 45 ? 'Do trasy už se víc míst nevejde.' : 'Neplatná trasa.'], 422);
        }
        [$targetM, $prefs, $avoid, $avgKmh] = self::tripParams($request);
        set_time_limit(40);
        try {
            $generator = new TripGenerator(new OrsClient((string) config('ors_key')), new RouteScorer($prefs, $avgKmh));
            $route = $generator->withStop($pts, $poi, $targetM, $avoid,
                $request->input('mode') === 'a2b' ? 'a2b' : 'loop', in_array($request->input('kind'), ['fun', 'long', 'baseline'], true) ? $request->input('kind') : 'fun');
        } catch (RoutingException $e) {
            return Response::json(['error' => $e->getMessage()], 422);
        }
        $this->remember($request, [$route]);
        return Response::json(['route' => $route]);
    }

    /** Saves a generated trip (logged in) or just gives it a public address for sharing (anybody). */
    public function saveTrip(Request $request): Response
    {
        if (!Csrf::check($request)) {
            return Response::json(['error' => 'Platnost stránky vypršela, obnov ji (F5).'], 403);
        }
        $user = Auth::user();
        if ($user !== null && RouteRepository::countFor($user['id']) >= RouteRepository::MAX_PER_USER) {
            return Response::json(['error' => 'Máš uložených ' . RouteRepository::MAX_PER_USER . ' tras, nejdřív nějakou smaž.'], 422);
        }
        $id = (string) $request->input('id', '');
        $token = preg_match('/^[a-f0-9]{16}$/', $id) ? RouteRepository::save($id, $user['id'] ?? null) : null;
        if ($token === null) {
            return Response::json(['error' => 'Tahle trasa už vypršela, vygeneruj ji znovu.'], 422);
        }
        return Response::json(['url' => absolute_url('/trasa/' . $token), 'saved' => $user !== null]);
    }

    /** Star rating of one place: GET reads it, POST with "rating" sets it (0 takes it back). */
    public function rating(Request $request): Response
    {
        $osm = (string) $request->input('osm', '');
        if (!preg_match('~^[\w/:-]{1,24}$~', $osm)) {
            return Response::json(['error' => 'Neznámé místo.'], 422);
        }
        $user = Auth::user();
        if ($request->isPost()) {
            if (!Csrf::check($request)) {
                return Response::json(['error' => 'Platnost stránky vypršela, obnov ji (F5).'], 403);
            }
            if ($user === null || !$user['verified']) {
                return Response::json(['error' => $user === null ? 'Hodnotit můžou jen přihlášení.' : 'Nejdřív potvrď svůj e-mail, odkaz máš ve schránce.'], 403);
            }
            if (!PoiRatings::rate($user['id'], $osm, (int) $request->input('rating', 0))) {
                return Response::json(['error' => 'Tohle místo už v datech není.'], 422);
            }
        }
        return Response::json(PoiRatings::summary([$osm], $user['id'] ?? null)[$osm]);
    }

    private function remember(Request $request, array $routes): void
    {
        $req = [
            'target_type'  => $request->input('target_type') === 'km' ? 'km' : 'time',
            'target_value' => max(0, min(9999, (float) $request->input('target_value', 0))),
        ];
        foreach ($routes as $route) {
            RouteRepository::remember($route, $req);
        }
    }

    /** @return array{0:float,1:array<string,int>,2:list<string>,3:float} target metres, prefs, avoid, average speed */
    private static function tripParams(Request $request): array
    {
        $avgKmh = (float) config('avg_kmh', 50);
        $targetValue = (float) $request->input('target_value', 0);
        $targetM = $request->input('target_type') === 'km'
            ? max(20, min(600, $targetValue)) * 1000
            : max(0.5, min(10, $targetValue)) * $avgKmh * 1000;
        $prefsIn = (array) $request->input('prefs', []);
        $prefs = [];
        foreach (['curves', 'hills', 'views'] as $k) {
            $prefs[$k] = (int) max(0, min(100, (int) ($prefsIn[$k] ?? 50)));
        }
        $avoid = array_values(array_intersect(self::AVOID, (array) $request->input('avoid', [])));
        return [$targetM, $prefs, $avoid, $avgKmh];
    }

    /** @return array{0:float,1:float,2:float,3:float}|null minLat, minLng, maxLat, maxLng */
    private static function bbox(Request $request): ?array
    {
        $parts = array_map('floatval', explode(',', (string) $request->query('bbox', '')));
        if (count($parts) !== 4) {
            return null;
        }
        [$minLng, $minLat, $maxLng, $maxLat] = $parts;
        if ($minLat >= $maxLat || $minLng >= $maxLng || ($maxLat - $minLat) > 3 || ($maxLng - $minLng) > 5) {
            return null;
        }
        return [$minLat, $minLng, $maxLat, $maxLng];
    }

    /** @return array{0:float,1:float}|null */
    private static function point(mixed $p): ?array
    {
        if (!is_array($p) || !isset($p['lat'], $p['lng'])) {
            return null;
        }
        $lat = (float) $p['lat'];
        $lng = (float) $p['lng'];
        return ($lat < 35 || $lat > 60 || $lng < 0 || $lng > 30) ? null : [$lat, $lng];
    }
}
