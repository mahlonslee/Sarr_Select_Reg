<?php

declare(strict_types=1);

namespace SarrSelectReg\Backups;

/**
 * Restores one backup into a new, empty folder that the caller names, and
 * checks what it restored. It never touches the live site: it refuses a
 * target folder inside the site folder or inside any other folder it is told
 * to keep out of (the database's, the photos', the backups'), and it refuses
 * a target that already holds anything, so it can never write over a file.
 *
 * What the target folder holds afterwards, laid out as the site's storage
 * folder is, ready to be copied into place by the steps of
 * docs/RESTORE_RUNBOOK.md:
 *
 *   <target>/
 *       database/registry.sqlite   the backup's database copy
 *       photos/                    the backup's photo files
 *
 * Steps:
 *   1. the target is checked (absolute, outside the protected folders, empty);
 *   2. the backup is verified (BackupService::verify) and refused if it fails;
 *   3. its files are copied;
 *   4. the copies are checked: the file count and every file's fingerprint
 *      against the manifest, then the restored database is opened, read-only,
 *      for SQLite's integrity check and the row count of each table.
 *
 * The result (RestoreResult) lists what step 4 found wrong; empty means the
 * restore is sound. Nothing is deleted, here or anywhere: a restore that went
 * wrong is left in the target folder for a person to look at and remove.
 */
final class BackupRestorer
{
    /** The folder inside the target that receives the database copy. */
    public const DATABASE_FOLDER = 'database';

    /**
     * @param BackupService $backups          where the backups are found and verified
     * @param list<string>  $protectedFolders a target may not be one of these or inside one
     * @param string        $databaseFileName the restored database's file name, as the site's is named
     */
    public function __construct(
        private readonly BackupService $backups,
        private readonly array $protectedFolders,
        private readonly string $databaseFileName = 'registry.sqlite'
    ) {
    }

    /**
     * Restore the backup $name into the folder $target.
     *
     * @param string $target a folder that does not exist yet, or is empty; relative to the current folder when not absolute
     * @throws BackupException when the restore is refused (no backup, it fails verify, a bad target) or a copy fails
     */
    public function restore(string $name, string $target): RestoreResult
    {
        $target = $this->checkTarget($target);

        $backup = $this->backups->verify($name); // throws when there is no such backup
        if (!$backup->isVerified() || $backup->manifest === null) {
            throw new BackupException(
                "Nothing was restored: backup $name does not verify, so it cannot be trusted. "
                . 'What is wrong: ' . implode(' ', $backup->problems)
            );
        }

        $source = $this->backups->folder() . DIRECTORY_SEPARATOR . $name;
        $this->copyFiles($source, $target);

        return new RestoreResult(
            $name,
            $target,
            $this->databasePathIn($target),
            count($backup->manifest->files),
            $this->countRestoredFiles($target),
            $backup->manifest->lastMigration,
            $this->checkCopies($target, $backup->manifest)
        );
    }

    /**
     * The target as a full path with '/', once it has passed every rule.
     *
     * @throws BackupException when it may not be used
     */
    public function checkTarget(string $target): string
    {
        if (trim($target) === '') {
            throw new BackupException('Nothing was restored: name the folder to restore into with --to=<folder>.');
        }
        $full = PathCheck::resolve($target);

        foreach ($this->protectedFolders as $protected) {
            if (PathCheck::isSameOrInside($full, PathCheck::resolve($protected))) {
                throw new BackupException(
                    "Nothing was restored: $target is inside the site's folder (or its database, photo or backups folder). "
                    . 'Restore into a folder outside it, for example C:\\xampp\\Sarr_Select_Reg_restore\\<date>.'
                );
            }
        }
        if (is_file($full)) {
            throw new BackupException("Nothing was restored: $target is a file, not a folder.");
        }
        if (is_dir($full) && array_diff(scandir($full) ?: [], ['.', '..']) !== []) {
            throw new BackupException("Nothing was restored: the folder $target is not empty. Name a new or empty folder.");
        }

        return $full;
    }

    /**
     * Copy the backup's data files (the database copy and the photos) into
     * the target. The file list comes from the backup folder itself, which
     * verify has just compared with the manifest; copy() is only ever given
     * a destination that does not exist yet.
     *
     * @throws BackupException when a copy fails; what was copied is left in place
     */
    private function copyFiles(string $source, string $target): void
    {
        foreach ([$target, $target . '/' . self::DATABASE_FOLDER, $target . '/' . BackupManifest::PHOTO_FOLDER] as $folder) {
            if (!is_dir($folder) && !mkdir($folder, 0775, true)) {
                throw new BackupException("Nothing was restored: the folder $folder could not be made.");
            }
        }

        foreach (BackupManifest::dataFiles($source) as $file) {
            $to = $this->restoredPathOf($target, $file);
            if (file_exists($to) || !copy($source . '/' . $file, $to)) {
                throw new BackupException(
                    "The restore stopped: $file could not be copied to $to. "
                    . "The folder $target holds an unfinished restore; delete it before trying again."
                );
            }
        }
    }

    /**
     * Compare the restored files with the manifest and open the restored
     * database. Only reads.
     *
     * @return list<string> what is wrong; empty when nothing is
     */
    private function checkCopies(string $target, BackupManifest $manifest): array
    {
        $problems = [];
        $restored = $this->countRestoredFiles($target);
        if ($restored !== count($manifest->files)) {
            $problems[] = "The target holds $restored files; the backup holds " . count($manifest->files) . '.';
        }
        foreach ($manifest->files as $file => $expected) {
            $path = $this->restoredPathOf($target, $file);
            if (!is_file($path)) {
                $problems[] = "A file was not restored: $file.";
            } elseif (!hash_equals($expected['sha256'], (string) hash_file('sha256', $path))) {
                $problems[] = "A restored file does not match the backup: $file.";
            }
        }

        try {
            $database = SnapshotDatabase::open($this->databasePathIn($target));
            foreach ($database->integrityProblems() as $line) {
                $problems[] = "The restored database is damaged (integrity check): $line.";
            }
            $counts = $database->rowCounts();
            foreach ($manifest->rowCounts as $table => $rows) {
                if (($counts[$table] ?? null) !== $rows) {
                    $problems[] = "The restored table $table holds " . ($counts[$table] ?? 'no') . " rows; the backup says $rows.";
                }
            }
        } catch (\PDOException $error) {
            $problems[] = 'The restored database cannot be opened: ' . $error->getMessage() . '.';
        }

        return $problems;
    }

    /** Where a file of the backup (a manifest path such as 'photos/a.jpg') goes in the target. */
    private function restoredPathOf(string $target, string $file): string
    {
        return $file === BackupManifest::DATABASE_FILE ? $this->databasePathIn($target) : $target . '/' . $file;
    }

    private function databasePathIn(string $target): string
    {
        return $target . '/' . self::DATABASE_FOLDER . '/' . $this->databaseFileName;
    }

    /** The files now in the target's database and photo folders. */
    private function countRestoredFiles(string $target): int
    {
        $count = 0;
        foreach ([self::DATABASE_FOLDER, BackupManifest::PHOTO_FOLDER] as $sub) {
            $folder = $target . '/' . $sub;
            foreach (is_dir($folder) ? scandir($folder) : [] as $entry) {
                $count += is_file($folder . '/' . $entry) ? 1 : 0;
            }
        }

        return $count;
    }
}
