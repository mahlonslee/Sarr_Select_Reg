<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Plants;

use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\Migrator;
use SarrSelectReg\Tests\TestCase;
use SarrSelectReg\Users\Role;
use SarrSelectReg\Users\UserRepository;

/**
 * Migration 0051 (D193): the six species forms become varieties of Purpurea
 * and Rubra, every share keeps its percent, and the migration stops with
 * nothing changed when its self-check fails.
 */
final class SpeciesVarietyMigrationTest extends TestCase
{
    private const MIGRATION = '0051';

    private string $folder = '';

    public function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/sarrreg_before_0051_' . bin2hex(random_bytes(4));
        mkdir($this->folder);
        foreach (glob(self::all() . '/*.sql') ?: [] as $file) {
            if (strcmp(basename($file), self::MIGRATION) < 0) {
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

    public function testEveryShareOfAFormMovesToItsSpeciesWithTheMatchingVariety(): void
    {
        $db = $this->databaseBefore();
        $userId = $this->user($db);
        $venosa = $this->plant($db, $userId, ['purpurea_venosa' => 50, 'flava' => 50]);
        $jonesii = $this->plant($db, $userId, ['rubra_jonesii' => 100]);
        $alabamensis = $this->plant($db, $userId, ['alabamensis' => 75, 'rubra' => 25]);
        $intergrade = $this->plant($db, $userId, ['purpurea_venosa' => 25, 'purpurea_montana' => 25, 'purpurea_rosea' => 20, 'purpurea_purpurea' => 10.5]);
        $plain = $this->plant($db, $userId, ['purpurea' => 62.5, 'leucophylla' => 12.25]);

        $this->migrate($db);

        $this->assertSame(['Flava 50', 'Purpurea var. Venosa 50'], $this->shares($db, $venosa));
        $this->assertSame(['Rubra var. Jonesii 100'], $this->shares($db, $jonesii));
        $this->assertSame(['Rubra 25', 'Rubra var. Alabamensis 75'], $this->shares($db, $alabamensis));
        $this->assertSame(
            ['Purpurea var. Montana 25', 'Purpurea var. Purpurea 10.5', 'Purpurea var. Rosea 20', 'Purpurea var. Venosa 25'],
            $this->shares($db, $intergrade)
        );
        $this->assertSame(['Leucophylla 12.25', 'Purpurea 62.5'], $this->shares($db, $plain), 'Plain species keep no variety.');
    }

    public function testTheSpeciesListHasEightSpeciesInUseAndTheSixFormsAreRetiredNotDeleted(): void
    {
        $db = $this->databaseBefore();
        $before = (int) $db->fetchValue("SELECT COUNT(*) FROM option_items i JOIN option_lists l ON l.id = i.list_id WHERE l.system_key = 'species'");

        $this->migrate($db);

        $species = $db->fetchAll(
            "SELECT i.label, i.is_active FROM option_items i JOIN option_lists l ON l.id = i.list_id
             WHERE l.system_key = 'species' ORDER BY i.sort_order, i.id"
        );
        $this->assertSame($before, count($species), 'Nothing is deleted.');
        $this->assertSame(
            ['Alata', 'Flava', 'Leucophylla', 'Minor', 'Psittacina', 'Purpurea', 'Rubra', 'Oreophila'],
            array_values(array_map(static fn (array $row): string => (string) $row['label'], array_filter($species, static fn (array $row): bool => (int) $row['is_active'] === 1)))
        );
        $this->assertSame(6, count(array_filter($species, static fn (array $row): bool => (int) $row['is_active'] === 0)));
    }

    public function testTheVarietiesAreTheOwnersTwentyFiveUnderTheirSpecies(): void
    {
        $db = $this->databaseBefore();
        $this->migrate($db);

        $rows = $db->fetchAll(
            "SELECT s.label AS species, v.label AS variety FROM option_items v
             JOIN option_lists l ON l.id = v.list_id AND l.system_key = 'varieties'
             JOIN option_items s ON s.id = v.parent_item_id
             ORDER BY v.sort_order"
        );
        $bySpecies = [];
        foreach ($rows as $row) {
            $bySpecies[$row['species']][] = $row['variety'];
        }
        $this->assertSame([
            'Alata'     => ['Alata', 'Atrorubra', 'Cuprea', 'Nigropurpurea', 'Ornata', 'Rubrioperculata'],
            'Flava'     => ['Flava', 'Atropurpurea', 'Cuprea', 'Maxima', 'Ornata', 'Rubricorpora', 'Rugelii'],
            'Purpurea'  => ['Rosea', 'Montana', 'Venosa', 'Purpurea'],
            'Minor'     => ['Minor', 'Okefenokeensis'],
            'Rubra'     => ['Alabamensis', 'Rubra', 'Jonesii', 'Wherryi', 'Viatorum', 'Gulfensis'],
        ], $bySpecies);
        $this->assertSame(
            (string) $db->fetchValue("SELECT id FROM option_lists WHERE system_key = 'species'"),
            (string) $db->fetchValue("SELECT parent_list_id FROM option_lists WHERE system_key = 'varieties'"),
            'The varieties depend on the species list.'
        );
    }

    public function testDwarfIsRelabelledAndEachTraitHasTheOwnersSpecies(): void
    {
        $db = $this->databaseBefore();
        $userId = $this->user($db);
        $plantId = $this->plant($db, $userId, []);
        $dwarf = (int) $db->fetchValue("SELECT id FROM option_items WHERE label = 'Dwarf'");
        $db->run("INSERT INTO plant_traits (plant_id, trait_item_id, state) VALUES (?, ?, 'carrier')", [$plantId, $dwarf]);

        $this->migrate($db);

        $this->assertSame('WDwarf (Waccamaw Dwarf)', (string) $db->fetchValue('SELECT label FROM option_items WHERE id = ?', [$dwarf]));
        $this->assertTrue(str_contains((string) $db->fetchValue('SELECT description FROM option_items WHERE id = ?', [$dwarf]), 'Waccamaw'));
        $this->assertSame('carrier', (string) $db->fetchValue('SELECT state FROM plant_traits WHERE trait_item_id = ?', [$dwarf]), 'The plant keeps its trait.');

        $rows = $db->fetchAll(
            'SELECT t.system_key AS trait, s.system_key AS species FROM trait_species ts
             JOIN option_items t ON t.id = ts.trait_item_id JOIN option_items s ON s.id = ts.species_item_id
             ORDER BY t.sort_order, s.sort_order'
        );
        $byTrait = [];
        foreach ($rows as $row) {
            $byTrait[$row['trait']][] = $row['species'];
        }
        $this->assertSame([
            'anthocyanin_free' => ['alata', 'flava', 'leucophylla', 'minor', 'psittacina', 'purpurea', 'rubra'],
            'lidless'          => ['flava', 'leucophylla'],
            'veinless'         => ['alata', 'flava', 'leucophylla', 'purpurea'],
            'waccamaw_dwarf'   => ['flava'],
        ], $byTrait);
    }

    public function testATraitAnAdminRenamedKeepsItsLabelAndGetsNoKey(): void
    {
        $db = $this->databaseBefore();
        $db->run("UPDATE option_items SET label = 'Dwarf form' WHERE label = 'Dwarf'");

        $this->migrate($db);

        $this->assertSame(null, $db->fetchValue("SELECT system_key FROM option_items WHERE label = 'Dwarf form'"));
        $this->assertSame(0, (int) $db->fetchValue("SELECT COUNT(*) FROM option_items WHERE label = 'WDwarf (Waccamaw Dwarf)'"));
    }

    public function testTheMigrationStopsWithNothingChangedWhenASpeciesIsMissing(): void
    {
        $db = $this->databaseBefore();
        $userId = $this->user($db);
        $plantId = $this->plant($db, $userId, ['purpurea_venosa' => 100]);
        // An Admin's database where Oreophila has lost its key: the move cannot be trusted.
        $db->run("UPDATE option_items SET system_key = NULL WHERE system_key = 'oreophila'");

        $this->assertThrows(\Throwable::class, fn () => $this->migrate($db));

        $this->assertSame(0, (int) $db->fetchValue("SELECT COUNT(*) FROM schema_migrations WHERE file_name LIKE '0051%'"));
        $this->assertSame(null, $db->fetchValue("SELECT id FROM option_lists WHERE system_key = 'varieties'"));
        $this->assertSame(
            [['venosa' => 1, 'percent' => 100.0]],
            array_map(
                static fn (array $row): array => ['venosa' => (int) $row['venosa'], 'percent' => (float) $row['percent']],
                $db->fetchAll(
                    "SELECT (i.system_key = 'purpurea_venosa') AS venosa, s.percent FROM plant_species_shares s
                     JOIN option_items i ON i.id = s.species_item_id WHERE s.plant_id = ?",
                    [$plantId]
                )
            )
        );
        $this->assertSame(1, (int) $db->fetchValue("SELECT is_active FROM option_items WHERE system_key = 'purpurea_venosa'"));
    }

    private static function all(): string
    {
        return dirname(__DIR__, 2) . '/database/migrations';
    }

    /** A database with every migration before 0051. */
    private function databaseBefore(): Database
    {
        $db = new Database(':memory:');
        (new Migrator($db, $this->folder))->migrate();

        return $db;
    }

    private function migrate(Database $db): void
    {
        foreach (glob(self::all() . '/' . self::MIGRATION . '_*.sql') ?: [] as $file) {
            copy($file, $this->folder . '/' . basename($file));
        }
        (new Migrator($db, $this->folder))->migrate();
    }

    private function user(Database $db): int
    {
        return (new UserRepository($db))->create('Pat Planter', 'pat@example.org', self::unusedPasswordHash(), Role::Grower);
    }

    /**
     * A plant with shares by species key, as stored before 0051.
     *
     * @param array<string, float|int> $shares species key => percent
     */
    private function plant(Database $db, int $userId, array $shares): int
    {
        $db->run("INSERT INTO plants (name, name_key, created_by, created_at) VALUES (NULL, NULL, ?, '2026-12-01 10:00:00')", [$userId]);
        $plantId = (int) $db->fetchValue('SELECT MAX(id) FROM plants');
        foreach ($shares as $key => $percent) {
            $db->run(
                "INSERT INTO plant_species_shares (plant_id, species_item_id, percent)
                 SELECT ?, i.id, ? FROM option_items i JOIN option_lists l ON l.id = i.list_id
                 WHERE l.system_key = 'species' AND i.system_key = ?",
                [$plantId, $percent, $key]
            );
        }

        return $plantId;
    }

    /**
     * A plant's shares after 0051, in words, sorted: "Purpurea var. Venosa 50".
     *
     * @return list<string>
     */
    private function shares(Database $db, int $plantId): array
    {
        $rows = $db->fetchAll(
            'SELECT s.label AS species, v.label AS variety, p.percent FROM plant_species_shares p
             JOIN option_items s ON s.id = p.species_item_id
             LEFT JOIN option_items v ON v.id = p.variety_item_id
             WHERE p.plant_id = ?',
            [$plantId]
        );
        $words = array_map(
            static fn (array $row): string => $row['species'] . ($row['variety'] === null ? '' : ' var. ' . $row['variety'])
                . ' ' . rtrim(rtrim(number_format((float) $row['percent'], 2, '.', ''), '0'), '.'),
            $rows
        );
        sort($words);

        return $words;
    }
}
