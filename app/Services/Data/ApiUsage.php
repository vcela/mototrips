<?php

declare(strict_types=1);

namespace App\Services\Data;

use App\Core\Database;

final class ApiUsage
{
    public const DAILY_LIMITS = ['ors' => 1900, 'mapy' => 2000];

    public static function add(string $provider, int $calls = 1): void
    {
        Database::pdo()->prepare(
            'INSERT INTO mt_api_usage (provider, day, calls) VALUES (?, CURDATE(), ?) ON DUPLICATE KEY UPDATE calls = calls + VALUES(calls)'
        )->execute([$provider, $calls]);
    }

    public static function today(string $provider): int
    {
        $stmt = Database::pdo()->prepare('SELECT calls FROM mt_api_usage WHERE provider = ? AND day = CURDATE()');
        $stmt->execute([$provider]);
        return (int) $stmt->fetchColumn();
    }

    public static function remaining(string $provider): int
    {
        return max(0, (self::DAILY_LIMITS[$provider] ?? PHP_INT_MAX) - self::today($provider));
    }
}
