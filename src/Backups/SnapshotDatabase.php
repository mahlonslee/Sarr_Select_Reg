<?php

declare(strict_types=1);

namespace SarrSelectReg\Backups;

use PDO;
use Pdo\Sqlite;

/**
 * A database file opened for reading only: the real database while it is
 * being copied, or the copy inside a backup while it is being checked.
 *
 * It is a raw read-only connection, not Core\Database, because Core\Database
 * switches the file to WAL mode and so could write to it. Nothing here can
 * change the file it has open; copyInto() writes a new file elsewhere.
 */
final class SnapshotDatabase
{
    private function __construct(private readonly Sqlite $connection)
    {
    }

    /**
     * @throws \PDOException when the file is missing or is not a database
     */
    public static function open(string $path): self
    {
        return new self(new Sqlite('sqlite:' . $path, null, null, [
            Sqlite::ATTR_OPEN_FLAGS => Sqlite::OPEN_READONLY,
            PDO::ATTR_ERRMODE       => PDO::ERRMODE_EXCEPTION,
        ]));
    }

    /**
     * Write a complete copy of this database to a new file.
     *
     * VACUUM INTO gives one consistent picture of the data, including changes
     * still in the write-ahead log, even while the site is in use; copying the
     * file itself could catch it half-way through a save.
     */
    public function copyInto(string $newFile): void
    {
        $this->connection->prepare('VACUUM INTO ?')->execute([$newFile]);
    }

    /**
     * The number of rows in every table, by table name, in name order.
     * SQLite's own tables (sqlite_sequence ...) are left out.
     *
     * @return array<string, int>
     */
    public function rowCounts(): array
    {
        $tables = $this->connection
            ->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite\\_%' ESCAPE '\\' ORDER BY name")
            ->fetchAll(PDO::FETCH_COLUMN);

        $counts = [];
        foreach ($tables as $table) {
            // A table name cannot be a placeholder; it comes from the database's
            // own list and is quoted as an identifier.
            $quoted = '"' . str_replace('"', '""', (string) $table) . '"';
            $counts[(string) $table] = (int) $this->connection->query("SELECT COUNT(*) FROM $quoted")->fetchColumn();
        }

        return $counts;
    }

    /**
     * The photo files that must exist for the photos in this database: the
     * display copy and the thumbnail (Photos\PhotoStorage) of each photo that
     * was not taken down. Taking a photo down deletes its files and keeps its
     * row (D50), so those rows name no file.
     *
     * @return list<string> file names without a folder; empty for a database from before photos (migration 0020)
     */
    public function photoFileNames(): array
    {
        $hasTable = $this->connection
            ->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'photos'")
            ->fetchColumn();
        if ((int) $hasTable === 0) {
            return [];
        }

        $files = [];
        $names = $this->connection->query('SELECT file_name FROM photos WHERE removed_at IS NULL ORDER BY id');
        foreach ($names->fetchAll(PDO::FETCH_COLUMN) as $name) {
            $files[] = $name . '.jpg';
            $files[] = $name . '_thumb.jpg';
        }

        return $files;
    }

    /** The file name of the last migration applied, or null when there is none. */
    public function lastMigration(): ?string
    {
        $hasTable = $this->connection
            ->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'schema_migrations'")
            ->fetchColumn();
        if ((int) $hasTable === 0) {
            return null;
        }
        $last = $this->connection->query('SELECT MAX(file_name) FROM schema_migrations')->fetchColumn();

        return is_string($last) ? $last : null;
    }

    /**
     * What SQLite's own check of the file finds wrong (PRAGMA integrity_check).
     *
     * @return list<string> empty when the file is sound
     */
    public function integrityProblems(): array
    {
        $lines = $this->connection->query('PRAGMA integrity_check')->fetchAll(PDO::FETCH_COLUMN);

        return $lines === ['ok'] ? [] : array_map('strval', $lines);
    }

    /**
     * Rows that point at a row that does not exist (PRAGMA foreign_key_check),
     * as "table, row number, the table pointed at".
     *
     * @return list<string> empty when every link holds
     */
    public function brokenLinks(): array
    {
        $problems = [];
        foreach ($this->connection->query('PRAGMA foreign_key_check')->fetchAll(PDO::FETCH_NUM) as $row) {
            $problems[] = sprintf('%s row %s points at a missing row of %s', $row[0], $row[1] ?? '?', $row[2]);
        }

        return $problems;
    }
}
