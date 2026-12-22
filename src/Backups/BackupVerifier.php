<?php

declare(strict_types=1);

namespace SarrSelectReg\Backups;

/**
 * Checks that one backup is whole and can be trusted for a restore.
 *
 * Five checks, all inside the backup's own folder:
 *   1. every file listed is there, with the same size and SHA-256 fingerprint,
 *      and no file is there that is not listed;
 *   2. the database copy passes SQLite's own check (PRAGMA integrity_check);
 *   3. no row in it points at a row that does not exist (PRAGMA foreign_key_check);
 *   4. each table holds the number of rows the manifest says;
 *   5. the two files of every photo in the database are in the backup. The
 *      manifest cannot show this: it lists what was copied, so a photo folder
 *      that was missing or empty when the backup was made leaves no trace in it.
 *
 * It only reads. Every problem found is returned as a sentence that can be
 * shown to the owner as it is; an empty list means the backup verified.
 */
final class BackupVerifier
{
    /** How many missing photo files are named; the rest are only counted. */
    private const MISSING_PHOTOS_NAMED = 3;

    /**
     * @param string $backupFolder the folder of one backup
     * @return list<string> what is wrong; empty when nothing is
     */
    public function check(string $backupFolder): array
    {
        try {
            $manifest = BackupManifest::read($backupFolder);
        } catch (BackupException $error) {
            // Without the manifest there is nothing to compare the files with.
            return [$error->getMessage()];
        }

        return array_merge(
            $this->fileProblems($backupFolder, $manifest),
            $this->databaseProblems($backupFolder, $manifest)
        );
    }

    /** @return list<string> */
    private function fileProblems(string $backupFolder, BackupManifest $manifest): array
    {
        $problems = [];

        foreach ($manifest->files as $name => $expected) {
            $path = $backupFolder . '/' . $name;
            if (!is_file($path)) {
                $problems[] = "A file is missing: $name.";
                continue;
            }
            $bytes = (int) filesize($path);
            if ($bytes !== $expected['bytes']) {
                $problems[] = "A file has changed since the backup was made: $name is $bytes bytes, the manifest says {$expected['bytes']}.";
                continue;
            }
            if (!hash_equals($expected['sha256'], (string) hash_file('sha256', $path))) {
                $problems[] = "A file has changed since the backup was made: the contents of $name no longer match its fingerprint in the manifest.";
            }
        }

        foreach (BackupManifest::dataFiles($backupFolder) as $name) {
            if (!isset($manifest->files[$name])) {
                $problems[] = "A file is in the backup that the manifest does not list: $name.";
            }
        }

        return $problems;
    }

    /**
     * The checks made by opening the database copy. They are made even when
     * the file's fingerprint is wrong, so the result says how badly it is hurt.
     *
     * @return list<string>
     */
    private function databaseProblems(string $backupFolder, BackupManifest $manifest): array
    {
        $path = $backupFolder . '/' . BackupManifest::DATABASE_FILE;
        if (!is_file($path)) {
            return isset($manifest->files[BackupManifest::DATABASE_FILE])
                ? [] // already reported as a missing file
                : ['The backup holds no database copy (' . BackupManifest::DATABASE_FILE . ').'];
        }

        try {
            $copy = SnapshotDatabase::open($path);
            $problems = [];
            foreach ($copy->integrityProblems() as $line) {
                $problems[] = "The database copy is damaged (integrity check): $line.";
            }
            foreach ($copy->brokenLinks() as $line) {
                $problems[] = "The database copy has a broken link (foreign key check): $line.";
            }

            return array_merge(
                $problems,
                $this->rowCountProblems($copy->rowCounts(), $manifest->rowCounts),
                $this->missingPhotoProblems($copy->photoFileNames(), $manifest)
            );
        } catch (\PDOException $error) {
            return ['The database copy is damaged: SQLite cannot read it (' . $error->getMessage() . ').'];
        }
    }

    /**
     * Photo files the database needs that were never copied into the backup.
     * One sentence for all of them, because a missing folder means every photo.
     * (A file the manifest lists and the folder lacks is fileProblems()' to report.)
     *
     * @param list<string> $needed
     * @return list<string>
     */
    private function missingPhotoProblems(array $needed, BackupManifest $manifest): array
    {
        $missing = array_values(array_filter(
            $needed,
            static fn (string $file): bool => !isset($manifest->files[BackupManifest::PHOTO_FOLDER . '/' . $file])
        ));
        if ($missing === []) {
            return [];
        }

        $named = implode(', ', array_slice($missing, 0, self::MISSING_PHOTOS_NAMED));
        $more = count($missing) > self::MISSING_PHOTOS_NAMED ? ' and others' : '';

        return [sprintf(
            'Photos are missing: the database needs %d photo files and %d of them were not in the photo folder when the backup was made (%s%s).',
            count($needed),
            count($missing),
            $named,
            $more
        )];
    }

    /**
     * @param array<string, int> $actual
     * @param array<string, int> $expected
     * @return list<string>
     */
    private function rowCountProblems(array $actual, array $expected): array
    {
        $problems = [];
        foreach ($expected as $table => $rows) {
            if (!array_key_exists($table, $actual)) {
                $problems[] = "The table $table is missing from the database copy.";
            } elseif ($actual[$table] !== $rows) {
                $problems[] = "The table $table holds {$actual[$table]} rows; the manifest says $rows.";
            }
        }
        foreach (array_diff_key($actual, $expected) as $table => $rows) {
            $problems[] = "The database copy has a table the manifest does not list: $table.";
        }

        return $problems;
    }
}
