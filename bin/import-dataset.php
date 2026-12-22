<?php

declare(strict_types=1);

// Usage: php bin/import-dataset.php [dir]  — loads segments.csv and pois.csv from tools/osm-import output
// (default storage/dataset) and replaces the current road segments and POIs.

use App\Core\Database;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__ . '/../app/bootstrap.php';

$dir = rtrim($argv[1] ?? APP_ROOT . '/storage/dataset', '/\\');
$db = Database::pdo();

$load = static function (string $file, string $table, array $columns, callable $map) use ($db): int {
    $fh = fopen($file, 'rb');
    if ($fh === false) {
        throw new RuntimeException("Cannot open $file");
    }
    $header = fgetcsv($fh, escape: '');
    $placeholders = '(' . implode(',', array_fill(0, count($columns), '?')) . ')';
    $db->beginTransaction();
    $db->exec("DELETE FROM $table");
    $batch = [];
    $count = 0;
    $flush = static function () use (&$batch, $db, $table, $columns, $placeholders): void {
        if (!$batch) {
            return;
        }
        $sql = "INSERT INTO $table (" . implode(',', $columns) . ') VALUES '
            . implode(',', array_fill(0, count($batch), $placeholders));
        $db->prepare($sql)->execute(array_merge(...$batch));
        $batch = [];
    };
    while (($row = fgetcsv($fh, escape: '')) !== false) {
        $batch[] = $map(array_combine($header, $row));
        $count++;
        if (count($batch) >= 300) {
            $flush();
        }
    }
    $flush();
    $db->commit();
    fclose($fh);
    return $count;
};

$segCols = ['name', 'ref', 'highway', 'way_ids', 'length_m', 'curvature', 'curvy_per_km', 'urban_share', 'fun_score',
    'oneway', 'start_lat', 'start_lng', 'end_lat', 'end_lng', 'mid_lat', 'mid_lng', 'min_lat', 'max_lat', 'min_lng',
    'max_lng', 'geometry'];
$n = $load("$dir/segments.csv", 'mt_road_segments', $segCols,
    static fn (array $r): array => array_map(static fn (string $c) => $r[$c], $segCols));
echo "Segments: $n\n";

$poiCols = ['osm_id', 'type', 'name', 'lat', 'lng', 'ele', 'quality', 'wikidata', 'website'];
$n = $load("$dir/pois.csv", 'mt_pois', $poiCols, static function (array $r) use ($poiCols): array {
    $r['ele'] = $r['ele'] === '' ? null : (int) $r['ele'];
    $r['website'] = mb_substr($r['website'], 0, 255);
    return array_map(static fn (string $c) => $r[$c], $poiCols);
});
echo "POIs: $n\n";
