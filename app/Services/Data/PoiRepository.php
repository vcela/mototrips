<?php

declare(strict_types=1);

namespace App\Services\Data;

use App\Core\Database;

final class PoiRepository
{
    public const TYPES = [
        'tower'     => 'Rozhledna',
        'viewpoint' => 'Vyhlídka',
        'castle'    => 'Hrad / zámek',
        'ruins'     => 'Zřícenina',
        'pass'      => 'Horské sedlo',
        'waterfall' => 'Vodopád',
        'dam'       => 'Přehrada',
        'peak'      => 'Vrchol',
        'biker'     => 'Motorkářská zastávka',
    ];

    /** @return list<array<string,mixed>> */
    public static function inBbox(float $minLat, float $minLng, float $maxLat, float $maxLng, float $minQuality = 2.0, int $limit = 600): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT id, osm_id, type, name, lat, lng, ele, quality, wikidata
             FROM mt_pois
             WHERE lat BETWEEN ? AND ? AND lng BETWEEN ? AND ? AND quality >= ?
             ORDER BY quality DESC
             LIMIT ' . max(1, min(3000, $limit))
        );
        $stmt->execute([$minLat, $maxLat, $minLng, $maxLng, $minQuality]);
        return array_map(static function (array $r): array {
            $r['id'] = (int) $r['id'];
            $r['lat'] = (float) $r['lat'];
            $r['lng'] = (float) $r['lng'];
            $r['ele'] = $r['ele'] === null ? null : (int) $r['ele'];
            $r['quality'] = (float) $r['quality'];
            $r['label'] = self::TYPES[$r['type']] ?? $r['type'];
            return $r;
        }, $stmt->fetchAll());
    }
}
