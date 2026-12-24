<?php

declare(strict_types=1);

namespace App\Services\Data;

use App\Core\Database;
use App\Services\Geo\Polyline;

/**
 * Saved and shared trips (mt_routes). Every trip has a random token and one page, /trasa/{token}:
 * whoever knows the address can open it, only is_public trips are listed in the chart and indexed.
 */
final class RouteRepository
{
    private const REMEMBER_TTL = 86400;
    public const MAX_PER_USER = 500;
    public const SORTS = ['oblibene' => 'Nejoblíbenější', 'zabavne' => 'Nejzábavnější', 'nove' => 'Nejnovější'];
    private const ORDER = [
        'oblibene' => 'votes DESC, r.fun_score DESC, r.published_at DESC',
        'zabavne'  => 'r.fun_score DESC, votes DESC, r.published_at DESC',
        'nove'     => 'r.published_at DESC',
    ];
    private const SELECT = 'SELECT r.*, u.name AS author, (SELECT COUNT(*) FROM mt_route_votes v WHERE v.route_id = r.id) AS votes
        FROM mt_routes r LEFT JOIN mt_users u ON u.id = r.user_id';

    /**
     * Keeps a generated trip for a day. Saving then needs only its id, so nobody can save
     * (and publish in the chart) a trip with a made-up score.
     */
    public static function remember(array $route, array $request): void
    {
        ApiCache::put('trip', $route['id'], (string) json_encode(['route' => $route, 'request' => $request], JSON_UNESCAPED_UNICODE), self::REMEMBER_TTL);
    }

    /** @return string|null token of the saved trip; null when the generated trip is no longer known */
    public static function save(string $sourceId, ?int $userId): ?string
    {
        $db = Database::pdo();
        $stmt = $db->prepare('SELECT share_token FROM mt_routes WHERE source_id = ? AND user_id <=> ?');
        $stmt->execute([$sourceId, $userId]);
        if ($token = $stmt->fetchColumn()) {
            return (string) $token;
        }
        $data = json_decode((string) ApiCache::get('trip', $sourceId), true);
        if (!is_array($data)) {
            return null;
        }
        [$r, $req] = [$data['route'], $data['request']];
        $a2b = $r['mode'] === 'a2b';
        $geometry = $r['geometry'];
        unset($r['geometry']);
        return self::insert([
            'user_id'         => $userId,
            'source_id'       => $sourceId,
            'name'            => self::defaultName($r),
            'mode'            => $r['mode'],
            'start_lat'       => $r['from'][0],
            'start_lng'       => $r['from'][1],
            'end_lat'         => $a2b ? $r['to'][0] : null,
            'end_lng'         => $a2b ? $r['to'][1] : null,
            'target_type'     => $req['target_type'] === 'km' ? 'km' : 'time',
            'target_value'    => $req['target_value'],
            'geometry'        => $geometry,
            'snapshot'        => json_encode($r, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION),
            'distance_m'      => (int) round($r['stats']['distance_km'] * 1000),
            'duration_s'      => (int) $r['stats']['duration_min'] * 60,
            'ascent_m'        => $r['stats']['ascent_m'],
            'descent_m'       => $r['stats']['descent_m'],
            'fun_score'       => $r['score'],
        ]);
    }

    /** Somebody else's trip into my trips: the route only, not the other rider's notes. */
    public static function copy(array $trip, int $userId): string
    {
        $cols = ['mode', 'start_lat', 'start_lng', 'end_lat', 'end_lng', 'target_type', 'target_value', 'geometry', 'snapshot',
            'distance_m', 'duration_s', 'ascent_m', 'descent_m', 'fun_score', 'name', 'source_id'];
        $stmt = Database::pdo()->prepare('SELECT share_token FROM mt_routes WHERE source_id = ? AND user_id = ?');
        $stmt->execute([$trip['source_id'], $userId]);
        return (string) ($stmt->fetchColumn() ?: self::insert(['user_id' => $userId] + array_intersect_key($trip, array_flip($cols))));
    }

    private static function insert(array $row): string
    {
        $row['share_token'] = bin2hex(random_bytes(8));
        Database::pdo()->prepare('INSERT INTO mt_routes (' . implode(', ', array_keys($row)) . ') VALUES ('
            . implode(', ', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
        return $row['share_token'];
    }

    /** @return array<string,string> generated trip id => token of my newest saved trips, so the planner knows which ones are saved */
    public static function savedTokens(int $userId): array
    {
        $rows = self::rows('SELECT source_id, share_token FROM mt_routes WHERE user_id = ? AND source_id IS NOT NULL ORDER BY id DESC LIMIT 100', [$userId]);
        return array_column($rows, 'share_token', 'source_id');
    }

    public static function countFor(int $userId): int
    {
        return (int) self::rows('SELECT COUNT(*) AS n FROM mt_routes WHERE user_id = ?', [$userId])[0]['n'];
    }

    public static function byToken(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{16}$/', $token)) {
            return null;
        }
        $row = self::rows(self::SELECT . ' WHERE r.share_token = ?', [$token])[0] ?? null;
        if ($row !== null) {
            $row['data'] = json_decode((string) $row['snapshot'], true) ?: [];
        }
        return $row;
    }

    /** @param string $filter vse | projete | neprojete */
    public static function forUser(int $userId, string $filter = 'vse'): array
    {
        $cond = ['projete' => ' AND r.ridden_at IS NOT NULL', 'neprojete' => ' AND r.ridden_at IS NULL'][$filter] ?? '';
        return self::rows(self::SELECT . " WHERE r.user_id = ?$cond ORDER BY COALESCE(r.ridden_at, r.created_at) DESC, r.id DESC LIMIT " . self::MAX_PER_USER, [$userId]);
    }

    /** @return array{saved:int,ridden:int,km:int,ascent:int} */
    public static function totals(int $userId): array
    {
        $r = self::rows('SELECT COUNT(*) AS saved, COUNT(ridden_at) AS ridden, COALESCE(SUM(IF(ridden_at IS NULL, 0, distance_m)), 0) AS m,
            COALESCE(SUM(IF(ridden_at IS NULL, 0, ascent_m)), 0) AS ascent FROM mt_routes WHERE user_id = ?', [$userId])[0];
        return ['saved' => (int) $r['saved'], 'ridden' => (int) $r['ridden'], 'km' => (int) round($r['m'] / 1000), 'ascent' => (int) $r['ascent']];
    }

    public static function chart(string $sort, int $limit = 50): array
    {
        return self::rows(self::SELECT . ' WHERE r.is_public = 1 ORDER BY ' . (self::ORDER[$sort] ?? self::ORDER['oblibene']) . ', r.id DESC LIMIT ' . $limit);
    }

    /** @param array{name:string,notes:string,ridden_at:?string,rating:?int} $f */
    public static function update(int $id, array $f): void
    {
        self::run('UPDATE mt_routes SET name = ?, notes = ?, ridden_at = ?, rating = ? WHERE id = ?',
            [$f['name'], $f['notes'], $f['ridden_at'], $f['rating'], $id]);
    }

    public static function setRidden(int $id, bool $ridden): void
    {
        self::run('UPDATE mt_routes SET ridden_at = ' . ($ridden ? 'COALESCE(ridden_at, CURDATE())' : 'NULL') . ' WHERE id = ?', [$id]);
    }

    public static function setPublic(int $id, bool $public): void
    {
        self::run('UPDATE mt_routes SET is_public = ?, published_at = ' . ($public ? 'COALESCE(published_at, NOW())' : 'published_at') . ' WHERE id = ?', [(int) $public, $id]);
    }

    public static function delete(int $id): void
    {
        self::run('DELETE FROM mt_routes WHERE id = ?', [$id]);
    }

    public static function hasVoted(int $id, int $userId): bool
    {
        return (bool) self::rows('SELECT 1 FROM mt_route_votes WHERE route_id = ? AND user_id = ?', [$id, $userId]);
    }

    public static function toggleVote(int $id, int $userId): void
    {
        self::run(self::hasVoted($id, $userId)
            ? 'DELETE FROM mt_route_votes WHERE route_id = ? AND user_id = ?'
            : 'INSERT IGNORE INTO mt_route_votes (route_id, user_id) VALUES (?, ?)', [$id, $userId]);
    }

    /** Built from places on the way, never from the start: that may be somebody's home address. */
    private static function defaultName(array $r): string
    {
        $places = [];
        foreach ($r['pois'] as $p) {
            if ($p['name'] !== '' && $p['offset_m'] <= 1500 && mb_strlen($p['name']) <= 40) {
                $places[$p['name']] = true;
            }
            if (count($places) === 2) {
                break;
            }
        }
        $base = ($r['mode'] === 'a2b' ? 'Trasa ' : 'Okruh ') . round($r['stats']['distance_km']) . ' km';
        return $base . ($places ? ': ' . implode(', ', array_keys($places)) : '');
    }

    /**
     * Route shape scaled into a box, for thumbnails and the share image.
     *
     * @return list<array{0:float,1:float}>
     */
    public static function shape(string $geometry, float $w, float $h, float $pad, int $maxPoints = 90): array
    {
        $pts = Polyline::decode($geometry);
        $n = count($pts);
        if ($n < 2) {
            return [];
        }
        $step = max(1, (int) ceil($n / $maxPoints));
        $pts = array_values(array_filter($pts, static fn (int $i): bool => $i % $step === 0 || $i === $n - 1, ARRAY_FILTER_USE_KEY));
        $cos = cos(deg2rad($pts[0][0]));
        $xs = array_map(static fn (array $p): float => $p[1] * $cos, $pts);
        $ys = array_map(static fn (array $p): float => -$p[0], $pts);
        [$minX, $minY] = [min($xs), min($ys)];
        [$spanX, $spanY] = [max(1e-6, max($xs) - $minX), max(1e-6, max($ys) - $minY)];
        $k = min(($w - 2 * $pad) / $spanX, ($h - 2 * $pad) / $spanY);
        $ox = ($w - $spanX * $k) / 2;
        $oy = ($h - $spanY * $k) / 2;
        return array_map(static fn (float $x, float $y): array => [round($ox + ($x - $minX) * $k, 1), round($oy + ($y - $minY) * $k, 1)], $xs, $ys);
    }

    private static function rows(string $sql, array $params = []): array
    {
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        return array_map(static function (array $r): array {
            foreach (['id', 'user_id', 'distance_m', 'duration_s', 'ascent_m', 'fun_score', 'is_public', 'rating', 'votes'] as $k) {
                if (isset($r[$k])) {
                    $r[$k] = (int) $r[$k];
                }
            }
            return $r;
        }, $stmt->fetchAll());
    }

    private static function run(string $sql, array $params): void
    {
        Database::pdo()->prepare($sql)->execute($params);
    }
}
