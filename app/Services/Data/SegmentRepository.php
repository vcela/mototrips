<?php

declare(strict_types=1);

namespace App\Services\Data;

use App\Core\Database;

final class SegmentRepository
{
    private const PAD = 0.3;

    /** @return list<array<string,mixed>> */
    public static function inBbox(float $minLat, float $minLng, float $maxLat, float $maxLng, float $minScore, int $limit = 1500): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT id, name, ref, highway, length_m, curvy_per_km, urban_share, fun_score, oneway,
                    start_lat, start_lng, end_lat, end_lng, mid_lat, mid_lng, geometry
             FROM mt_road_segments
             WHERE max_lat >= ? AND min_lat <= ? AND max_lng >= ? AND min_lng <= ? AND fun_score >= ?
               AND mid_lat BETWEEN ? AND ? AND mid_lng BETWEEN ? AND ?
             ORDER BY fun_score DESC
             LIMIT ' . max(1, min(5000, $limit))
        );
        // The midpoint condition lets idx_mid do the work; no stretch reaches PAD degrees from its midpoint.
        $stmt->execute([$minLat, $maxLat, $minLng, $maxLng, $minScore,
            $minLat - self::PAD, $maxLat + self::PAD, $minLng - self::PAD, $maxLng + self::PAD]);
        return array_map(self::cast(...), $stmt->fetchAll());
    }

    /** Segments whose midpoint lies inside the bbox (index-friendly). */
    public static function midInBbox(array $bbox, float $minScore, int $limit = 800): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT id, name, ref, highway, length_m, curvy_per_km, urban_share, fun_score, oneway,
                    start_lat, start_lng, end_lat, end_lng, mid_lat, mid_lng, geometry
             FROM mt_road_segments
             WHERE mid_lat BETWEEN ? AND ? AND mid_lng BETWEEN ? AND ? AND fun_score >= ?
             ORDER BY fun_score DESC
             LIMIT ' . max(1, min(5000, $limit))
        );
        $stmt->execute([$bbox['minLat'], $bbox['maxLat'], $bbox['minLng'], $bbox['maxLng'], $minScore]);
        return array_map(self::cast(...), $stmt->fetchAll());
    }

    public static function count(): int
    {
        return (int) Database::pdo()->query('SELECT COUNT(*) FROM mt_road_segments')->fetchColumn();
    }

    private static function cast(array $r): array
    {
        foreach (['start_lat', 'start_lng', 'end_lat', 'end_lng', 'mid_lat', 'mid_lng', 'curvy_per_km', 'urban_share', 'fun_score'] as $k) {
            $r[$k] = (float) $r[$k];
        }
        $r['id'] = (int) $r['id'];
        $r['length_m'] = (int) $r['length_m'];
        $r['oneway'] = (bool) $r['oneway'];
        return $r;
    }
}
