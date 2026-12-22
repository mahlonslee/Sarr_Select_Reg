<?php

declare(strict_types=1);

namespace SarrSelectReg\Backups;

/**
 * Makes, lists and verifies backups of the site's data: the database and the
 * photo files. The command-line tool (tools/backup.php) and any page that
 * offers backups call this class, so the rules have one copy.
 *
 * One backup is one folder in storage/backups, named after the UTC time it
 * was made:
 *
 *   2026-12-08_170512/
 *       database.sqlite   a complete copy of the database (VACUUM INTO)
 *       photos/           every file of the photo folder
 *       manifest.json     what the backup holds (BackupManifest)
 *       verify.json       the result of the last verify, kept so a list can show it
 *
 * Rules:
 * - The real database and the photo folder are only read. Everything written
 *   goes into the backups folder.
 * - A backup is built in a folder ending ".partial" and renamed when it is
 *   complete, so a list never shows a half-made backup.
 * - Every new backup is verified at once. Only when it verifies are backups
 *   older than the newest $keep removed.
 * - No backup is made while this site is running on the test copy of the
 *   database: a backup must hold the real data, never the copy.
 */
final class BackupService
{
    /** The verify result's file name inside a backup's folder. */
    public const VERIFY_FILE = 'verify.json';

    /**
     * What a backup's name (Backup::NAME_FORMAT) looks like. It ends in \z,
     * not $: in PHP, $ also matches just before a line break at the end.
     */
    private const NAME_PATTERN = '/\A\d{4}-\d{2}-\d{2}_\d{6}\z/';

    /** A backup still being built has this after its name. */
    private const PARTIAL = '.partial';

    /**
     * @param string $databasePath  the database to back up
     * @param string $photoFolder   the folder of photo files to back up
     * @param string $backupsFolder where backups are kept
     * @param int    $keep          how many of the newest backups to keep; 0 keeps them all
     * @param bool   $onTestCopy    true while the site is using the test copy of the database
     */
    public function __construct(
        private readonly string $databasePath,
        private readonly string $photoFolder,
        private readonly string $backupsFolder,
        private readonly int $keep,
        private readonly bool $onTestCopy = false
    ) {
    }

    /**
     * Make a backup, verify it, and, when it verified, remove the backups
     * that are older than the newest $keep.
     *
     * @throws BackupException when no backup may or can be made; nothing is left behind
     */
    public function make(): BackupRun
    {
        $started = microtime(true);
        $this->guardRealData();

        $time = time();
        $name = gmdate(Backup::NAME_FORMAT, $time);
        $folder = $this->folderOf($name);
        $partial = $folder . self::PARTIAL;
        if (is_dir($folder) || is_dir($partial)) {
            throw new BackupException("A backup named $name already exists. Wait a moment and try again.");
        }

        try {
            self::check(
                @mkdir($partial . '/' . BackupManifest::PHOTO_FOLDER, 0775, true),
                'A folder for the backup could not be made'
            );
            // Photos before and after the database, because the site may be in use: a
            // photo taken down meanwhile was copied the first time, and one added
            // meanwhile is copied the second time. Every photo in the database copy
            // then has its files, which the verify asks for.
            $this->copyPhotos($partial . '/' . BackupManifest::PHOTO_FOLDER);
            $this->copyDatabase($partial . '/' . BackupManifest::DATABASE_FILE);
            $this->copyPhotos($partial . '/' . BackupManifest::PHOTO_FOLDER);
            $this->writeManifest($partial, gmdate('Y-m-d H:i:s', $time));
            self::check(@rename($partial, $folder), 'The finished backup could not be given its name');
        } catch (\PDOException $error) {
            throw new BackupException('The database could not be copied: ' . $error->getMessage(), 0, $error);
        } finally {
            // Only still there when something above failed.
            if (is_dir($partial)) {
                $this->removeFolder($partial);
            }
        }

        $backup = $this->verify($name);
        $removed = $backup->isVerified() ? $this->removeOld() : [];

        return new BackupRun($backup, $removed, microtime(true) - $started);
    }

    /**
     * Every backup, newest first. A folder whose manifest cannot be read is
     * listed too (Backup::$manifest is null), so a damaged backup is seen.
     *
     * @return list<Backup>
     */
    public function all(): array
    {
        $names = [];
        foreach (is_dir($this->backupsFolder) ? scandir($this->backupsFolder) : [] as $entry) {
            if (self::isName($entry) && is_dir($this->backupsFolder . '/' . $entry)) {
                $names[] = $entry;
            }
        }
        rsort($names, SORT_STRING);

        return array_map($this->load(...), $names);
    }

    /** The newest backup, or null when there is none. */
    public function newest(): ?Backup
    {
        return $this->all()[0] ?? null;
    }

    /**
     * Whether a text is shaped like a backup's name: a date and a time and
     * nothing else. Every name that comes from outside (a form, the command
     * line) passes this before it is joined to a folder's path, so it can
     * never hold a slash, dots or a line break.
     */
    public static function isName(string $name): bool
    {
        return preg_match(self::NAME_PATTERN, $name) === 1;
    }

    /**
     * One backup by its name.
     *
     * @throws BackupException when there is no such backup
     */
    public function find(string $name): Backup
    {
        // The pattern also keeps a typed name from pointing outside the backups folder.
        if (!self::isName($name) || !is_dir($this->folderOf($name))) {
            throw new BackupException("There is no backup named $name.");
        }

        return $this->load($name);
    }

    /**
     * Check one backup against its manifest (BackupVerifier) and keep the
     * result with it. The backup's data is only read.
     *
     * @throws BackupException when there is no such backup, or the result cannot be kept
     */
    public function verify(string $name): Backup
    {
        $this->find($name);
        $folder = $this->folderOf($name);
        $problems = (new BackupVerifier())->check($folder);

        $result = ['checked_at' => gmdate('Y-m-d H:i:s'), 'ok' => $problems === [], 'problems' => $problems];
        $json = json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
        self::check(
            @file_put_contents($folder . '/' . self::VERIFY_FILE, $json, LOCK_EX) === strlen($json),
            "The result of checking backup $name could not be saved, so do not rely on that backup"
        );

        return $this->load($name);
    }

    /**
     * The names of backups that were started and not finished. One is there
     * while a backup is being made; one that stays was cut off (the request
     * ran out of time, the computer stopped). They are never listed as
     * backups and nothing removes them: someone looks, then deletes by hand.
     *
     * @return list<string> newest first
     */
    public function unfinished(): array
    {
        $names = [];
        foreach (is_dir($this->backupsFolder) ? scandir($this->backupsFolder) : [] as $entry) {
            $name = str_ends_with($entry, self::PARTIAL) ? substr($entry, 0, -strlen(self::PARTIAL)) : '';
            if (self::isName($name) && is_dir($this->backupsFolder . '/' . $entry)) {
                $names[] = $name;
            }
        }
        rsort($names, SORT_STRING);

        return $names;
    }

    /**
     * False while this site is on the test copy of the database, where
     * make() refuses. Lets a page say so before the button is pressed.
     */
    public function backsUpRealData(): bool
    {
        return !$this->onTestCopy;
    }

    /** The folder the backups are kept in, written as the host writes a path. */
    public function folder(): string
    {
        return str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $this->backupsFolder);
    }

    /** How many of the newest backups are kept; 0 means all of them. */
    public function keep(): int
    {
        return max(0, $this->keep);
    }

    /**
     * Refuse when the data that would be copied is not the real data.
     *
     * @throws BackupException
     */
    private function guardRealData(): void
    {
        if ($this->onTestCopy) {
            throw new BackupException(
                'No backup was made: the site is using the test copy of the database, and a backup must hold the real data. '
                . 'Switch the test copy off first (tools\test-env.php off). If the test site is running beside the real one, '
                . 'run this tool in a window where SARRREG_TEST_SITE is not set.'
            );
        }
        if (!is_file($this->databasePath)) {
            throw new BackupException('No backup was made: there is no database at ' . $this->databasePath . '.');
        }
    }

    /**
     * Stop when a file could not be written, most often because the disk is
     * full. PHP only warns; the caller silences the warning with @ and its
     * text is put after $problem here, for the Admin to read.
     *
     * @throws BackupException
     */
    private static function check(bool $done, string $problem): void
    {
        if (!$done) {
            throw new BackupException($problem . '. Is the disk full? ' . (error_get_last()['message'] ?? ''));
        }
    }

    private function copyDatabase(string $newFile): void
    {
        SnapshotDatabase::open($this->databasePath)->copyInto($newFile);
    }

    /**
     * Copy every file of the photo folder that is not in $into yet, or is there
     * with another size. The folder is flat (Photos\PhotoStorage), so folders
     * inside it are not followed. A site with no photos yet has no photo folder;
     * the backup then holds an empty one, and the verify tells that apart from a
     * photo folder that has gone missing.
     */
    private function copyPhotos(string $into): void
    {
        foreach (is_dir($this->photoFolder) ? scandir($this->photoFolder) : [] as $file) {
            $source = $this->photoFolder . '/' . $file;
            $target = $into . '/' . $file;
            // Checked again here: a photo can be deleted while the copy runs.
            if (is_file($source) && (!is_file($target) || filesize($target) !== filesize($source))) {
                self::check(@copy($source, $target), "The photo file $file could not be copied");
            }
        }
    }

    /**
     * Write the manifest from what was copied: the row counts come from the
     * database copy, not the live database, which may have changed since.
     */
    private function writeManifest(string $folder, string $madeAt): void
    {
        $copy = SnapshotDatabase::open($folder . '/' . BackupManifest::DATABASE_FILE);

        (new BackupManifest(
            $madeAt,
            $copy->lastMigration(),
            $copy->rowCounts(),
            BackupManifest::describeFiles($folder)
        ))->write($folder);
    }

    /**
     * Remove the backups older than the newest $keep. Called only after a new
     * backup has verified. Whatever the count, the newest backup that passed
     * its check is never removed (D161 point 2), so a good one is always left.
     *
     * @return list<string> the names removed
     */
    private function removeOld(): array
    {
        if ($this->keep() === 0) {
            return [];
        }
        $all = $this->all();
        $newestGood = null;
        foreach ($all as $backup) {
            if ($backup->isVerified()) {
                $newestGood = $backup->name;
                break;
            }
        }
        $removed = [];
        foreach (array_slice($all, $this->keep()) as $old) {
            if ($old->name === $newestGood) {
                continue;
            }
            $this->removeFolder($this->folderOf($old->name));
            $removed[] = $old->name;
        }

        return $removed;
    }

    private function load(string $name): Backup
    {
        $folder = $this->folderOf($name);
        try {
            $manifest = BackupManifest::read($folder);
        } catch (BackupException) {
            $manifest = null;
        }

        $verifyFile = $folder . '/' . self::VERIFY_FILE;
        $result = is_file($verifyFile) ? json_decode((string) file_get_contents($verifyFile), true) : null;
        if (!is_array($result) || !is_string($result['checked_at'] ?? null) || !is_array($result['problems'] ?? null)) {
            return new Backup($name, $manifest, null, []);
        }

        return new Backup($name, $manifest, $result['checked_at'], array_values(array_map('strval', $result['problems'])));
    }

    private function folderOf(string $name): string
    {
        return $this->backupsFolder . '/' . $name;
    }

    /**
     * Delete one backup's folder and everything in it. The one place this
     * class deletes anything, so it checks for itself that the folder is a
     * backup (or a half-made one) directly inside the backups folder.
     */
    private function removeFolder(string $folder): void
    {
        $name = basename($folder);
        if (str_ends_with($name, self::PARTIAL)) {
            $name = substr($name, 0, -strlen(self::PARTIAL));
        }
        if (!self::isName($name) || dirname($folder) !== $this->backupsFolder) {
            throw new \LogicException('Refusing to delete a folder that is not a backup: ' . $folder);
        }

        $entries = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($entries as $entry) {
            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }
        rmdir($folder);
    }
}
