<?php

declare(strict_types=1);

/**
 * Apply pending database migrations (database/migrations/*.sql).
 *
 * Usage (from the project folder):
 *   C:\xampp\php\php.exe tools\migrate.php status   list applied, pending and changed files
 *   C:\xampp\php\php.exe tools\migrate.php run      apply everything pending
 *
 * Only the exact word "run" changes the database. With nothing typed the tool
 * shows this usage; with anything else (`--help`, a typing slip) it refuses.
 * The rule is in Core\MigrateCommand.
 *
 * Back up storage/database/registry.sqlite before applying migrations to a
 * database that holds real records.
 *
 * To migrate the test copy while it is "beside" the real site, set
 * SARRREG_TEST_SITE=1 first. With the variable set and no test copy on, every
 * command here ("status" too) is refused with exit code 1 and nothing is read
 * or changed: bootstrap.php stops it (Core\TestSiteNotOnException).
 */

use SarrSelectReg\Core\MigrateCommand;
use SarrSelectReg\Core\Migrator;

if (PHP_SAPI !== 'cli') {
    exit('Run this from the command line.');
}

/** @var \SarrSelectReg\Core\App $app */
$app = require dirname(__DIR__) . '/bootstrap.php';

$command = MigrateCommand::from(array_slice($argv, 1));

if ($command === MigrateCommand::USAGE) {
    echo MigrateCommand::usage();
    exit(0);
}

if ($command === MigrateCommand::REFUSED) {
    fwrite(STDERR, 'Not understood, so nothing was applied.' . PHP_EOL . MigrateCommand::usage());
    exit(2);
}

$migrator = new Migrator($app->db(), (string) $app->config()->require('paths.migrations'));

if ($command === MigrateCommand::STATUS) {
    foreach ($migrator->applied() as $file) {
        echo "  applied  $file" . PHP_EOL;
    }
    foreach ($migrator->pending() as $file) {
        echo "  PENDING  $file" . PHP_EOL;
    }
    foreach ($migrator->changed() as $file) {
        echo "  CHANGED  $file (edited or missing since it was applied; migrations will not run)" . PHP_EOL;
    }
    exit(0);
}

try {
    $applied = $migrator->migrate();
} catch (RuntimeException $error) {
    // A misnamed file, or an applied file that was changed: say why and stop.
    fwrite(STDERR, 'Stopped: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}

if ($applied === []) {
    echo 'Nothing to do: the database is up to date.' . PHP_EOL;
    exit(0);
}

foreach ($applied as $file) {
    echo "Applied $file" . PHP_EOL;
}
echo 'Done.' . PHP_EOL;
