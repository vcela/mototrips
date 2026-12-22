<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Core\Database;
use App\Core\Session;

final class Auth
{
    private const MAX_ATTEMPTS = 6;
    private const WINDOW_MIN = 15;
    private static ?array $user = null;

    public static function user(): ?array
    {
        if (self::$user !== null) {
            return self::$user;
        }
        // Visitors without the cookie get no session, so crawlers do not fill storage/sessions.
        if (session_status() !== PHP_SESSION_ACTIVE && !isset($_COOKIE[Session::NAME])) {
            return null;
        }
        Session::start();
        $id = Session::get('user_id');
        if (!is_int($id)) {
            return null;
        }
        // SELECT *: the owner must be able to log in and run a migration that adds columns.
        $stmt = Database::pdo()->prepare('SELECT * FROM mt_users WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row || !hash_equals(self::fingerprint($row['password_hash']), (string) Session::get('pwf', ''))) {
            return null;
        }
        unset($row['password_hash']);
        $row['id'] = (int) $row['id'];
        $row['verified'] = !empty($row['email_verified_at']) || $row['role'] === 'owner';
        return self::$user = $row;
    }

    public static function isOwner(): bool
    {
        return (self::user()['role'] ?? '') === 'owner';
    }

    /** Ties a session to the current password: changing it signs out every other device. */
    private static function fingerprint(string $hash): string
    {
        return substr(hash('sha256', $hash), 0, 16);
    }

    public static function login(int $id): void
    {
        $db = Database::pdo();
        $db->prepare('UPDATE mt_users SET last_login_at = NOW() WHERE id = ?')->execute([$id]);
        $stmt = $db->prepare('SELECT password_hash FROM mt_users WHERE id = ?');
        $stmt->execute([$id]);
        Session::start();
        Session::regenerate();
        Session::set('user_id', $id);
        Session::set('pwf', self::fingerprint((string) $stmt->fetchColumn()));
        self::$user = null;
    }

    public static function passwordMatches(int $id, string $password): bool
    {
        $stmt = Database::pdo()->prepare('SELECT password_hash FROM mt_users WHERE id = ?');
        $stmt->execute([$id]);
        return password_verify($password, (string) $stmt->fetchColumn());
    }

    /** Counts a failed password towards the lock. */
    public static function fail(string $ip, string $email): void
    {
        Database::pdo()->prepare('INSERT INTO mt_login_attempts (ip, email) VALUES (?, ?)')->execute([$ip, $email]);
    }

    public static function isLocked(string $ip, string $email): bool
    {
        $stmt = Database::pdo()->prepare(
            'SELECT COUNT(*) FROM mt_login_attempts
             WHERE (ip = ? OR email = ?) AND attempted_at > DATE_SUB(NOW(), INTERVAL ' . self::WINDOW_MIN . ' MINUTE)'
        );
        $stmt->execute([$ip, $email]);
        return (int) $stmt->fetchColumn() >= self::MAX_ATTEMPTS;
    }

    public static function attempt(string $email, string $password, string $ip): bool
    {
        $email = mb_strtolower(trim($email));
        $db = Database::pdo();
        $stmt = $db->prepare('SELECT id, password_hash FROM mt_users WHERE email = ?');
        $stmt->execute([$email]);
        $row = $stmt->fetch();
        $hash = $row['password_hash'] ?? '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';
        if (!password_verify($password, $hash) || !$row) {
            self::fail($ip, $email);
            return false;
        }
        if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT)) {
            $db->prepare('UPDATE mt_users SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($password, PASSWORD_DEFAULT), $row['id']]);
        }
        $db->prepare('DELETE FROM mt_login_attempts WHERE ip = ? OR email = ? OR attempted_at < DATE_SUB(NOW(), INTERVAL 1 DAY)')->execute([$ip, $email]);
        self::login((int) $row['id']);
        return true;
    }

    public static function logout(): void
    {
        Session::start();
        Session::destroy();
        self::$user = null;
    }
}
