<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Core\Database;
use App\Services\Mail\Mail;

/** Registration, e-mail verification, password reset, profile and saved planner defaults. */
final class Accounts
{
    public const MIN_PASSWORD = 10;
    private const VERIFY_TTL = 7 * 86400;
    private const RESET_TTL = 3600;

    public static function findByEmail(string $email): ?array
    {
        return self::row('SELECT * FROM mt_users WHERE email = ?', [mb_strtolower(trim($email))]);
    }

    public static function passwordProblem(string $password): ?string
    {
        if (mb_strlen($password) < self::MIN_PASSWORD) {
            return 'Heslo musí mít aspoň ' . self::MIN_PASSWORD . ' znaků.';
        }
        // bcrypt ignores everything after 72 bytes.
        return strlen($password) > 72 ? 'Heslo je příliš dlouhé.' : null;
    }

    /** Null when the e-mail is already taken. */
    public static function create(string $email, string $password, string $name): ?int
    {
        try {
            self::run('INSERT INTO mt_users (email, password_hash, name) VALUES (?, ?, ?)',
                [mb_strtolower(trim($email)), password_hash($password, PASSWORD_DEFAULT), $name]);
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000') {
                return null;
            }
            throw $e;
        }
        return (int) Database::pdo()->lastInsertId();
    }

    public static function sendVerification(int $id, string $email): bool
    {
        $link = absolute_url('/overit-email/' . self::issueToken($id, 'verify', self::VERIFY_TTL));
        return Mail::send($email, 'Moto Trips: potvrď svůj e-mail',
            "Ahoj,\n\npotvrď prosím svůj e-mail kliknutím na odkaz:\n$link\n\nOdkaz platí 7 dní. Pokud sis účet v Moto Trips nezakládal(a), zprávu ignoruj.\n\nMoto Trips\n" . absolute_url('/') . "\n");
    }

    public static function sendReset(int $id, string $email): bool
    {
        $link = absolute_url('/nove-heslo/' . self::issueToken($id, 'reset', self::RESET_TTL));
        return Mail::send($email, 'Moto Trips: nové heslo',
            "Ahoj,\n\nnové heslo si nastavíš tady:\n$link\n\nOdkaz platí hodinu. Pokud sis o nové heslo nežádal(a), nemusíš nic dělat.\n\nMoto Trips\n" . absolute_url('/') . "\n");
    }

    public static function markVerified(int $id): void
    {
        self::run('UPDATE mt_users SET email_verified_at = NOW() WHERE id = ? AND email_verified_at IS NULL', [$id]);
    }

    /** A new password also signs out every other device (see Auth::fingerprint). */
    public static function setPassword(int $id, string $password): void
    {
        self::run('UPDATE mt_users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $id]);
        self::run("DELETE FROM mt_user_tokens WHERE user_id = ? AND type = 'reset'", [$id]);
    }

    public static function updateProfile(int $id, string $name, string $bike): void
    {
        self::run('UPDATE mt_users SET name = ?, bike = ? WHERE id = ?', [$name, $bike, $id]);
    }

    /** Planner defaults, saved with every generated trip. Null forgets them. */
    public static function saveSettings(int $id, ?array $settings): void
    {
        self::run('UPDATE mt_users SET settings = ? WHERE id = ?',
            [$settings === null ? null : json_encode($settings, JSON_UNESCAPED_UNICODE), $id]);
    }

    /** Trips, votes and ratings go with the account (foreign keys). */
    public static function delete(int $id): void
    {
        self::run('DELETE FROM mt_users WHERE id = ?', [$id]);
    }

    // ---------------------------------------------------------------- tokens

    /** @return string "selector.validator"; only the hash of the validator is stored */
    public static function issueToken(int $userId, string $type, int $ttl): string
    {
        $selector = bin2hex(random_bytes(12));
        $validator = bin2hex(random_bytes(32));
        self::run('DELETE FROM mt_user_tokens WHERE (user_id = ? AND type = ?) OR expires_at < NOW()', [$userId, $type]);
        self::run('INSERT INTO mt_user_tokens (selector, user_id, type, validator_hash, expires_at) VALUES (?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? SECOND))',
            [$selector, $userId, $type, hash('sha256', $validator), $ttl]);
        return "$selector.$validator";
    }

    /** User id the token belongs to, or null. A token is deleted once used ($consume). */
    public static function checkToken(string $raw, string $type, bool $consume): ?int
    {
        if (!preg_match('/^([a-f0-9]{24})\.([a-f0-9]{64})$/', $raw, $m)) {
            return null;
        }
        $row = self::row('SELECT user_id, validator_hash FROM mt_user_tokens WHERE selector = ? AND type = ? AND expires_at > NOW()', [$m[1], $type]);
        if ($row === null || !hash_equals($row['validator_hash'], hash('sha256', $m[2]))) {
            return null;
        }
        if ($consume) {
            self::run('DELETE FROM mt_user_tokens WHERE selector = ?', [$m[1]]);
        }
        return (int) $row['user_id'];
    }

    private static function run(string $sql, array $params): void
    {
        Database::pdo()->prepare($sql)->execute($params);
    }

    private static function row(string $sql, array $params): ?array
    {
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetch() ?: null;
    }
}
