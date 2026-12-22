<?php

declare(strict_types=1);

namespace App\Core;

final class Env
{
    /** Loads `.env`, then `.env.local` (per-machine overrides, never deployed). */
    public static function load(string $path): void
    {
        self::loadFile($path);
        self::loadFile($path . '.local');
    }

    private static function loadFile(string $path): void
    {
        if (!is_file($path)) {
            return;
        }
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                continue;
            }
            [$key, $val] = array_map('trim', explode('=', $line, 2));
            if (strlen($val) >= 2 && ($val[0] === '"' || $val[0] === "'") && $val[-1] === $val[0]) {
                $val = substr($val, 1, -1);
            }
            $_ENV[$key] = $val;
        }
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        $val = $_ENV[$key] ?? getenv($key);
        return ($val === false || $val === null || $val === '') ? $default : (string) $val;
    }

    public static function has(string $key): bool
    {
        return array_key_exists($key, $_ENV) || getenv($key) !== false;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $val = self::get($key);
        return $val === null ? $default : in_array(strtolower($val), ['1', 'true', 'yes', 'on'], true);
    }
}
