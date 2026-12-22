<?php

declare(strict_types=1);

namespace App\Services\Export;

/**
 * Google Maps keeps at most 9 waypoints (3 in a mobile browser), Waze only a single destination,
 * so long trips are also offered as stages.
 */
final class NavLinks
{
    private const GOOGLE_MAX = 9;
    private const STAGE_SIZE = 3;

    /**
     * @param array{0:float,1:float} $from
     * @param list<array{0:float,1:float}> $via
     * @param array{0:float,1:float} $to
     */
    public static function build(array $from, array $via, array $to): array
    {
        $via = self::thin($via, self::GOOGLE_MAX);
        $stops = array_merge([$from], $via, [$to]);
        $stages = [];
        for ($i = 0; $i < count($stops) - 1; $i += self::STAGE_SIZE + 1) {
            $chunk = array_slice($stops, $i, self::STAGE_SIZE + 2);
            if (count($chunk) < 2) {
                break;
            }
            $stages[] = self::google($chunk[0], array_slice($chunk, 1, -1), $chunk[count($chunk) - 1]);
        }
        return [
            'google'        => self::google($from, $via, $to),
            'google_stages' => count($stages) > 1 ? $stages : [],
            'waze'          => array_map(self::waze(...), array_merge($via, [$to])),
        ];
    }

    private static function google(array $from, array $via, array $to): string
    {
        $params = [
            'api'         => '1',
            'origin'      => self::ll($from),
            'destination' => self::ll($to),
            'travelmode'  => 'driving',
        ];
        if ($via) {
            $params['waypoints'] = implode('|', array_map(self::ll(...), $via));
        }
        return 'https://www.google.com/maps/dir/?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    private static function waze(array $p): string
    {
        return 'https://waze.com/ul?ll=' . rawurlencode(self::ll($p)) . '&navigate=yes';
    }

    private static function ll(array $p): string
    {
        return round($p[0], 5) . ',' . round($p[1], 5);
    }

    private static function thin(array $points, int $max): array
    {
        $n = count($points);
        if ($n <= $max) {
            return $points;
        }
        $out = [];
        for ($i = 0; $i < $max; $i++) {
            $out[] = $points[(int) round($i * ($n - 1) / ($max - 1))];
        }
        return $out;
    }
}
