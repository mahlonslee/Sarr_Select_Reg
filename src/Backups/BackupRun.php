<?php

declare(strict_types=1);

namespace SarrSelectReg\Backups;

/**
 * What happened when a backup was made: the new backup (already verified, see
 * Backup::isVerified()), the older backups that were removed to keep within
 * the limit, and how long it all took.
 */
final class BackupRun
{
    /**
     * @param list<string> $removed names of the older backups that were removed
     * @param float        $seconds time taken to copy and verify
     */
    public function __construct(
        public readonly Backup $backup,
        public readonly array $removed,
        public readonly float $seconds
    ) {
    }
}
