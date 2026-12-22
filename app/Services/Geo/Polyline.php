<?php

declare(strict_types=1);

namespace App\Services\Geo;

/** Google encoded polyline format. */
final class Polyline
{
    /** @param list<array{0:float,1:float}> $points [lat, lng] */
    public static function encode(array $points, int $precision = 5): string
    {
        $factor = 10 ** $precision;
        $out = '';
        $pLat = $pLng = 0;
        foreach ($points as [$lat, $lng]) {
            $iLat = (int) round($lat * $factor);
            $iLng = (int) round($lng * $factor);
            $out .= self::encodeValue($iLat - $pLat) . self::encodeValue($iLng - $pLng);
            $pLat = $iLat;
            $pLng = $iLng;
        }
        return $out;
    }

    /** @return list<array{0:float,1:float}> */
    public static function decode(string $str, int $precision = 5): array
    {
        $factor = 10 ** $precision;
        $points = [];
        $index = $lat = $lng = 0;
        $len = strlen($str);
        while ($index < $len) {
            foreach ([0, 1] as $k) {
                $result = $shift = 0;
                do {
                    $b = ord($str[$index++]) - 63;
                    $result |= ($b & 0x1f) << $shift;
                    $shift += 5;
                } while ($b >= 0x20 && $index < $len);
                $delta = ($result & 1) ? ~($result >> 1) : ($result >> 1);
                if ($k === 0) {
                    $lat += $delta;
                } else {
                    $lng += $delta;
                }
            }
            $points[] = [$lat / $factor, $lng / $factor];
        }
        return $points;
    }

    private static function encodeValue(int $v): string
    {
        $v = $v < 0 ? ~($v << 1) : ($v << 1);
        $out = '';
        while ($v >= 0x20) {
            $out .= chr((0x20 | ($v & 0x1f)) + 63);
            $v >>= 5;
        }
        return $out . chr($v + 63);
    }
}
