<?php

declare(strict_types=1);

/**
 * List the varieties the site reads from plant names (D195, batch K3), the
 * same proposals as Admin > Varieties from names. Changes nothing.
 *
 * Usage (from the project folder):
 *   C:\xampp\php\php.exe tools\suggest-varieties.php          the proposals and the unclear names, as text
 *   C:\xampp\php\php.exe tools\suggest-varieties.php --csv    the same as CSV, one row each, for a spreadsheet
 *   C:\xampp\php\php.exe tools\suggest-varieties.php --help   show this text
 *
 * The database named in the settings ('database.path') is never written: it
 * is opened read-only, copied to a temporary file (Backups\SnapshotDatabase),
 * and the copy is brought up to date with the migrations, so the list can be
 * read before 0051 and 0052 are run on the real database. The copy is
 * deleted at the end. With the test site "beside", set SARRREG_TEST_SITE=1
 * to read the test copy instead.
 *
 * Proposals an Admin has struck are left out. Setting a variety is done on
 * the Admin page only, where each one is ticked.
 *
 * Exits with 0 when the list was made and 2 when it could not be.
 */

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Backups\SnapshotDatabase;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\Migrator;
use SarrSelectReg\Plants\ClassificationNameRepository;
use SarrSelectReg\Plants\ClassificationNameService;
use SarrSelectReg\Plants\PlantMakeupRepository;
use SarrSelectReg\Plants\PlantMakeupService;
use SarrSelectReg\Plants\PlantRepository;
use SarrSelectReg\Plants\VarietyMatchRepository;
use SarrSelectReg\Plants\VarietyMatchRow;
use SarrSelectReg\Plants\VarietyMatchService;

if (PHP_SAPI !== 'cli') {
    exit('Run this from the command line.');
}

/** @var \SarrSelectReg\Core\App $app */
$app = require dirname(__DIR__) . '/bootstrap.php';

$usage = <<<'TEXT'
    List the varieties the site reads from plant names. Changes nothing.

      tools\suggest-varieties.php          the proposals and the unclear names, as text
      tools\suggest-varieties.php --csv    the same as CSV, for a spreadsheet
      tools\suggest-varieties.php --help   show this text

    Exit code: 0 the list was made, 2 it could not be.

    TEXT;

$arguments = array_slice($argv, 1);
if (in_array('--help', $arguments, true) || in_array('-h', $arguments, true)) {
    echo $usage;
    exit(0);
}
$unknown = array_diff($arguments, ['--csv']);
if ($unknown !== []) {
    fwrite(STDERR, 'Not understood: ' . implode(' ', $unknown) . PHP_EOL . $usage);
    exit(2);
}
$asCsv = in_array('--csv', $arguments, true);

$databasePath = (string) $app->config()->require('database.path');
$copyPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sarrreg-suggest-varieties-' . getmypid() . '.sqlite';

try {
    if (!is_file($databasePath)) {
        throw new RuntimeException('No database file at ' . $databasePath);
    }
    SnapshotDatabase::open($databasePath)->copyInto($copyPath);
    $copy = new Database($copyPath);
    $migrated = (new Migrator($copy, dirname(__DIR__) . '/database/migrations'))->migrate();

    // Built here rather than through App, because App's database is the real
    // one and this reads only the copy.
    $changeLog = new ChangeLog($copy);
    $makeups = new PlantMakeupService($copy, new PlantMakeupRepository($copy), $changeLog);
    $service = new VarietyMatchService(
        $copy,
        new VarietyMatchRepository($copy),
        $makeups,
        new PlantRepository($copy),
        new ClassificationNameService($copy, new ClassificationNameRepository($copy), $makeups, $changeLog),
        $changeLog
    );
    ['proposals' => $proposals, 'unclear' => $unclear] = $service->rows();
} catch (Throwable $error) {
    fwrite(STDERR, 'The list could not be made: ' . $error->getMessage() . PHP_EOL);
    exit(2);
} finally {
    unset($copy, $service, $makeups, $changeLog);
    foreach ([$copyPath, $copyPath . '-wal', $copyPath . '-shm'] as $file) {
        if (is_file($file)) {
            unlink($file);
        }
    }
}

if ($asCsv) {
    $out = fopen('php://output', 'w');
    fputcsv($out, ['plant', 'name', 'share now', 'proposed', 'how', 'read from', 'why not proposed'], ',', '"', '');
    foreach (array_merge($proposals, $unclear) as $row) {
        \assert($row instanceof VarietyMatchRow);
        $proposal = $row->isProposal();
        fputcsv($out, [
            $row->plantCode(),
            $row->plantName,
            $row->share->label(),
            $proposal ? $row->match()->proposedName() : '',
            $proposal ? $row->match()->strength->label() : '',
            implode(' / ', array_map(static fn ($match): string => $match->evidence, $row->matches)),
            (string) $row->problem(),
        ], ',', '"', '');
    }
    exit(0);
}

echo 'Varieties read from the plant names in ' . $databasePath . PHP_EOL;
echo 'Read from a temporary copy' . ($migrated === [] ? '' : ' brought up to date with ' . implode(', ', $migrated)) . '; nothing was changed.' . PHP_EOL . PHP_EOL;

echo 'Proposals: ' . count($proposals) . PHP_EOL;
foreach ($proposals as $row) {
    $match = $row->match();
    echo sprintf('  %s  %s  ->  %s', $row->plantCode(), $row->share->label(), $match->proposedName()) . PHP_EOL;
    echo sprintf('               read from "%s" (%s) in "%s"', $match->evidence, $match->strength->label(), $row->plantName) . PHP_EOL;
}

echo PHP_EOL . 'Names to settle by hand: ' . count($unclear) . PHP_EOL;
foreach ($unclear as $row) {
    echo sprintf('  %s  %s  %s', $row->plantCode(), $row->share->label(), (string) $row->problem()) . PHP_EOL;
    echo sprintf('               in "%s"', $row->plantName) . PHP_EOL;
}

echo PHP_EOL . 'Set or strike them on Admin > Varieties from names; nothing is set without a tick there.' . PHP_EOL;
exit(0);
