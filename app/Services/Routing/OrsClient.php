<?php

declare(strict_types=1);

namespace App\Services\Routing;

use App\Services\Data\ApiCache;
use App\Services\Data\ApiUsage;

/** openrouteservice directions (driving-car, GeoJSON with elevation). */
final class OrsClient implements RoutingProvider
{
    // api.openrouteservice.org returns 410 since 2026-11-24; HeiGIT moved the API here.
    private const URL = 'https://api.heigit.org/openrouteservice/v2/directions/driving-car/geojson';
    private const CACHE_TTL = 7 * 86400;

    public function __construct(private readonly string $apiKey)
    {
        if ($apiKey === '') {
            throw new RoutingException('Chybí API klíč openrouteservice (ORS_API_KEY v .env).');
        }
    }

    /**
     * @param list<array{0:float,1:float,2?:string}> $points [lat, lng, role]
     * @param array{avoid?:list<string>,poi_radius?:int} $opts
     */
    public static function viaRequest(array $points, array $opts = []): array
    {
        $body = [
            'coordinates'  => array_map(static fn (array $p) => [round($p[1], 6), round($p[0], 6)], $points),
            'elevation'    => true,
            'instructions' => false,
            'preference'   => 'recommended',
            // A POI the rider asked for must be reached, not snapped to a road 1.5 km away.
            'radiuses'     => array_map(static fn (array $p) => ($p[2] ?? '') === 'poi' ? ($opts['poi_radius'] ?? 400) : 1500, $points),
        ];
        if (!empty($opts['avoid'])) {
            $body['options'] = ['avoid_features' => array_values($opts['avoid'])];
        }
        return $body;
    }

    public static function roundTripRequest(float $lat, float $lng, int $lengthM, int $seed, array $opts = []): array
    {
        $body = [
            'coordinates'  => [[round($lng, 6), round($lat, 6)]],
            'elevation'    => true,
            'instructions' => false,
            'options'      => ['round_trip' => ['length' => min(100000, $lengthM), 'points' => 5, 'seed' => $seed]],
        ];
        if (!empty($opts['avoid'])) {
            $body['options']['avoid_features'] = array_values($opts['avoid']);
        }
        return $body;
    }

    /**
     * Runs several directions requests in parallel.
     *
     * @param array<string,array> $requests key => request body
     * @return array<string,Route|RoutingException>
     */
    public function many(array $requests): array
    {
        $results = [];
        $pending = [];
        foreach ($requests as $key => $body) {
            $json = (string) json_encode($body);
            $cached = ApiCache::get('ors', $json);
            if ($cached !== null) {
                $results[$key] = $this->parse($cached);
            } else {
                $pending[$key] = $json;
            }
        }
        if ($pending && ApiUsage::remaining('ors') < count($pending)) {
            throw new RoutingException('Denní limit openrouteservice je vyčerpaný, zkus to zítra.');
        }

        $mh = curl_multi_init();
        $handles = [];
        foreach ($pending as $key => $json) {
            $ch = curl_init(self::URL);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $json,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 25,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_HTTPHEADER     => [
                    'Authorization: ' . $this->apiKey,
                    'Content-Type: application/json; charset=utf-8',
                    'Accept: application/geo+json, application/json',
                ],
            ]);
            curl_multi_add_handle($mh, $ch);
            $handles[$key] = $ch;
        }
        do {
            $status = curl_multi_exec($mh, $running);
            if ($running) {
                curl_multi_select($mh, 1.0);
            }
        } while ($running && $status === CURLM_OK);

        foreach ($handles as $key => $ch) {
            $raw = (string) curl_multi_getcontent($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
            ApiUsage::add('ors');
            if ($code === 200) {
                ApiCache::put('ors', $pending[$key], $raw, self::CACHE_TTL);
                $results[$key] = $this->parse($raw);
            } else {
                $results[$key] = new RoutingException(self::errorMessage($code, $raw));
            }
        }
        curl_multi_close($mh);
        return $results;
    }

    public function one(array $request): Route
    {
        $res = $this->many(['r' => $request])['r'];
        if ($res instanceof RoutingException) {
            throw $res;
        }
        return $res;
    }

    private function parse(string $raw): Route|RoutingException
    {
        $data = json_decode($raw, true);
        $f = $data['features'][0] ?? null;
        if (!is_array($f)) {
            return new RoutingException('Neplatná odpověď routovací služby.');
        }
        $points = array_map(static fn (array $c) => [(float) $c[1], (float) $c[0], (float) ($c[2] ?? 0)], $f['geometry']['coordinates']);
        $p = $f['properties'];
        return new Route(
            points: $points,
            distance: (float) ($p['summary']['distance'] ?? 0),
            duration: (float) ($p['summary']['duration'] ?? 0),
            ascent: (float) ($p['ascent'] ?? 0),
            descent: (float) ($p['descent'] ?? 0),
            wayPoints: array_map('intval', $p['way_points'] ?? []),
        );
    }

    private static function errorMessage(int $code, string $raw): string
    {
        $msg = json_decode($raw, true)['error']['message'] ?? json_decode($raw, true)['error'] ?? null;
        return match (true) {
            $code === 0      => 'Routovací služba neodpovídá.',
            $code === 401, $code === 403 => 'Neplatný API klíč openrouteservice.',
            $code === 429    => 'Překročený limit openrouteservice, chvíli počkej.',
            default          => 'Trasu se nepodařilo spočítat' . (is_string($msg) ? ': ' . $msg : '.'),
        };
    }
}
