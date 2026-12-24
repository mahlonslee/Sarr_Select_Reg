<?php

declare(strict_types=1);

namespace SarrSelectReg\Backups;

/**
 * The list of what one backup holds, kept in the backup's folder as
 * manifest.json: when it was made, the last migration the database had
 * reached, the number of rows in each table, and the size and SHA-256
 * fingerprint of each file.
 *
 * Verifying a backup means comparing its folder with this list, so the
 * manifest is written last, from the files as they were copied.
 */
final class BackupManifest
{
    /** The manifest's file name inside a backup's folder. */
    public const FILE = 'manifest.json';

    /** The database copy's file name inside a backup's folder. */
    public const DATABASE_FILE = 'database.sqlite';

    /** The folder inside a backup that holds the photo files. */
    public const PHOTO_FOLDER = 'photos';

    /** Raised when the layout of the manifest changes, so an old tool does not misread a new backup. */
    public const FORMAT = 1;

    /**
     * @param string                                              $madeAt        UTC, 'YYYY-MM-DD HH:MM:SS'
     * @param array<string, int>                                  $rowCounts     rows in each table, by table name
     * @param array<string, array{bytes: int, sha256: string}>    $files         by path inside the backup, with '/'
     */
    public function __construct(
        public readonly string $madeAt,
        public readonly ?string $lastMigration,
        public readonly array $rowCounts,
        public readonly array $files
    ) {
    }

    /**
     * Read a backup folder's manifest.
     *
     * @throws BackupException when it is missing, unreadable or of an unknown format
     */
    public static function read(string $backupFolder): self
    {
        $path = $backupFolder . '/' . self::FILE;
        if (!is_file($path)) {
            throw new BackupException('The manifest (' . self::FILE . ') is missing.');
        }
        $data = json_decode((string) file_get_contents($path), true);
        if (!is_array($data) || ($data['format'] ?? null) !== self::FORMAT
            || !is_string($data['made_at'] ?? null)
            || !is_array($data['tables'] ?? null) || !is_array($data['files'] ?? null)
        ) {
            throw new BackupException('The manifest (' . self::FILE . ') cannot be read: it is damaged or of an unknown format.');
        }

        $files = [];
        foreach ($data['files'] as $name => $entry) {
            if (!is_array($entry) || !is_int($entry['bytes'] ?? null) || !is_string($entry['sha256'] ?? null)) {
                throw new BackupException('The manifest (' . self::FILE . ') cannot be read: the entry for ' . $name . ' is damaged.');
            }
            $files[(string) $name] = ['bytes' => $entry['bytes'], 'sha256' => $entry['sha256']];
        }

        return new self(
            $data['made_at'],
            is_string($data['last_migration'] ?? null) ? $data['last_migration'] : null,
            array_map('intval', $data['tables']),
            $files
        );
    }

    /**
     * Write this manifest into a backup's folder.
     *
     * @throws BackupException when it cannot be written, as on a full disk
     */
    public function write(string $backupFolder): void
    {
        $json = json_encode([
            'format'         => self::FORMAT,
            'made_at'        => $this->madeAt,
            'last_migration' => $this->lastMigration,
            'tables'         => $this->rowCounts,
            'files'          => $this->files,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";

        // PHP only warns when the disk fills up part way, so the bytes written are counted.
        if (@file_put_contents($backupFolder . '/' . self::FILE, $json, LOCK_EX) !== strlen($json)) {
            throw new BackupException('The manifest (' . self::FILE . ') could not be written. Is the disk full?');
        }
    }

    /**
     * The size and fingerprint of every file in a backup's folder (the database
     * copy and the photos), by path inside the backup. The manifest itself and
     * the kept verify result are not part of what is backed up, so they are
     * left out.
     *
     * @return array<string, array{bytes: int, sha256: string}>
     */
    public static function describeFiles(string $backupFolder): array
    {
        $files = [];
        foreach (self::dataFiles($backupFolder) as $name) {
            $path = $backupFolder . '/' . $name;
            $files[$name] = ['bytes' => (int) filesize($path), 'sha256' => (string) hash_file('sha256', $path)];
        }

        return $files;
    }

    /**
     * The paths, inside a backup's folder, of the files that are its data.
     *
     * @return list<string> sorted, with '/'
     */
    public static function dataFiles(string $backupFolder): array
    {
        $names = [];
        if (is_file($backupFolder . '/' . self::DATABASE_FILE)) {
            $names[] = self::DATABASE_FILE;
        }
        $photoFolder = $backupFolder . '/' . self::PHOTO_FOLDER;
        foreach (is_dir($photoFolder) ? scandir($photoFolder) : [] as $file) {
            if (is_file($photoFolder . '/' . $file)) {
                $names[] = self::PHOTO_FOLDER . '/' . $file;
            }
        }
        sort($names, SORT_STRING);

        return $names;
    }

    /** The size of the backup's data, in bytes. */
    public function totalBytes(): int
    {
        return array_sum(array_column($this->files, 'bytes'));
    }

    /** How many photo files the backup holds (a photo is two files: the picture and its thumbnail). */
    public function photoFileCount(): int
    {
        $prefix = self::PHOTO_FOLDER . '/';

        return count(array_filter(
            array_keys($this->files),
            static fn (string $name): bool => str_starts_with($name, $prefix)
        ));
    }
}
