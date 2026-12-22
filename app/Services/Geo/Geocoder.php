<?php

declare(strict_types=1);

namespace App\Services\Geo;

use App\Services\Data\ApiCache;
use App\Services\Data\ApiUsage;

/** Address / place search via Mapy.com REST API. */
final class Geocoder
{
    private const URL = 'https://api.mapy.com/v1/geocode';

    /** @return list<array{label:string, detail:string, lat:float, lng:float}> */
    public static function search(string $query, string $apiKey): array
    {
        $query = trim(mb_substr($query, 0, 120));
        if ($query === '' || $apiKey === '') {
            return [];
        }
        $params = http_build_query(['query' => $query, 'lang' => 'cs', 'limit' => 6]);
        $raw = ApiCache::get('mapy', $params);
        if ($raw === null) {
            $ch = curl_init(self::URL . '?' . $params);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 8,
                // The key is restricted to our domain in the Mapy.com account, so the server has to name it too.
                CURLOPT_REFERER        => config('url') . '/',
                CURLOPT_HTTPHEADER     => ['X-Mapy-Api-Key: ' . $apiKey, 'Accept: application/json'],
            ]);
            $raw = (string) curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            ApiUsage::add('mapy');
            if ($code !== 200) {
                return [];
            }
            ApiCache::put('mapy', $params, $raw, 30 * 86400);
        }
        $items = json_decode($raw, true)['items'] ?? [];
        return array_values(array_map(static fn (array $i) => [
            'label'  => (string) ($i['name'] ?? ''),
            'detail' => (string) ($i['location'] ?? $i['label'] ?? ''),
            'lat'    => (float) $i['position']['lat'],
            'lng'    => (float) $i['position']['lon'],
        ], array_filter($items, static fn ($i) => isset($i['position']['lat'], $i['position']['lon']))));
    }
}
