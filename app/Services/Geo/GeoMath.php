<?php

declare(strict_types=1);

namespace App\Services\Geo;

final class GeoMath
{
    public const EARTH_R = 6371008.8;

    public static function distance(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $p1 = deg2rad($lat1);
        $p2 = deg2rad($lat2);
        $dp = $p2 - $p1;
        $dl = deg2rad($lng2 - $lng1);
        $a = sin($dp / 2) ** 2 + cos($p1) * cos($p2) * sin($dl / 2) ** 2;
        return 2 * self::EARTH_R * asin(min(1.0, sqrt($a)));
    }

    public static function bearing(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $p1 = deg2rad($lat1);
        $p2 = deg2rad($lat2);
        $dl = deg2rad($lng2 - $lng1);
        $x = sin($dl) * cos($p2);
        $y = cos($p1) * sin($p2) - sin($p1) * cos($p2) * cos($dl);
        return fmod(rad2deg(atan2($x, $y)) + 360.0, 360.0);
    }

    /** @return array{0:float,1:float} [lat, lng] */
    public static function destination(float $lat, float $lng, float $bearingDeg, float $distM): array
    {
        $d = $distM / self::EARTH_R;
        $b = deg2rad($bearingDeg);
        $p1 = deg2rad($lat);
        $l1 = deg2rad($lng);
        $p2 = asin(sin($p1) * cos($d) + cos($p1) * sin($d) * cos($b));
        $l2 = $l1 + atan2(sin($b) * sin($d) * cos($p1), cos($d) - sin($p1) * sin($p2));
        return [rad2deg($p2), rad2deg($l2)];
    }

    /** @return array{minLat:float,maxLat:float,minLng:float,maxLng:float} */
    public static function bbox(float $lat, float $lng, float $radiusM): array
    {
        $dLat = rad2deg($radiusM / self::EARTH_R);
        $dLng = rad2deg($radiusM / (self::EARTH_R * max(0.01, cos(deg2rad($lat)))));
        return ['minLat' => $lat - $dLat, 'maxLat' => $lat + $dLat, 'minLng' => $lng - $dLng, 'maxLng' => $lng + $dLng];
    }

    public static function angleDiff(float $a, float $b): float
    {
        $d = fmod(abs($a - $b), 360.0);
        return $d > 180.0 ? 360.0 - $d : $d;
    }
}
