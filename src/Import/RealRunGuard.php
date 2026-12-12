<?php

declare(strict_types=1);

namespace SarrSelectReg\Import;

use SarrSelectReg\Backups\Backup;
use SarrSelectReg\Core\TestEnvironment;
use SarrSelectReg\Users\User;

/**
 * The safeguards of the real run (tools\import-sheet.php --real), the one
 * written exception to the rule that only tools\migrate.php changes the real
 * database (DECISIONS D163 (11); IMPORT_PLAN.md section 5, "The real run",
 * point 4). The run is refused unless every one of these holds:
 *
 *   1. the file and sheet were rehearsed: imported whole on the test copy with
 *      nothing refused or failed (RehearsalRecords), and the rehearsal had as
 *      many rows as the file has now. The fingerprint is the file's bytes, so
 *      a sheet changed after its rehearsal is refused;
 *   2. the newest data backup (tools\backup.php make) is of the real data,
 *      verified, and made less than BACKUP_MINUTES ago;
 *   3. --holder names an Admin's account that can sign in: the owner's own
 *      (DECISIONS D165);
 *   4. the confirming words, confirmWords(), were typed exactly.
 *
 * Before any of that, placeRefusal() checks where the tool is pointed:
 * without --real only ever the test copy; with --real only the real
 * database, with the test copy off and SARRREG_TEST_SITE unset.
 * Nothing here writes anything; the tool hands everything in.
 */
final class RealRunGuard
{
    /** How old, at most, the backup made before the real run may be. */
    public const BACKUP_MINUTES = 10;

    /**
     * Why the tool may not run against the database it is configured with,
     * or null when it may.
     *
     * @param string $databasePath 'database.path' as the tool's own Config gives it
     */
    public static function placeRefusal(TestEnvironment $testEnvironment, string $databasePath, bool $real): ?string
    {
        if (!$real) {
            $refusal = $testEnvironment->refusalToWrite($databasePath);

            return $refusal === null ? null : $refusal . ' Without --real this tool never writes to the real database.';
        }
        if (TestEnvironment::forTestSite() || $testEnvironment->isOn() || $testEnvironment->isBeside()) {
            return 'with --real the test copy must be off ("tools\\test-env.php off") and '
                . TestEnvironment::SITE_VARIABLE . ' unset.';
        }
        if (!TestEnvironment::samePath($databasePath, $testEnvironment->realDatabasePath())) {
            return 'with --real the configured database must be the real one (it is ' . $databasePath . ').';
        }

        return null;
    }

    /** The words to type to go ahead, naming the number of rows. */
    public static function confirmWords(int $rowCount): string
    {
        return 'IMPORT ' . $rowCount . ' ROWS INTO THE REAL DATABASE';
    }

    /**
     * Why the real run may not go ahead: an empty list when it may.
     *
     * @param array{rows: int, made_at: string}|null $rehearsal what RehearsalRecords::find() gave
     * @param string                                  $now       UTC, 'Y-m-d H:i:s'
     * @return list<string>
     */
    public static function refusals(
        ?array $rehearsal,
        int $rowCount,
        ?Backup $newestBackup,
        bool $backupsAreOfRealData,
        ?User $holder,
        string $typed,
        string $now
    ): array {
        $refusals = [];

        if ($rehearsal === null) {
            $refusals[] = 'This file and sheet were never rehearsed: run the tool on the test copy with --rows=all first, '
                . 'with nothing refused or failed. A file changed since its rehearsal counts as a new file.';
        } elseif ((int) $rehearsal['rows'] !== $rowCount) {
            $refusals[] = 'The rehearsal had ' . $rehearsal['rows'] . ' rows; the file has ' . $rowCount . ' now.';
        }

        if (!$backupsAreOfRealData) {
            $refusals[] = 'The backups are not of the real data (the site is on the test copy).';
        } elseif ($newestBackup === null) {
            $refusals[] = 'There is no data backup: run tools\\backup.php make first.';
        } elseif (!$newestBackup->isVerified()) {
            $refusals[] = 'The newest backup, ' . $newestBackup->name . ', is not verified: run tools\\backup.php make again.';
        } elseif (strtotime($now . ' UTC') - strtotime($newestBackup->madeAt() . ' UTC') > self::BACKUP_MINUTES * 60) {
            $refusals[] = 'The newest backup, ' . $newestBackup->name . ', is more than ' . self::BACKUP_MINUTES
                . ' minutes old: run tools\\backup.php make again just before the import.';
        }

        if ($holder === null) {
            $refusals[] = 'Name the owner\'s own account with --holder=EMAIL.';
        } elseif (!$holder->isAdmin() || !$holder->canSignIn()) {
            $refusals[] = 'The holder ' . $holder->email . ' is not an Admin who can sign in: the real import goes into the owner\'s own account.';
        }

        if ($typed !== self::confirmWords($rowCount)) {
            $refusals[] = 'The confirming words were not typed as asked ("' . self::confirmWords($rowCount) . '").';
        }

        return $refusals;
    }
}
