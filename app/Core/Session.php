<?php

declare(strict_types=1);

namespace App\Core;

final class Session
{
    public const REMEMBER_SECONDS = 2592000;
    public const NAME = 'mt_session';

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $dir = dirname(__DIR__, 2) . '/storage/sessions';
        if (!is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        // Shared hosting purges the default session dir after ~24 min; keep our own for "remember me".
        ini_set('session.save_path', $dir);
        ini_set('session.gc_maxlifetime', (string) self::REMEMBER_SECONDS);
        // Some hostings switch the clean-up off and rely on a cron that does not know our directory.
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '200');
        ini_set('session.use_strict_mode', '1');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => (config('base') ?: '') . '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure'   => is_https(),
        ]);
        session_name(self::NAME);
        session_start();
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function forget(string $key): void
    {
        unset($_SESSION[$key]);
    }

    /** Saves and unlocks the session, so a slow request does not block the visitor's other requests. */
    public static function close(): void
    {
        session_write_close();
    }

    public static function regenerate(): void
    {
        session_regenerate_id(true);
    }

    public static function remember(): void
    {
        $p = session_get_cookie_params();
        setcookie(session_name(), (string) session_id(), [
            'expires'  => time() + self::REMEMBER_SECONDS,
            'path'     => $p['path'],
            'httponly' => true,
            'samesite' => 'Lax',
            'secure'   => $p['secure'],
        ]);
    }

    public static function destroy(): void
    {
        $_SESSION = [];
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        session_destroy();
    }
}
