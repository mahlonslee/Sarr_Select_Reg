<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Cultivars;

use PDOException;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\Migrator;
use SarrSelectReg\Crosses\ParentName;
use SarrSelectReg\Integrity\CultivarMoveCheck;
use SarrSelectReg\Plants\PlantName;
use SarrSelectReg\Tests\TestCase;
use SarrSelectReg\Users\Role;
use SarrSelectReg\Users\UserRepository;

/**
 * Migration 0065 (D246): every plant at Cultivar or above gets a cultivar
 * record with its ICPS details, every other plant is untouched, and the
 * migration stops with nothing changed at a plant it cannot move. The tool
 * that lists those plants beforehand (Integrity\CultivarMoveCheck) agrees.
 */
final class CultivarMigrationTest extends TestCase
{
    private const FILE = '0065_create_cultivars.sql';

    private string $folder = '';
    private int $adder;
    private int $admin;

    public function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/sarrreg_before_0065_' . bin2hex(random_bytes(4));
        mkdir($this->folder);
        foreach (glob(self::all() . '/*.sql') ?: [] as $file) {
            if (strcmp(basename($file), self::FILE) < 0) {
                copy($file, $this->folder . '/' . basename($file));
            }
        }
    }

    public function tearDown(): void
    {
        array_map('unlink', glob($this->folder . '/*') ?: []);
        if (is_dir($this->folder)) {
            rmdir($this->folder);
        }
    }

    public function testEveryPlantFromCultivarUpGetsItsCultivarWithTheIcpsDetails(): void
    {
        $db = $this->databaseBefore();
        $select = $this->plant($db, 'select', 'Pale One');
        $cultivar = $this->plant($db, 'cultivar', "Wilkerson’s Red");
        $icps = $this->plant($db, 'registered_cultivar', 'Yellow Hornet', ['Yellow Hornet ICPS', 'CPN 31(2)']);
        $before = $db->fetchAll('SELECT id, name, name_key, stage, created_at, updated_at FROM plants ORDER BY id');

        $this->assertSame([2, [], []], $this->checked($db));
        $this->migrate($db);

        $this->assertSame($before, $db->fetchAll('SELECT id, name, name_key, stage, created_at, updated_at FROM plants ORDER BY id'), 'Nothing else about a plant changed.');
        $this->assertSame([
            ['id' => $select, 'cultivar_id' => null, 'cultivar_link' => null],
            ['id' => $cultivar, 'cultivar_id' => 1, 'cultivar_link' => 'confirmed'],
            ['id' => $icps, 'cultivar_id' => 2, 'cultivar_link' => 'confirmed'],
        ], $db->fetchAll('SELECT id, cultivar_id, cultivar_link FROM plants ORDER BY id'));
        $this->assertSame([
            ['name' => 'Wilkerson’s Red', 'icps_registered' => 0, 'icps_name' => null, 'icps_name_key' => null, 'icps_note' => null, 'created_by' => $this->admin, 'created_at' => '2026-12-05 10:00:00'],
            ['name' => 'Yellow Hornet', 'icps_registered' => 1, 'icps_name' => 'Yellow Hornet ICPS', 'icps_name_key' => 'yellow hornet icps', 'icps_note' => 'CPN 31(2)', 'created_by' => $this->admin, 'created_at' => '2026-12-05 10:00:00'],
        ], $db->fetchAll('SELECT name, icps_registered, icps_name, icps_name_key, icps_note, created_by, created_at FROM cultivars ORDER BY id'));
        foreach ($db->fetchAll('SELECT name, name_key FROM cultivars') as $row) {
            $this->assertSame(PlantName::key($row['name']), $row['name_key']);
        }
        $this->assertSame(0, (int) $db->fetchValue("SELECT COUNT(*) FROM pragma_table_info('plants') WHERE name LIKE 'icps%'"));
        $this->assertSame(null, $this->check($db), 'The check says the move has been made.');
    }

    public function testItStopsAtAPlantItCannotMoveWithNothingChanged(): void
    {
        $cases = [
            'has no clone name'     => [[null]],
            'cannot compare for certain' => [['Élan'], ['Red x Blue'], ['"Goldie"'], ["'Goldie'"], ['Two  Spaces'], ['Red ( one)']],
            'One clone name is one cultivar' => [['Goldie', 'GOLDIE']],
        ];
        foreach ($cases as $expected => $sets) {
            foreach ($sets as $cloneNames) {
                $db = $this->databaseBefore();
                foreach ($cloneNames as $cloneName) {
                    $this->plant($db, 'cultivar', $cloneName);
                }
                [, $blockers] = $this->checked($db);
                $this->assertSame(1, count($blockers));
                $this->assertTrue(str_contains($blockers[0], $expected), $blockers[0]);

                $this->assertThrows(PDOException::class, fn () => $this->migrate($db), (string) $cloneNames[0]);
                $this->assertSame(0, (int) $db->fetchValue("SELECT COUNT(*) FROM sqlite_master WHERE name = 'cultivars'"));
                $this->assertSame(4, (int) $db->fetchValue("SELECT COUNT(*) FROM pragma_table_info('plants') WHERE name LIKE 'icps%'"));
            }
        }
    }

    /** A removed record cannot be edited, so it never stops the move. */
    public function testARemovedPlantKeepsItsCultivarUnlessAnotherPlantHasTheName(): void
    {
        $db = $this->databaseBefore();
        $removed = $this->plant($db, 'registered_cultivar', 'Goldie', ['Goldie', null], removed: true);
        $live = $this->plant($db, 'cultivar', 'goldie');
        $alone = $this->plant($db, 'registered_cultivar', 'Bris', ['Bris', 'CPN 40'], removed: true);
        $nameless = $this->plant($db, 'cultivar', null, removed: true);
        $merged = $this->plant($db, 'registered_cultivar', 'Old Red', ['Old Red', null], removed: true, mergedInto: $live);

        [$count, $blockers, $notes] = $this->checked($db);
        $this->assertSame([1, []], [$count, $blockers]);
        $this->assertSame(2, count($notes), 'The ICPS details of the removed "Goldie" and of the merged record are in their histories only.');

        $this->migrate($db);
        $this->assertSame([
            ['id' => $removed, 'name' => 'goldie', 'cultivar_link' => 'confirmed', 'icps_registered' => 0],
            ['id' => $live, 'name' => 'goldie', 'cultivar_link' => 'confirmed', 'icps_registered' => 0],
            ['id' => $alone, 'name' => 'Bris', 'cultivar_link' => 'confirmed', 'icps_registered' => 1],
            ['id' => $nameless, 'name' => null, 'cultivar_link' => null, 'icps_registered' => null],
            ['id' => $merged, 'name' => null, 'cultivar_link' => null, 'icps_registered' => null],
        ], $db->fetchAll('SELECT p.id, c.name, p.cultivar_link, c.icps_registered FROM plants p LEFT JOIN cultivars c ON c.id = p.cultivar_id ORDER BY p.id'));
    }

    public function testTheDatabaseKeepsOneConfirmedPlantAndAnIcpsPlantAtItsStage(): void
    {
        $db = $this->databaseBefore();
        $icps = $this->plant($db, 'registered_cultivar', 'Yellow Hornet', ['Yellow Hornet', null]);
        $plain = $this->plant($db, 'cultivar', 'Goldie');
        $select = $this->plant($db, 'select', 'Pale One');
        $this->migrate($db);

        foreach ([
            'a second confirmed plant'           => "UPDATE plants SET cultivar_id = 2, cultivar_link = 'confirmed' WHERE id = $select",
            'an ICPS plant below its stage'      => "UPDATE plants SET stage = 'cultivar' WHERE id = $icps",
            'a Select confirmed as an ICPS one'  => "UPDATE plants SET cultivar_id = 1, cultivar_link = 'confirmed' WHERE id = $select",
            'ICPS on the cultivar of a Cultivar' => "UPDATE cultivars SET icps_registered = 1, icps_name = 'Goldie', icps_name_key = 'goldie' WHERE id = 2",
            'ICPS without a name'                => 'UPDATE cultivars SET icps_name = NULL, icps_name_key = NULL WHERE id = 1',
            'a link without a cultivar'          => "UPDATE plants SET cultivar_link = 'labelled' WHERE id = $select",
            'two cultivars of one name'          => "UPDATE cultivars SET name_key = 'goldie' WHERE id = 1",
        ] as $what => $sql) {
            $this->assertThrows(PDOException::class, fn () => $db->run($sql), $what);
        }
        // Any number of plants may be labelled.
        $db->run("UPDATE plants SET cultivar_id = 1, cultivar_link = 'labelled' WHERE id = $select");
        $this->assertSame('cultivar', $db->fetchValue('SELECT stage FROM plants WHERE id = ?', [$plain]));
    }

    /** The tool and the migration must refuse the same names. */
    public function testTheCheckAndTheMigrationHaveTheSameConditions(): void
    {
        $tidy = static fn (string $sql): string => (string) preg_replace('/\s+/', ' ', $sql);
        $this->assertTrue(str_contains(
            $tidy((string) file_get_contents(self::all() . '/' . self::FILE)),
            $tidy(CultivarMoveCheck::UNCLEAR_NAME)
        ));
    }

    /** @return array{0: int, 1: list<string>, 2: list<string>} */
    private function checked(Database $db): array
    {
        $check = $this->check($db);
        if ($check === null) {
            throw new \LogicException('The database has the migration already.');
        }

        return [$check->plants, $check->blockers, $check->notes];
    }

    /** The check as the tool runs it, on a file. */
    private function check(Database $db): ?CultivarMoveCheck
    {
        $file = $this->folder . '/check.sqlite';
        $db->run('VACUUM INTO ?', [$file]);
        try {
            return CultivarMoveCheck::ofFile($file);
        } finally {
            unlink($file);
        }
    }

    /**
     * A plant as the site wrote it before the migration, put at its stage by the Admin on Dec 5.
     *
     * @param array{0: string, 1: ?string}|null $icps the registered name and the publication
     */
    private function plant(Database $db, string $stage, ?string $cloneName, ?array $icps = null, bool $removed = false, ?int $mergedInto = null): int
    {
        $id = $db->insert('plants', [
            'name' => $cloneName === null ? null : "'$cloneName'", 'name_key' => PlantName::key($cloneName), 'clone_name' => $cloneName,
            'stage' => $stage, 'created_by' => $this->adder, 'created_at' => '2026-12-01 10:00:00',
            'icps_registered' => $icps === null ? 0 : 1, 'icps_name' => $icps[0] ?? null,
            'icps_name_key' => $icps === null ? null : ParentName::key($icps[0]), 'icps_note' => $icps[1] ?? null,
            'deleted_at' => $removed ? '2026-12-06 10:00:00' : null, 'deleted_by' => $removed ? $this->admin : null,
            'delete_reason' => $removed ? 'Entered twice' : null, 'merged_into_id' => $mergedInto,
        ]);
        $db->insert('plant_stage_history', [
            'plant_id' => $id, 'from_stage' => 'individual', 'to_stage' => $stage, 'note' => 'Long established',
            'changed_by' => $this->admin, 'changed_at' => '2026-12-05 10:00:00',
        ]);

        return $id;
    }

    private function databaseBefore(): Database
    {
        $db = new Database(':memory:');
        (new Migrator($db, $this->folder))->migrate();
        $users = new UserRepository($db);
        $this->adder = $users->create('Gus Grower', 'gus@example.com', self::unusedPasswordHash(), Role::Grower);
        $this->admin = $users->create('Ada Admin', 'ada@example.com', self::unusedPasswordHash(), Role::Admin);

        return $db;
    }

    private function migrate(Database $db): void
    {
        (new Migrator($db, self::all()))->migrate();
    }

    private static function all(): string
    {
        return dirname(__DIR__, 2) . '/database/migrations';
    }
}
