<?php

// ══════════════════════════════════════════════════════════════════
//  tests/bootstrap.php
//
//  Starts the test run - and refuses to start it twice at once.
//
//  Why: every test uses ONE shared test database. Two runs at the same
//  time (two command windows) would fight over the same rows and give
//  false failures. This takes a lock first; a second run stops at once
//  with a plain message. The lock is released automatically when the
//  run ends or crashes, so it can never get stuck.
// ══════════════════════════════════════════════════════════════════

require __DIR__.'/../vendor/autoload.php';

$lockPath = __DIR__.'/../storage/framework/test-suite.lock';

if (! is_dir(dirname($lockPath))) {
    @mkdir(dirname($lockPath), 0777, true);
}

$GLOBALS['__zavero_test_suite_lock'] = @fopen($lockPath, 'c');

if ($GLOBALS['__zavero_test_suite_lock'] !== false
    && ! flock($GLOBALS['__zavero_test_suite_lock'], LOCK_EX | LOCK_NB)) {
    fwrite(STDERR, "\n  STOP: another test run is already in progress on this computer.\n"
        ."  Wait for it to finish (or close its window), then run again.\n\n");
    exit(1);
}
