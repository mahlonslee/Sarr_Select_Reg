<?php

declare(strict_types=1);

namespace SarrSelectReg\Core;

use PDO;
use PDOStatement;
use Pdo\Sqlite;

/**
 * The database connection and a few safe helpers around PDO.
 *
 * Rules this class enforces (see docs/ARCHITECTURE.md, "Database"):
 * - Every query uses placeholders; values are never pasted into SQL text.
 * - Values are bound with their real type. In particular true/false are
 *   bound as the integers 1/0. (SQLite compares the text '1' and the number 1
 *   as different, which silently broke queries on the old site.)
 * - Table and column names in insert()/update() must be plain identifiers.
 *
 * Only repository classes (src/<Area>/*Repository.php) should use this class.
 */
final class Database
{
    private readonly Sqlite $pdo;

    /**
     * True while transaction() has a transaction open. Kept here rather than
     * asked of PDO::inTransaction(): on PHP 8.3 PDO does not notice a
     * transaction started with the SQL text BEGIN IMMEDIATE (8.4 and newer do).
     */
    private bool $inTransaction = false;

    /**
     * @param string $path path to the SQLite file, or ':memory:' for a
     *                     temporary database (used by tests)
     */
    public function __construct(string $path)
    {
        if ($path !== ':memory:') {
            $folder = dirname($path);
            if (!is_dir($folder)) {
                mkdir($folder, 0775, true);
            }
        }

        $this->pdo = new Sqlite('sqlite:' . $path, null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);

        // Enforce REFERENCES (foreign keys); SQLite leaves them off by default.
        $this->pdo->exec('PRAGMA foreign_keys = ON');
        // Wait up to 5 s for another request's write instead of failing at once.
        $this->pdo->exec('PRAGMA busy_timeout = 5000');

        // Names in the order a person counts them: ORDER BY … COLLATE natural_nocase.
        $this->pdo->createCollation(NaturalOrder::NAME, NaturalOrder::compare(...));

        if ($path !== ':memory:') {
            // Write-ahead logging: readers are not blocked while someone saves.
            $this->pdo->exec('PRAGMA journal_mode = WAL');
        }
    }

    /**
     * Run any statement with placeholders and return the PDO statement.
     *
     * @param array<int|string, mixed> $params positional (?) or named (:name) values
     */
    public function run(string $sql, array $params = []): PDOStatement
    {
        $statement = $this->pdo->prepare($sql);

        foreach ($params as $key => $value) {
            // Positional placeholders are numbered from 1 in PDO.
            $placeholder = is_int($key) ? $key + 1 : ':' . ltrim($key, ':');
            $statement->bindValue($placeholder, ...self::typedValue($value));
        }

        $statement->execute();

        return $statement;
    }

    /**
     * First row of the result, or null when there are no rows.
     *
     * @param array<int|string, mixed> $params
     * @return array<string, mixed>|null
     */
    public function fetchOne(string $sql, array $params = []): ?array
    {
        $row = $this->run($sql, $params)->fetch();

        return $row === false ? null : $row;
    }

    /**
     * Every row of the result.
     *
     * @param array<int|string, mixed> $params
     * @return list<array<string, mixed>>
     */
    public function fetchAll(string $sql, array $params = []): array
    {
        return $this->run($sql, $params)->fetchAll();
    }

    /**
     * The first column of the first row (for COUNT(*) and similar), or null.
     *
     * @param array<int|string, mixed> $params
     */
    public function fetchValue(string $sql, array $params = []): mixed
    {
        $value = $this->run($sql, $params)->fetchColumn();

        return $value === false ? null : $value;
    }

    /**
     * The first column of every row.
     *
     * @param array<int|string, mixed> $params
     * @return list<mixed>
     */
    public function fetchColumn(string $sql, array $params = []): array
    {
        return $this->run($sql, $params)->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * Insert one row and return its new ID.
     *
     * @param array<string, mixed> $row column => value
     */
    public function insert(string $table, array $row): int
    {
        if ($row === []) {
            throw new \InvalidArgumentException('insert() needs at least one column.');
        }

        $columns = array_map([self::class, 'identifier'], array_keys($row));
        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            self::identifier($table),
            implode(', ', $columns),
            implode(', ', array_fill(0, count($columns), '?'))
        );

        $this->run($sql, array_values($row));

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Update one row by its id. Returns the number of rows changed (0 or 1).
     *
     * @param array<string, mixed> $changes column => new value
     */
    public function updateById(string $table, int $id, array $changes): int
    {
        if ($changes === []) {
            return 0;
        }

        $assignments = array_map(
            static fn (string $column): string => self::identifier($column) . ' = ?',
            array_keys($changes)
        );
        $sql = sprintf('UPDATE %s SET %s WHERE id = ?', self::identifier($table), implode(', ', $assignments));

        return $this->run($sql, [...array_values($changes), $id])->rowCount();
    }

    /**
     * Run $work inside a transaction: all of its changes are saved together,
     * or, if anything throws, none of them are.
     *
     * @template T
     * @param callable(self): T $work
     * @return T
     */
    public function transaction(callable $work): mixed
    {
        if ($this->inTransaction) {
            // Already inside a transaction: the outer one decides.
            return $work($this);
        }

        // IMMEDIATE takes the write lock at the start rather than at the first write.
        // Services check their rules (no duplicate cross, losses within germinated...)
        // inside the transaction, so two requests saving at the same moment run one
        // after the other and the second one sees what the first one saved.
        //
        // PDO::beginTransaction() cannot start an IMMEDIATE transaction, so the
        // transaction is started, saved and undone with SQL text throughout.
        // Mixing the two (BEGIN as text, then PDO::commit()) fails on PHP 8.3,
        // whose PDO does not know a transaction is open (decision D177).
        $this->pdo->exec('BEGIN IMMEDIATE');
        $this->inTransaction = true;
        try {
            $result = $work($this);
            $this->pdo->exec('COMMIT');

            return $result;
        } catch (\Throwable $error) {
            $this->rollBackQuietly();
            throw $error;
        } finally {
            $this->inTransaction = false;
        }
    }

    /**
     * Run SQL text that may hold several statements (used only by Migrator
     * for trusted migration files, never for visitor input).
     */
    public function executeScript(string $sql): void
    {
        $this->pdo->exec($sql);
    }

    public function tableExists(string $table): bool
    {
        return (int) $this->fetchValue(
            "SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = ?",
            [$table]
        ) > 0;
    }

    /**
     * Undo the open transaction after an error. SQLite may already have undone
     * it by itself (after a full disk, for example); the ROLLBACK error that
     * follows then would hide the real one, so it is ignored.
     */
    private function rollBackQuietly(): void
    {
        try {
            $this->pdo->exec('ROLLBACK');
        } catch (\PDOException) {
            // No transaction left to undo; the caller rethrows the first error.
        }
    }

    /**
     * Pick the right PDO type for a PHP value.
     *
     * @return array{0: mixed, 1: int}
     */
    private static function typedValue(mixed $value): array
    {
        return match (true) {
            $value === null  => [null, PDO::PARAM_NULL],
            is_bool($value)  => [$value ? 1 : 0, PDO::PARAM_INT],
            is_int($value)   => [$value, PDO::PARAM_INT],
            default          => [(string) $value, PDO::PARAM_STR],
        };
    }

    /**
     * Allow only plain table/column names (letters, digits, underscore).
     */
    private static function identifier(string $name): string
    {
        if (!preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\z/', $name)) {
            throw new \InvalidArgumentException("Unsafe table or column name: '$name'.");
        }

        return $name;
    }
}
