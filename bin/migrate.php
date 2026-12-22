<?php

declare(strict_types=1);

// Usage: php bin/migrate.php  — applies migrations/*.sql that have not run yet.
// On the server use the button on /sprava instead.

use App\Services\Data\Migrator;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__ . '/../app/bootstrap.php';

foreach (Migrator::run() as $name) {
    echo "Applied $name\n";
}
echo "Database is up to date.\n";
