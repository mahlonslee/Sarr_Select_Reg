<?php

declare(strict_types=1);

/**
 * Check the data for problems and print a report. Changes nothing.
 *
 * Usage (from the project folder):
 *   C:\xampp\php\php.exe tools\check-integrity.php          check, list up to 20 problems per check
 *   C:\xampp\php\php.exe tools\check-integrity.php --all    the same, listing every problem
 *   C:\xampp\php\php.exe tools\check-integrity.php --help   show this text
 *
 * Exits with 0 when nothing was found, 1 when something was found, and 2
 * when the check could not run or the command was not understood.
 *
 * The database named in the settings ('database.path') is opened READ-ONLY;
 * D161 point 13 allows this one tool to open the real database that way
 * (every change still goes through tools\migrate.php). The photo folder is
 * 'paths.photos'. With the test site "beside", set SARRREG_TEST_SITE=1 to
 * check the test copy instead.
 *
 * Nothing found here is repaired: a problem is looked into and fixed by hand
 * or by a migration. The checks are in SarrSelectReg\Integrity\IntegrityCheck.
 */

use SarrSelectReg\Integrity\IntegrityCheck;

if (PHP_SAPI !== 'cli') {
    exit('Run this from the command line.');
}

/** @var \SarrSelectReg\Core\App $app */
$app = require dirname(__DIR__) . '/bootstrap.php';

const SHOWN_PER_CHECK = 20;

$usage = <<<'TEXT'
    Check the data for problems and print a report. Changes nothing.

      tools\check-integrity.php          check, list up to 20 problems per check
      tools\check-integrity.php --all    list every problem
      tools\check-integrity.php --help   show this text

    Exit code: 0 nothing found, 1 something found, 2 could not run.

    TEXT;

$arguments = array_slice($argv, 1);
if (in_array('--help', $arguments, true) || in_array('-h', $arguments, true)) {
    echo $usage;
    exit(0);
}
$unknown = array_diff($arguments, ['--all']);
if ($unknown !== []) {
    fwrite(STDERR, 'Not understood: ' . implode(' ', $unknown) . PHP_EOL . $usage);
    exit(2);
}
$showAll = in_array('--all', $arguments, true);

$databasePath = (string) $app->config()->require('database.path');
$photoFolder = (string) $app->config()->require('paths.photos');

try {
    $findings = IntegrityCheck::open($databasePath, $photoFolder)->run();
} catch (Throwable $error) {
    fwrite(STDERR, 'The check could not run: ' . $error->getMessage() . PHP_EOL);
    exit(2);
}

echo 'Integrity check of ' . $databasePath . PHP_EOL;
echo 'Photo folder: ' . $photoFolder . PHP_EOL;
echo 'Opened read-only; nothing was changed.' . PHP_EOL . PHP_EOL;

$problemCount = 0;
$failedChecks = 0;
foreach ($findings as $finding) {
    if ($finding->isClean()) {
        echo '  ok      ' . $finding->title . PHP_EOL;
        continue;
    }
    $failedChecks++;
    $problemCount += count($finding->problems);
    echo '  FOUND   ' . $finding->title . ': ' . count($finding->problems) . PHP_EOL;
    $shown = $showAll ? $finding->problems : array_slice($finding->problems, 0, SHOWN_PER_CHECK);
    foreach ($shown as $problem) {
        echo '            - ' . $problem . PHP_EOL;
    }
    if (count($shown) < count($finding->problems)) {
        echo '            ... and ' . (count($finding->problems) - count($shown)) . ' more (--all lists them)' . PHP_EOL;
    }
}

echo PHP_EOL;
if ($problemCount === 0) {
    echo 'Summary: ' . count($findings) . ' checks, nothing found.' . PHP_EOL;
    exit(0);
}
echo sprintf('Summary: %d checks, %d found something; %d problems in all. Nothing was repaired.', count($findings), $failedChecks, $problemCount) . PHP_EOL;
exit(1);
