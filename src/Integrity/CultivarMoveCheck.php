<?php

declare(strict_types=1);

namespace SarrSelectReg\Integrity;

use PDO;
use Pdo\Sqlite;
use SarrSelectReg\Core\RecordCode;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\Stage;

/**
 * What to put right before migration 0065 gives every plant at Cultivar or
 * above a cultivar record (D246). Run by tools/check-cultivar-move.php, once,
 * before that migration; it opens the database read-only and changes nothing.
 *
 * The migration refuses the same plants by the same conditions, so when this
 * lists none, its first check passes.
 */
final class CultivarMoveCheck
{
    /**
     * True in SQL for a clone name whose compared form the migration cannot
     * work out for certain. KEEP IN STEP with 0065_create_cultivars.sql;
     * tests/Cultivars/CultivarMigrationTest.php compares the two.
     */
    public const UNCLEAR_NAME = <<<'SQL'
        replace(replace(replace(p.clone_name, '’', ''), '×', ''), '–', '') GLOB '*[^ -~]*'
            OR p.clone_name GLOB '*["]*' OR p.clone_name GLOB '''*' OR p.clone_name GLOB '*'''
            OR p.clone_name GLOB '* [xX] *' OR p.clone_name GLOB '*( *' OR p.clone_name GLOB '* )*'
            OR p.clone_name GLOB '*  *' OR p.clone_name <> trim(p.clone_name)
        SQL;

    /**
     * @param int          $plants   how many plants get a cultivar as their confirmed plant
     * @param list<string> $blockers what stops the migration, one sentence each
     * @param list<string> $notes    what it does not carry over, one sentence each
     */
    private function __construct(
        public readonly int $plants,
        public readonly array $blockers,
        public readonly array $notes
    ) {
    }

    /**
     * Read a database file, read-only. Null when the move has been made already.
     *
     * @throws \RuntimeException when the file does not exist
     * @throws \PDOException     when it is not a database of the site
     */
    public static function ofFile(string $databasePath): ?self
    {
        if (!is_file($databasePath)) {
            throw new \RuntimeException('No database file at ' . $databasePath);
        }

        return self::of(new Sqlite('sqlite:' . $databasePath, null, null, [
            Sqlite::ATTR_OPEN_FLAGS      => Sqlite::OPEN_READONLY,
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]));
    }

    private static function of(PDO $db): ?self
    {
        if ((int) self::rows($db, "SELECT COUNT(*) AS n FROM pragma_table_info('plants') WHERE name = 'icps_registered'")[0]['n'] === 0) {
            return null;
        }
        $rows = self::rows($db, 'SELECT p.id, p.stage, COALESCE(p.clone_name, \'\') AS clone_name, lower(p.clone_name) AS name_key,
                p.deleted_at IS NOT NULL AS is_removed, p.merged_into_id IS NOT NULL AS is_merged,
                p.icps_registered, p.icps_name, COALESCE(' . self::UNCLEAR_NAME . ", 0) AS is_unclear
              FROM plants p
             WHERE p.stage IN ('cultivar', 'registered_cultivar')
             ORDER BY is_removed, p.id");

        $blockers = [];
        $notes = [];
        $holders = [];
        $count = 0;
        foreach ($rows as $row) {
            $who = RecordCode::format(Plant::CODE_PREFIX, (int) $row['id']) . ' (' . Stage::from((string) $row['stage'])->label() . ')';
            $clone = (string) $row['clone_name'];
            $holder = $holders[(string) $row['name_key']] ?? null;
            if ($row['is_removed']) {
                $isMoved = !$row['is_merged'] && $clone !== '' && !$row['is_unclear'];
                if ($isMoved && $holder === null) {
                    $holders[$row['name_key']] = $who;
                } elseif ($row['icps_registered']) {
                    $notes[] = "$who was removed. Its ICPS registration as \"{$row['icps_name']}\" is not carried over; its history keeps it.";
                }
                continue;
            }
            $count++;
            if ($clone === '') {
                $blockers[] = "$who has no clone name. Fill \"Clone name\" on its Edit page.";
            } elseif ($row['is_unclear']) {
                $blockers[] = "$who has the clone name \"$clone\", with an accent, a mark, a lone x or spaces the move cannot compare for certain. "
                    . 'Write it in plain letters on its Edit page for the move, and change it back afterwards.';
            } elseif ($holder !== null) {
                $blockers[] = "$who has the clone name \"$clone\", and so has $holder. One clone name is one cultivar: "
                    . 'change one of them, set one back below Cultivar, or merge the two records.';
            } else {
                $holders[$row['name_key']] = $who;
            }
        }

        return new self($count, $blockers, $notes);
    }

    /** @return list<array<string, mixed>> */
    private static function rows(PDO $db, string $sql): array
    {
        $statement = $db->query($sql);

        return $statement === false ? [] : array_values($statement->fetchAll(PDO::FETCH_ASSOC));
    }
}
