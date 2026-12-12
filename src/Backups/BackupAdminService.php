<?php

declare(strict_types=1);

namespace SarrSelectReg\Backups;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Users\User;

/**
 * What an Admin can do with backups from the site (Admin > Backups): see
 * them, make one, verify one. The backups themselves are BackupService's;
 * this class adds who may, and the change-log entry.
 *
 * Rules:
 * - Only Admins may use these actions.
 * - A backup made here is written to the change log, with who made it. One
 *   made with tools/backup.php is not: that tool only reads the database.
 * - A backup is logged under the number Backup::numberOf() gives its name,
 *   because the change log needs a number for every record.
 * - Verifying is not logged: it changes no record, and its result is kept
 *   with the backup.
 * - Nothing here downloads, deletes or restores a backup. That is done on
 *   the host, by someone who can reach its files.
 */
final class BackupAdminService
{
    /** The kind of record a backup is in the change log (Audit\LoggedKind::Backup). */
    public const ENTITY = 'backup';

    public function __construct(
        private readonly BackupService $backups,
        private readonly ChangeLog $changeLog
    ) {
    }

    /**
     * Every backup, newest first.
     *
     * @return list<Backup>
     */
    public function all(User $actor): array
    {
        self::guardAdmin($actor);

        return $this->backups->all();
    }

    /**
     * Make a backup and log it. A backup that was made but did not verify is
     * logged too, and says so: it is in the folder either way.
     *
     * @throws BackupException when no backup may or can be made; nothing is logged
     */
    public function make(User $actor): BackupRun
    {
        self::guardAdmin($actor);

        $run = $this->backups->make();
        $this->changeLog->record(
            $actor->id,
            'create',
            self::ENTITY,
            Backup::numberOf($run->backup->name),
            null,
            null,
            $run->backup->statusWord(),
            self::describe($run)
        );

        return $run;
    }

    /**
     * Check one backup against its manifest; the result is kept with it.
     *
     * @throws BackupException when there is no backup of that name
     */
    public function verify(User $actor, string $name): Backup
    {
        self::guardAdmin($actor);

        return $this->backups->verify($name);
    }

    /**
     * One backup run in a sentence, for the change log and the page:
     * "4.8 MB, 20 photo files, made in 0.1 seconds. Removed old backup …".
     */
    public static function describe(BackupRun $run): string
    {
        $manifest = $run->backup->manifest;
        $parts = $manifest === null ? [] : [
            ByteSize::inWords($manifest->totalBytes()),
            $manifest->photoFileCount() . ' photo file' . ($manifest->photoFileCount() === 1 ? '' : 's'),
        ];
        $parts[] = 'made in ' . number_format($run->seconds, 1) . ' seconds';
        $text = ucfirst(implode(', ', $parts)) . '.';

        foreach ($run->removed as $name) {
            $text .= " Removed old backup $name.";
        }

        return $text;
    }

    private static function guardAdmin(User $actor): void
    {
        if (!$actor->isAdmin()) {
            throw HttpException::forbidden('Only Admins can work with backups.');
        }
    }
}
