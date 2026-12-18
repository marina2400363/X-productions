<?php
// Brings an existing database up to date without touching its data:
//   php database/migrate.php --database=xproductions_test
declare(strict_types=1);

require __DIR__ . '/lib.php';

$database = xp_database_name(xp_options($argv));

try {
    $pdo = xp_admin($database);
    $pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');
    xp_migrate($pdo, $database);
    echo "Done: {$database}\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Migration failed: ' . $e->getMessage() . "\n");
    exit(1);
}
