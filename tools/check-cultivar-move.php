<?php

declare(strict_types=1);

/**
 * Before migration 0065: list the plants at Cultivar or above that it cannot
 * give a cultivar record (D246). Changes nothing.
 *
 * Usage (from the project folder), after installing the code and before
 * tools\migrate.php run:
 *   C:\xampp\php\php.exe tools\check-cultivar-move.php
 *
 * Exits with 0 when the migration can run, 1 when something is to be put
 * right first, and 2 when the check could not run. The database named in the
 * settings ('database.path') is opened read-only. With the test site
 * "beside", set SARRREG_TEST_SITE=1 to check the test copy instead.
 *
 * What it lists is put right on the site as it was BEFORE this code was
 * installed: this code does not run on a database without the migration. Or
 * run the tool against a copy of the database first. The check itself is
 * SarrSelectReg\Integrity\CultivarMoveCheck.
 */

use SarrSelectReg\Integrity\CultivarMoveCheck;

if (PHP_SAPI !== 'cli') {
    exit('Run this from the command line.');
}

/** @var \SarrSelectReg\Core\App $app */
$app = require dirname(__DIR__) . '/bootstrap.php';
$databasePath = (string) $app->config()->require('database.path');

try {
    $check = CultivarMoveCheck::ofFile($databasePath);
} catch (Throwable $error) {
    fwrite(STDERR, 'The check could not run: ' . $error->getMessage() . PHP_EOL);
    exit(2);
}

echo 'Checked ' . $databasePath . ', read-only; nothing was changed.' . PHP_EOL . PHP_EOL;
if ($check === null) {
    echo 'Migration 0065 has been applied already, so there is nothing to check.' . PHP_EOL;
    exit(0);
}

echo "Plants at Cultivar or above: {$check->plants}" . PHP_EOL;
foreach (['To put right first:' => $check->blockers, 'To know (this does not stop the migration):' => $check->notes] as $heading => $lines) {
    if ($lines !== []) {
        echo PHP_EOL . $heading . PHP_EOL . '  - ' . implode(PHP_EOL . '  - ', $lines) . PHP_EOL;
    }
}
echo PHP_EOL . ($check->blockers === [] ? 'The migration can run.' : 'The migration would stop, with nothing changed.') . PHP_EOL;
exit($check->blockers === [] ? 0 : 1);
