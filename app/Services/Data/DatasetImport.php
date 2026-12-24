<?php

declare(strict_types=1);

namespace App\Services\Data;

use App\Core\Database;

/** Replaces road stretches and places with storage/dataset/mototrips-data.sql.gz (uploaded by FTP). Button on /sprava. */
final class DatasetImport
{
    private const TABLES = ['mt_road_segments', 'mt_pois'];

    public static function file(): string
    {
        return APP_ROOT . '/storage/dataset/mototrips-data.sql.gz';
    }

    /**
     * Runs only the INSERTs into the two data tables and skips everything else in the dump: TRUNCATE and ALTER
     * would commit half-way. One transaction, so after any failure the old data stay.
     *
     * @return array<string,int> rows by table
     */
    public static function run(?string $file = null): array
    {
        $gz = @gzopen($file ?? self::file(), 'rb');
        if ($gz === false) {
            throw new \RuntimeException('Soubor s daty nejde otevřít.');
        }
        $db = Database::pdo();
        $rows = array_fill_keys(self::TABLES, 0);
        $table = null;
        $sql = '';
        $complete = false;
        $db->beginTransaction();
        try {
            foreach (self::TABLES as $t) {
                $db->exec("DELETE FROM $t");
            }
            while (($line = gzgets($gz)) !== false) {
                if ($table === null) {
                    if (preg_match('/^INSERT INTO `(' . implode('|', self::TABLES) . ')` /', $line, $m)) {
                        $table = $m[1];
                    } else {
                        $complete = $complete || str_starts_with($line, '-- Dump completed');
                        continue;
                    }
                }
                $sql .= $line;
                // mariadb-dump puts one row on a line and escapes line breaks inside values.
                if (str_ends_with(rtrim($line), ');')) {
                    $rows[$table] += (int) $db->exec($sql);
                    $table = null;
                    $sql = '';
                }
            }
            if (!$complete || in_array(0, $rows, true)) {
                throw new \RuntimeException('Soubor s daty není celý, nahraj ho znovu.');
            }
            $db->commit();
        } catch (\Throwable $e) {
            $db->inTransaction() && $db->rollBack();
            throw $e;
        } finally {
            gzclose($gz);
        }
        return $rows;
    }
}
