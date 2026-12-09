<?php

// ══════════════════════════════════════════════════════════════════
//  tests/clone-structure.php
//
//  FALLBACK for the one-time setup. Copies the STRUCTURE (tables and
//  columns - no data at all) of your real database into the test
//  database. Use it only if "php artisan migrate" cannot build the
//  schema from an empty database.
//
//  It only ever WRITES to the test database (its name must contain
//  "test"); your real database is only read.
//
//  Run:  php tests\clone-structure.php
// ══════════════════════════════════════════════════════════════════

require __DIR__.'/support-env.php';

$cfg    = zavero_env();
$source = $cfg['DB_DATABASE'];
$target = getenv('ZAVERO_TEST_DB') ?: 'zavero_service_pro_test';

if (stripos($target, 'test') === false) {
    fwrite(STDERR, "STOP: the target database name must contain the word 'test'.\n");
    exit(1);
}
if ($source === '' || strcasecmp($source, $target) === 0) {
    fwrite(STDERR, "STOP: DB_DATABASE in .env is '{$source}'. It must be your REAL database (not the test one).\n"
        ."Make sure the real database name is in .env and run this again.\n");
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
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');

    // 1. Empty the test database.
    $old = $pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA='{$target}'")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($old as $t) {
        $pdo->exec("DROP TABLE IF EXISTS `{$target}`.`{$t}`");
    }

    // 2. Copy every table's structure.
    $tables = $pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA='{$source}' AND TABLE_TYPE='BASE TABLE'")
        ->fetchAll(PDO::FETCH_COLUMN);
    if (! $tables) {
        throw new RuntimeException("No tables found in '{$source}'.");
    }
    foreach ($tables as $t) {
        $row = $pdo->query("SHOW CREATE TABLE `{$source}`.`{$t}`")->fetch(PDO::FETCH_NUM);
        $sql = $row[1];
        // Drop the source database name if it appears, then create inside the target.
        $pdo->exec("USE `{$target}`");
        $pdo->exec($sql);
    }

    // 3. Copy the list of ran migrations so Laravel knows the schema is complete.
    if (in_array('migrations', $tables, true)) {
        $pdo->exec("INSERT INTO `{$target}`.`migrations` SELECT * FROM `{$source}`.`migrations`");
    }

    $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    echo count($tables)." tables copied from '{$source}' into '{$target}' (structure only, no data).\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Copy failed: '.$e->getMessage()."\n");
    exit(1);
}
