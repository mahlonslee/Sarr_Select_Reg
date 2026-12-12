<?php

declare(strict_types=1);

namespace SarrSelectReg\Core;

/**
 * Applies database schema changes ("migrations") in order, exactly once each.
 *
 * Each change is a numbered SQL file in database/migrations, for example
 * 0007_create_directional_crosses.sql. The table schema_migrations records
 * which files have been applied, with a fingerprint (SHA-256) of each file as
 * it was then.
 *
 * Rules:
 * - Never edit a migration file after it has been applied anywhere; add a new one.
 *   migrate() checks the fingerprints first and refuses to run if an applied
 *   file was changed or is missing, because the database would then no longer
 *   match what the files describe.
 * - Migrations run only from the command line (tools/migrate.php), never on a
 *   page load. Back up the database first (see docs/README.md).
 */
final class Migrator
{
    public function __construct(private readonly Database $db, private readonly string $folder)
    {
    }

    /**
     * Migration files not yet applied, in the order they will run.
     *
     * @return list<string> file names
     */
    public function pending(): array
    {
        $applied = array_flip($this->applied());

        return array_values(array_filter(
            $this->allFiles(),
            static fn (string $file): bool => !isset($applied[$file])
        ));
    }

    /**
     * Migration files already applied, oldest first.
     *
     * @return list<string>
     */
    public function applied(): array
    {
        $this->ensureLogTable();

        return $this->db->fetchColumn('SELECT file_name FROM schema_migrations ORDER BY file_name');
    }

    /**
     * Applied migration files that no longer match the fingerprint recorded
     * when they were applied, or that are missing from the folder.
     *
     * @return list<string> file names
     */
    public function changed(): array
    {
        $this->ensureLogTable();
        if (!$this->hasChecksums()) {
            return [];
        }

        $changed = [];
        $rows = $this->db->fetchAll('SELECT file_name, checksum FROM schema_migrations WHERE checksum IS NOT NULL ORDER BY file_name');
        foreach ($rows as $row) {
            if ($this->checksum((string) $row['file_name']) !== $row['checksum']) {
                $changed[] = (string) $row['file_name'];
            }
        }

        return $changed;
    }

    /**
     * Apply every pending migration. Each file runs in its own transaction, so
     * a failing file changes nothing and stops the run.
     *
     * @return list<string> the files that were applied
     * @throws \RuntimeException when an applied file was changed or is missing;
     *                           nothing is applied
     */
    public function migrate(): array
    {
        $changed = $this->changed();
        if ($changed !== []) {
            throw new \RuntimeException(
                'Changed or missing after being applied: ' . implode(', ', $changed)
                . '. Put the file back as it was (from a backup) and make the change in a new migration.'
            );
        }

        $done = [];

        foreach ($this->pending() as $file) {
            $sql = (string) file_get_contents($this->folder . '/' . $file);

            $this->db->transaction(function (Database $db) use ($file, $sql): void {
                $db->executeScript($sql);
                $db->insert('schema_migrations', [
                    'file_name'  => $file,
                    'applied_at' => gmdate('Y-m-d H:i:s'),
                ]);
            });

            $done[] = $file;
        }

        $this->recordMissingChecksums();

        return $done;
    }

    /**
     * All migration file names, sorted. Names must look like 0001_some_name.sql
     * (four digits, an underscore, then lower-case letters, digits and underscores).
     *
     * @return list<string>
     * @throws \RuntimeException when a .sql file is named any other way, so it is
     *                           never skipped without anyone noticing
     */
    private function allFiles(): array
    {
        $files = [];

        foreach (scandir($this->folder) ?: [] as $file) {
            if (!str_ends_with(strtolower($file), '.sql')) {
                continue;
            }
            if (!preg_match('/\A\d{4}_[a-z0-9_]+\.sql\z/', $file)) {
                throw new \RuntimeException(
                    "Migration file '$file' is not named like 0001_some_name.sql (lower case). Rename it, then run again."
                );
            }
            $files[] = $file;
        }

        sort($files, SORT_STRING);

        return $files;
    }

    /**
     * Give every applied file without a fingerprint its fingerprint: the files
     * just applied, and files applied before fingerprints were kept (those are
     * taken on trust as they are now).
     */
    private function recordMissingChecksums(): void
    {
        if (!$this->hasChecksums()) {
            return;
        }

        foreach ($this->db->fetchColumn('SELECT file_name FROM schema_migrations WHERE checksum IS NULL') as $file) {
            $checksum = $this->checksum((string) $file);
            if ($checksum !== null) {
                $this->db->run('UPDATE schema_migrations SET checksum = ? WHERE file_name = ?', [$checksum, $file]);
            }
        }
    }

    /**
     * SHA-256 of a migration file, or null when the file is missing. Line
     * endings are read as LF, so a copy saved with Windows line endings is
     * not reported as changed.
     */
    private function checksum(string $file): ?string
    {
        $path = $this->folder . '/' . $file;
        if (!is_file($path)) {
            return null;
        }

        return hash('sha256', str_replace("\r\n", "\n", (string) file_get_contents($path)));
    }

    /**
     * The checksum column is added by a migration (0013), so a database that
     * has not reached it yet has none; fingerprints start once it has run.
     */
    private function hasChecksums(): bool
    {
        return (int) $this->db->fetchValue(
            "SELECT COUNT(*) FROM pragma_table_info('schema_migrations') WHERE name = 'checksum'"
        ) > 0;
    }

    private function ensureLogTable(): void
    {
        $this->db->executeScript(
            'CREATE TABLE IF NOT EXISTS schema_migrations (
                file_name  TEXT PRIMARY KEY,
                applied_at TEXT NOT NULL
            )'
        );
    }
}
