<?php

declare(strict_types=1);

namespace App\Services\Data;

use App\Core\Database;

/** Applies migrations/*.sql that have not run yet. Used by bin/migrate.php and by the button on /sprava. */
final class Migrator
{
    /** @return list<string> file names */
    public static function pending(): array
    {
        $db = Database::pdo();
        $db->exec('CREATE TABLE IF NOT EXISTS mt_migrations (name VARCHAR(120) PRIMARY KEY, applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $done = $db->query('SELECT name FROM mt_migrations')->fetchAll(\PDO::FETCH_COLUMN);
        $files = array_map('basename', glob(APP_ROOT . '/migrations/*.sql') ?: []);
        sort($files);
        return array_values(array_diff($files, $done));
    }

    /** @return list<string> applied file names; stops with an exception at the first failure */
    public static function run(): array
    {
        $db = Database::pdo();
        $pending = self::pending();
        foreach ($pending as $name) {
            $sql = (string) preg_replace('/^\s*--.*$/m', '', (string) file_get_contents(APP_ROOT . '/migrations/' . $name));
            foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
                $db->exec($statement);
            }
            $db->prepare('INSERT INTO mt_migrations (name) VALUES (?)')->execute([$name]);
        }
        return $pending;
    }
}
