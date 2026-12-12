<?php

declare(strict_types=1);

namespace SarrSelectReg\Backups;

/**
 * What BackupRestorer::restore() did: which backup went where, how many files
 * were restored against how many the backup holds, and what the checks of the
 * restored copy found wrong. Read-only.
 */
final class RestoreResult
{
    /**
     * @param string       $backupName    the backup that was restored
     * @param string       $target        the folder it was restored into (full path, '/')
     * @param string       $databasePath  the restored database file
     * @param int          $expectedFiles the files the backup's manifest lists
     * @param int          $restoredFiles the files now in the target
     * @param string|null  $lastMigration the last migration the restored database had reached
     * @param list<string> $problems      what the checks found wrong; empty when the restore is sound
     */
    public function __construct(
        public readonly string $backupName,
        public readonly string $target,
        public readonly string $databasePath,
        public readonly int $expectedFiles,
        public readonly int $restoredFiles,
        public readonly ?string $lastMigration,
        public readonly array $problems
    ) {
    }

    /** True when every file came back unchanged and the restored database opened and passed its checks. */
    public function isSound(): bool
    {
        return $this->problems === [];
    }
}
