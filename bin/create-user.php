<?php

declare(strict_types=1);

// Usage: php bin/create-user.php email@example.com "Jméno" [owner|user]  — asks for the password.

use App\Core\Database;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__ . '/../app/bootstrap.php';

[$self, $email, $name, $role] = array_pad($argv, 4, null);
if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Usage: php bin/create-user.php email \"Name\" [owner|user]\n");
    exit(1);
}
$role = in_array($role, ['owner', 'user'], true) ? $role : 'owner';

echo 'Heslo (min. 10 znaků): ';
$tty = DIRECTORY_SEPARATOR === '/' && stream_isatty(STDIN);
if ($tty) {
    system('stty -echo');
}
$password = trim((string) fgets(STDIN));
if ($tty) {
    system('stty echo');
}
echo "\n";
if (mb_strlen($password) < 10) {
    fwrite(STDERR, "Heslo je příliš krátké.\n");
    exit(1);
}

$db = Database::pdo();
$stmt = $db->prepare(
    'INSERT INTO mt_users (email, password_hash, name, role) VALUES (?, ?, ?, ?)
     ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), name = VALUES(name), role = VALUES(role)'
);
$stmt->execute([mb_strtolower($email), password_hash($password, PASSWORD_DEFAULT), (string) $name, $role]);
echo "Uživatel $email je uložený.\n";
