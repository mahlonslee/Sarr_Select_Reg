<?php

declare(strict_types=1);

/**
 * Back up the site's data (the database and the photo files) into
 * storage/backups, list the backups, verify one, or restore one into a new
 * folder outside the site.
 *
 * Usage (from the project folder):
 *   C:\xampp\php\php.exe tools\backup.php make            make a backup, verify it, remove the oldest past the limit
 *   C:\xampp\php\php.exe tools\backup.php list            every backup, newest first, with its last verify result
 *   C:\xampp\php\php.exe tools\backup.php verify          verify the newest backup
 *   C:\xampp\php\php.exe tools\backup.php verify <name>   verify one backup, e.g. 2026-12-08_170512
 *   C:\xampp\php\php.exe tools\backup.php restore <name> --to=<folder>
 *                                                     copy one backup into a new or empty folder outside the site
 *   C:\xampp\php\php.exe tools\backup.php --help          this list, with what restore does
 *
 * Exits with 0 when all went well, 1 otherwise (so a scheduled task can tell).
 *
 * The rules are in SarrSelectReg\Backups\BackupService and BackupRestorer;
 * this file only reads the command and prints the result. "restore" never
 * writes into the site: putting the restored files in place is done by hand,
 * as docs/RESTORE_RUNBOOK.md says.
 */

use SarrSelectReg\Backups\Backup;
use SarrSelectReg\Backups\BackupException;
use SarrSelectReg\Backups\BackupRestorer;
use SarrSelectReg\Backups\ByteSize;

if (PHP_SAPI !== 'cli') {
    exit('Run this from the command line.');
}

/** @var \SarrSelectReg\Core\App $app */
$app = require dirname(__DIR__) . '/bootstrap.php';

$service = $app->backupService();
$action = $argv[1] ?? '';

$help = <<<'HELP'
    Usage: tools\backup.php make | list | verify [name] | restore <name> --to=<folder> | --help

      make      make a backup of the database and photos, verify it, remove the oldest past the limit
      list      every backup, newest first, with its last verify result
      verify    verify the newest backup, or the one named
      restore   copy one backup into a new or empty folder OUTSIDE the site, e.g.
                  tools\backup.php restore 2026-12-08_170512 --to=C:\xampp\Sarr_Select_Reg_restore\2026-12-08
                The backup is verified first and refused if it fails. The folder then holds
                database\registry.sqlite and photos\, and both are checked against the backup
                (file count, fingerprints, and that the database opens with the right row counts).
                It never writes into the site's folder or over the real database, and refuses a
                folder that is not empty. Putting the files in place is done by hand:
                docs\RESTORE_RUNBOOK.md, section 4.
    HELP;

/** Print what a verify found; returns the exit code. */
$report = static function (Backup $backup): int {
    if ($backup->isVerified()) {
        echo "Verified {$backup->name}: every file matches the manifest and the database copy is sound." . PHP_EOL;

        return 0;
    }
    fwrite(STDERR, "FAILED: backup {$backup->name} did not verify. Do not rely on it." . PHP_EOL);
    foreach ($backup->problems as $problem) {
        fwrite(STDERR, '  - ' . $problem . PHP_EOL);
    }

    return 1;
};

try {
    switch ($action) {
        case 'make':
            $run = $service->make();
            $manifest = $run->backup->manifest;
            echo "Backup {$run->backup->name} made in " . $app->config()->require('paths.backups') . PHP_EOL;
            if ($manifest !== null) {
                echo '  ' . ByteSize::inWords($manifest->totalBytes()) . ', ' . $manifest->photoFileCount() . ' photo files, '
                    . array_sum($manifest->rowCounts) . ' rows in ' . count($manifest->rowCounts) . ' tables, '
                    . 'database at ' . ($manifest->lastMigration ?? 'no migration') . PHP_EOL;
            }
            echo '  Took ' . number_format($run->seconds, 1) . ' seconds (copy and verify).' . PHP_EOL;
            $exitCode = $report($run->backup);
            foreach ($run->removed as $name) {
                echo "Removed old backup $name (the newest {$service->keep()} are kept)." . PHP_EOL;
            }
            if ($exitCode !== 0) {
                fwrite(STDERR, 'No older backup was removed.' . PHP_EOL);
            }
            exit($exitCode);

        case 'list':
            $backups = $service->all();
            if ($backups === []) {
                echo 'There are no backups yet. Make one with: tools\backup.php make' . PHP_EOL;
                exit(0);
            }
            echo 'Times are UTC. Newest first.' . PHP_EOL;
            foreach ($backups as $backup) {
                $manifest = $backup->manifest;
                echo sprintf(
                    '  %s  %10s  %4s photo files  %s',
                    $backup->name,
                    $manifest === null ? '?' : ByteSize::inWords($manifest->totalBytes()),
                    $manifest === null ? '?' : (string) $manifest->photoFileCount(),
                    $backup->statusWord() . ($backup->checkedAt === null ? '' : ' ' . $backup->checkedAt)
                ) . PHP_EOL;
            }
            exit(0);

        case 'verify':
            $name = $argv[2] ?? $service->newest()?->name;
            if ($name === null) {
                fwrite(STDERR, 'There is no backup to verify.' . PHP_EOL);
                exit(1);
            }
            exit($report($service->verify($name)));

        case 'restore':
            $name = $argv[2] ?? '';
            $target = '';
            foreach (array_slice($argv, 2) as $argument) {
                if (str_starts_with($argument, '--to=')) {
                    $target = substr($argument, strlen('--to='));
                }
            }
            if ($name === '' || str_starts_with($name, '--')) {
                fwrite(STDERR, 'Name the backup to restore: tools\backup.php restore <name> --to=<folder>' . PHP_EOL);
                exit(1);
            }
            $databasePath = (string) $app->config()->require('database.path');
            $restorer = new BackupRestorer($service, [
                dirname(__DIR__), // the site's own folder
                dirname($databasePath),
                (string) $app->config()->require('paths.photos'),
                (string) $app->config()->require('paths.backups'),
            ], basename($databasePath));
            $result = $restorer->restore($name, $target);
            $where = str_replace('/', DIRECTORY_SEPARATOR, $result->target);
            echo "Backup {$result->backupName} restored into $where" . PHP_EOL;
            echo "  {$result->restoredFiles} of {$result->expectedFiles} files, database at "
                . ($result->lastMigration ?? 'no migration') . PHP_EOL;
            if (!$result->isSound()) {
                fwrite(STDERR, 'FAILED: the restored copy does not match the backup. Do not put it in place.' . PHP_EOL);
                foreach ($result->problems as $problem) {
                    fwrite(STDERR, '  - ' . $problem . PHP_EOL);
                }
                exit(1);
            }
            echo '  Checked: every file matches the backup, and the restored database opens and passes its checks.' . PHP_EOL;
            echo '  The site was not touched. To put it in place, follow docs\RESTORE_RUNBOOK.md, section 4.' . PHP_EOL;
            exit(0);

        case '--help':
        case 'help':
            echo $help . PHP_EOL;
            exit(0);

        default:
            fwrite(STDERR, $help . PHP_EOL);
            exit(1);
    }
} catch (BackupException $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
