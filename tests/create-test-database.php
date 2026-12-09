<?php

// ══════════════════════════════════════════════════════════════════
//  tests/create-test-database.php
//
//  Creates the EMPTY test database (zavero_service_pro_test) using the
//  same MySQL server, user and password as your normal .env file.
//  Safe to run again: if the database already exists nothing happens.
//
//  Run:  php tests\create-test-database.php
// ══════════════════════════════════════════════════════════════════

require __DIR__.'/support-env.php';

$cfg    = zavero_env();
$target = getenv('ZAVERO_TEST_DB') ?: 'zavero_service_pro_test';

if (stripos($target, 'test') === false) {
    fwrite(STDERR, "STOP: the test database name must contain the word 'test'.\n");
    exit(1);
}

try {
    $pdo = new PDO(
        "mysql:host={$cfg['DB_HOST']};port={$cfg['DB_PORT']}",
        $cfg['DB_USERNAME'],
        $cfg['DB_PASSWORD'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$target}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    echo "Test database '{$target}' is ready.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Could not create the test database: ".$e->getMessage()."\n");
    fwrite(STDERR, "Check DB_HOST / DB_PORT / DB_USERNAME / DB_PASSWORD in your .env file.\n");
    exit(1);
}
