<?php

declare(strict_types=1);

namespace App\Services\Data;

use App\Core\Database;

final class ApiCache
{
    public static function get(string $provider, string $key): ?string
    {
        $stmt = Database::pdo()->prepare('SELECT response FROM mt_api_cache WHERE hash = ? AND expires_at > NOW()');
        $stmt->execute([self::hash($provider, $key)]);
        $val = $stmt->fetchColumn();
        return $val === false ? null : (string) $val;
    }

    public static function put(string $provider, string $key, string $response, int $ttlSeconds): void
    {
        Database::pdo()->prepare(
            'REPLACE INTO mt_api_cache (hash, provider, response, expires_at) VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL ? SECOND))'
        )->execute([self::hash($provider, $key), $provider, $response, $ttlSeconds]);
        if (random_int(1, 50) === 1) {
            Database::pdo()->exec('DELETE FROM mt_api_cache WHERE expires_at < NOW()');
        }
    }

    private static function hash(string $provider, string $key): string
    {
        return sha1($provider . '|' . $key);
    }
}
