<?php

declare(strict_types=1);

namespace App\Services\Data;

use App\Core\Database;

/** Riders' star ratings of places. */
final class PoiRatings
{
    /**
     * @param list<string> $osmIds
     * @return array<string,array{avg:?float,count:int,mine:?int}> by osm_id, for every id asked for
     */
    public static function summary(array $osmIds, ?int $userId): array
    {
        $osmIds = array_values(array_unique(array_filter($osmIds)));
        $out = array_fill_keys($osmIds, ['avg' => null, 'count' => 0, 'mine' => null]);
        if (!$osmIds) {
            return [];
        }
        $stmt = Database::pdo()->prepare('SELECT osm_id, AVG(rating) AS a, COUNT(*) AS c, MAX(IF(user_id = ?, rating, NULL)) AS mine
            FROM mt_poi_ratings WHERE osm_id IN (' . implode(',', array_fill(0, count($osmIds), '?')) . ') GROUP BY osm_id');
        $stmt->execute([$userId ?? 0, ...$osmIds]);
        foreach ($stmt->fetchAll() as $r) {
            $out[$r['osm_id']] = ['avg' => round((float) $r['a'], 1), 'count' => (int) $r['c'], 'mine' => $r['mine'] === null ? null : (int) $r['mine']];
        }
        return $out;
    }

    /** False when the place is not in the data. Rating 0 takes the rating back. */
    public static function rate(int $userId, string $osmId, int $rating): bool
    {
        $db = Database::pdo();
        if ($rating === 0) {
            $db->prepare('DELETE FROM mt_poi_ratings WHERE user_id = ? AND osm_id = ?')->execute([$userId, $osmId]);
            return true;
        }
        $stmt = $db->prepare('SELECT 1 FROM mt_pois WHERE osm_id = ?');
        $stmt->execute([$osmId]);
        if (!$stmt->fetchColumn()) {
            return false;
        }
        $db->prepare('INSERT INTO mt_poi_ratings (user_id, osm_id, rating) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE rating = VALUES(rating)')
            ->execute([$userId, $osmId, max(1, min(5, $rating))]);
        return true;
    }

    /** @return list<array{osm_id:string,rating:int,name:string,label:string,lat:float,lng:float}> newest first */
    public static function byUser(int $userId, int $limit = 100): array
    {
        $stmt = Database::pdo()->prepare('SELECT r.osm_id, r.rating, p.name, p.type, p.lat, p.lng FROM mt_poi_ratings r
            JOIN mt_pois p ON p.osm_id = r.osm_id WHERE r.user_id = ? ORDER BY r.updated_at DESC LIMIT ' . $limit);
        $stmt->execute([$userId]);
        return array_map(static fn (array $r): array => [
            'osm_id' => $r['osm_id'],
            'rating' => (int) $r['rating'],
            'name'   => $r['name'],
            'label'  => PoiRepository::TYPES[$r['type']] ?? $r['type'],
            'lat'    => (float) $r['lat'],
            'lng'    => (float) $r['lng'],
        ], $stmt->fetchAll());
    }
}
