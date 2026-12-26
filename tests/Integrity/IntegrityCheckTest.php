<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Integrity;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Integrity\IntegrityCheck;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * The report-only integrity check (D161 point 13, tools/check-integrity.php).
 *
 * Each test starts from sound data made through the services (SARR-1 on
 * collection record 1, SARR-2 on record 2, a report on record 1, two photos
 * with their files, a clone of record 1), plants one kind of fault straight
 * into the tables, then copies the database to a file and checks that file
 * the way the tool does: read-only, with a photo folder of its own.
 */
final class IntegrityCheckTest extends ControllerTestCase
{
    private string $folder;
    private string $file;

    public function setUp(): void
    {
        parent::setUp();
        $this->folder = sys_get_temp_dir() . '/sarrreg-integrity-' . getmypid();
        $this->file = $this->folder . '.sqlite';
        if (!is_dir($this->folder)) {
            mkdir($this->folder);
        }

        $plants = $this->app()->plantService();
        $plants->pickOut($this->grower, $this->growout->id, ['name' => 'Big Red'], []);
        $plants->pickOut($this->grower, $this->growout->id, ['name' => 'Little Red'], []);
        $this->db->insert('reports', [
            'grower_copy_id' => 1, 'kind' => 'note', 'report_date' => '2026', 'body' => 'Fine.',
            'created_by' => $this->grower->id, 'created_at' => Clock::now(),
        ]);
        $this->db->insert('grower_copy_clones', ['grower_copy_id' => 1, 'label' => 'A', 'created_at' => Clock::now()]);
        $this->photo('grower_copy', 1, 'aaaa');
        $this->photo('report', 1, 'bbbb');
    }

    public function tearDown(): void
    {
        foreach (glob($this->folder . '/*') ?: [] as $file) {
            unlink($file);
        }
        if (is_dir($this->folder)) {
            rmdir($this->folder);
        }
        if (is_file($this->file)) {
            unlink($this->file);
        }
        parent::tearDown();
    }

    public function testSoundDataPassesEveryCheck(): void
    {
        $this->db->run('UPDATE plants SET main_photo_id = 2 WHERE id = 1');
        $this->db->run("UPDATE photos SET clone_id = 1 WHERE id = 1");

        foreach ($this->check() as $title => $problems) {
            $this->assertSame([], $problems, $title);
        }
    }

    public function testTheDatabaseFileIsNotChanged(): void
    {
        $this->db->run('VACUUM INTO ?', [$this->file]);
        $before = hash_file('sha256', $this->file);
        $modified = filemtime($this->file);

        IntegrityCheck::open($this->file, $this->folder)->run();

        clearstatcache();
        $this->assertSame($before, hash_file('sha256', $this->file));
        $this->assertSame($modified, filemtime($this->file));
        $this->assertFalse(is_file($this->file . '-wal'), 'No write-ahead log was started.');
    }

    public function testBrokenLinksBetweenRecordsAreFound(): void
    {
        $this->withoutGuards(function (): void {
            $this->db->run('UPDATE reports SET grower_copy_id = 99 WHERE id = 1');
            $this->db->run('UPDATE grower_copies SET plant_id = 98 WHERE id = 2');
            $this->db->run("INSERT INTO plant_votes (plant_id, user_id, created_at) VALUES (97, ?, '2026-01-01')", [$this->grower->id]);
            $this->db->run("INSERT INTO copy_receipts (grower_copy_id, created_at) VALUES (96, '2026-01-01')");
        });

        $problems = $this->check()['Links between records (every REFERENCES column)'];
        $this->assertSame(4, count($problems));
        foreach (['reports row 1 points at a missing row of grower_copies', 'grower_copies row 2 points at a missing row of plants'] as $expected) {
            $this->assertTrue(in_array($expected, $problems, true), $expected);
        }
        $this->assertSame(1, count(preg_grep('/^plant_votes row \d+ points at a missing row of plants$/', $problems)));
        $this->assertSame(1, count(preg_grep('/^copy_receipts row \d+ points at a missing row of grower_copies$/', $problems)));
    }

    public function testAnUnknownGenerationIsFound(): void
    {
        $this->db->run('DROP TRIGGER directional_crosses_generation_guard_update');
        $this->db->run("UPDATE directional_crosses SET generation = 'f9' WHERE id = 1");

        $this->assertSame(["directional_crosses row 1: generation is 'f9', not a known generation"], $this->check()['Generations (Plants\\Generation)']);
    }

    public function testASharesSpeciesAndVarietyAreChecked(): void
    {
        $item = fn (string $list, string $key): int => (int) $this->db->fetchValue(
            'SELECT i.id FROM option_items i JOIN option_lists l ON l.id = i.list_id WHERE l.system_key = ? AND i.system_key = ?',
            [$list, $key]
        );
        $share = 'INSERT INTO plant_species_shares (plant_id, species_item_id, variety_item_id, percent) VALUES (?, ?, ?, ?)';
        // A share still on a form that became a variety, a variety of another species, a trait as a species.
        $this->db->run($share, [1, $item('species', 'purpurea_venosa'), null, 50]);
        $this->db->run($share, [1, $item('species', 'flava'), $item('varieties', 'purpurea_venosa'), 50]);
        $this->db->run($share, [2, $item('traits', 'lidless'), null, 10]);
        $this->db->run('INSERT INTO trait_species (trait_item_id, species_item_id) VALUES (?, ?)', [$item('species', 'flava'), $item('species', 'alata')]);

        $found = $this->check();
        $shares = $found['Species shares, their species and their variety'];
        $this->assertSame(3, count($shares));
        $all = implode(' | ', $shares);
        foreach (["'purpurea_venosa' became a variety in 0051", 'belongs to another species', 'plant 2, share of choice ' . $item('traits', 'lidless') . ': that choice is not in the species list'] as $expected) {
            $this->assertTrue(str_contains($all, $expected), $expected);
        }
        $this->assertSame(1, count($found['The species of each trait']));
    }

    public function testAnOtherNameWithMarksOrTheWrongKeyIsFound(): void
    {
        $this->db->run("INSERT INTO plant_other_names (plant_id, name, name_key, kind, created_by, created_at)
            VALUES (1, 'Evedine', 'evedine', 'spelling', 1, '2026-01-01'), (1, '\"Hot Lips\"', 'hot lips', 'label', 1, '2026-01-01'),
                   (2, 'Big One', 'bigone', 'earlier', 1, '2026-01-01')");

        $problems = $this->check()['Other names of plants'];
        $this->assertSame(2, count($problems));
        $this->assertTrue(str_contains($problems[0], 'has quotation marks'));
        $this->assertTrue(str_contains($problems[1], "'bigone', not 'big one'"));
    }

    public function testANameOfAHybridWithTheWrongKeyOrOfNoSpeciesIsFound(): void
    {
        $this->assertSame([], $this->check()['Other names of species and hybrids'], 'The starting names are sound.');

        $this->db->run("UPDATE classification_names SET name_key = 'moreii' WHERE id = (SELECT MIN(id) FROM classification_names WHERE name = 'Sarracenia × moorei')");
        $this->db->run("UPDATE classification_names SET item_id = (SELECT i.id FROM option_items i JOIN option_lists l ON l.id = i.list_id
            WHERE l.system_key IS NULL OR l.system_key NOT IN ('species', 'varieties') LIMIT 1) WHERE name = 'Sarracenia rosea'");

        $problems = $this->check()['Other names of species and hybrids'];
        $this->assertSame(2, count($problems));
        $this->assertTrue(str_contains($problems[0], 'is no species or variety'));
        $this->assertTrue(str_contains($problems[1], "'moreii', not 'moorei'"));
    }

    public function testAClassThatContradictsTheSharesAndSharesOverAHundredAreFound(): void
    {
        $id = fn (string $key): int => (int) $this->db->fetchValue(
            "SELECT i.id FROM option_items i JOIN option_lists l ON l.id = i.list_id WHERE l.system_key = 'species' AND i.system_key = ?",
            [$key]
        );
        $share = fn (int $plantId, string $species, float $percent): int => $this->db->insert('plant_species_shares', [
            'plant_id' => $plantId, 'species_item_id' => $id($species), 'percent' => $percent,
        ]);
        // SARR-1: a Complex Hybrid of two species. SARR-2: a sound Two-species hybrid.
        $this->db->run("UPDATE plants SET hybrid_class = 'complex_hybrid' WHERE id = 1");
        $share(1, 'flava', 50);
        $share(1, 'oreophila', 50);
        $this->db->run("UPDATE plants SET hybrid_class = 'simple_hybrid' WHERE id = 2");
        $share(2, 'flava', 50);
        $share(2, 'leucophylla', 50);

        $found = $this->check();
        $this->assertSame(
            ['SARR-000001: The class is Complex Hybrid (three or more species), but the shares name only 2: Flava, Oreophila.'],
            $found['Hybrid class against the species shares']
        );
        $this->assertSame([], $found['Species shares add up to 100 at most']);

        // Two thirds and a half: more than a whole plant.
        $this->db->run('UPDATE plant_species_shares SET percent = 66.67 WHERE plant_id = 2 AND species_item_id = ?', [$id('flava')]);
        $this->assertSame(['SARR-000002: its shares add up to 116.67%'], $this->check()['Species shares add up to 100 at most']);

        // A removed plant is nobody's to correct.
        $this->db->run("UPDATE plants SET deleted_at = '2026-12-01 00:00:00', delete_reason = 'Entered twice'");
        $found = $this->check();
        $this->assertSame([[], []], [$found['Hybrid class against the species shares'], $found['Species shares add up to 100 at most']]);
    }

    public function testStageValuesOutsideTheListAreFound(): void
    {
        // As a hand edit made before migration 0044's guards could do.
        $this->withoutGuards(function (): void {
            $this->db->run("UPDATE plants SET stage = 'champion' WHERE id = 2");
            $this->db->run(
                "INSERT INTO plant_stage_history (plant_id, from_stage, to_stage, note, changed_by, changed_at)
                 VALUES (1, 'individual', 'Candidate', 'x', ?, '2026-01-01')",
                [$this->grower->id]
            );
        });

        $this->assertSame([
            "plants row 2: stage is 'champion', not a known stage",
            "plant_stage_history row 1: to_stage is 'Candidate', not a known stage",
        ], $this->check()['Stage values (Plants\Stage)']);
    }

    public function testAPlantNameOrKeyNotTheOneItsStageGivesIsFound(): void
    {
        // As written before D166 or by a hand edit: marks below Cultivar, an old
        // key with marks, and a Cultivar whose clone name the site cannot place.
        $this->db->run("UPDATE plants SET name = 'Big \"Red\"' WHERE id = 1");
        $this->db->run("UPDATE plants SET name_key = 'little \"red\"' WHERE id = 2");
        $this->db->run("UPDATE plants SET stage = 'cultivar' WHERE id = 2");

        $this->assertSame([
            'SARR-000001 (Individual Plant Record): the name is stored as “Big "Red"”; for its stage it should be “Big Red”',
            'SARR-000002: name_key is “little "red"”; it should be “little red”',
            'SARR-000002 (Cultivar) is shown without quotation marks: its clone name is empty; fill "Clone name" with the words of the name that are the clone\'s own',
        ], $this->check()['Plant names and name keys by stage (Plants\PlantName, D166, D207)']);
    }

    public function testAPlantOutOfStepWithItsCultivarIsFound(): void
    {
        $this->db->run("UPDATE plants SET clone_name = name, stage = 'select'");
        $this->app()->plantStageService()->change($this->admin, 1, 'cultivar', 'Set up for the test');
        $this->assertSame([], $this->check()['Plants and their cultivar']);

        $this->db->run("UPDATE plants SET clone_name = 'Other Red' WHERE id = 1");
        $this->db->run("UPDATE plants SET stage = 'cultivar' WHERE id = 2");
        $this->db->run("UPDATE cultivars SET name_key = 'Big Red'");

        $found = $this->check();
        $this->assertSame([
            "SARR-000001 (Cultivar): its clone name is 'Other Red', but its cultivar CV-000001 is 'Big Red'",
            'SARR-000002 (Cultivar) is not the confirmed plant of a cultivar',
        ], $found['Plants and their cultivar']);
        $this->assertSame(["CV-000001 'Big Red': its name_key is 'Big Red', not 'big red'"], $found['Cultivar records and their name keys']);

        $this->db->run("UPDATE plants SET stage = 'select' WHERE id = 1");
        $this->assertSame('SARR-000001 (Select) is confirmed as a cultivar, but is below Cultivar', $this->check()['Plants and their cultivar'][0]);
    }

    public function testAPhotoOfAMissingRecordOrAnUnknownKindIsFound(): void
    {
        $this->photo('growout', 55, 'cccc');
        $this->withoutGuards(function (): void {
            $this->db->run("UPDATE photos SET entity_type = 'seed_cross' WHERE id = 2");
        });

        $this->assertSame([
            "photo 2 is attached to 'seed_cross', not a known kind of record",
            'photo 3 is attached to growout 55, which does not exist',
        ], $this->check()['Photos and the record each is attached to']);
    }

    public function testAPhotoNamingAnotherRecordsCloneIsFound(): void
    {
        $this->db->insert('grower_copy_clones', ['grower_copy_id' => 2, 'label' => 'B', 'created_at' => Clock::now()]);
        $this->db->run('UPDATE photos SET clone_id = 2 WHERE id = 1');

        $this->assertSame(
            ['photo 1 is on collection record 1 but names clone 2, which belongs to collection record 2'],
            $this->check()['Photos and their clone']
        );
    }

    public function testAMainPhotoOfAnotherPlantOrTakenDownIsFound(): void
    {
        $this->db->run('UPDATE plants SET main_photo_id = 1 WHERE id = 2');
        $this->db->run('UPDATE plants SET main_photo_id = 2 WHERE id = 1');
        $this->db->run("UPDATE photos SET removed_at = '2026-01-01', removed_by = ? WHERE id = 2", [$this->grower->id]);
        unlink($this->folder . '/bbbb.jpg');
        unlink($this->folder . '/bbbb_thumb.jpg');

        $this->assertSame([
            'plant 1: its main photo 2 was taken down',
            'plant 2: its main photo 1 is not one of its own photos',
        ], $this->check()['Main photos of plants']);
    }

    public function testAWrongNumberOfVotesIsFound(): void
    {
        $this->db->run("INSERT INTO photo_votes (photo_id, user_id, created_at) VALUES (1, ?, '2026-01-01')", [$this->grower->id]);

        $this->assertSame(
            ['photo 1: its number of votes says 0, but it has 1'],
            $this->check()['Photo vote numbers']
        );
    }

    public function testACustomFieldValueOfAMissingRecordIsFound(): void
    {
        $field = $this->db->insert('field_definitions', [
            'record_type' => 'plant', 'field_key' => 'colour', 'label' => 'Colour', 'input_type' => 'short_text',
            'sort_order' => 1, 'created_at' => Clock::now(),
        ]);
        foreach ([1, 77] as $plantId) {
            $this->db->insert('field_values', ['field_id' => $field, 'record_id' => $plantId, 'value_text' => 'red', 'updated_at' => Clock::now()]);
        }

        $this->assertSame(
            ['custom-field value 2 belongs to plant 77, which does not exist'],
            $this->check()['Custom-field values and their record']
        );
    }

    public function testMissingAndStrayPhotoFilesAreFound(): void
    {
        unlink($this->folder . '/aaaa_thumb.jpg');
        file_put_contents($this->folder . '/zzzz.jpg', 'x');
        // A photo taken down has no files (D50); one left behind is reported.
        $this->db->run("UPDATE photos SET removed_at = '2026-01-01', removed_by = ? WHERE id = 2", [$this->grower->id]);
        unlink($this->folder . '/bbbb.jpg');

        $found = $this->check();
        $this->assertSame(['photo 1: file aaaa_thumb.jpg is missing'], $found['Photo rows have their files']);
        $this->assertSame([
            'file zzzz.jpg: no photo row names it',
            'file bbbb_thumb.jpg: photo 2 was taken down, but the file is still there',
        ], $found['Files in the photo folder belong to a photo']);
    }

    public function testAMissingPhotoFolderIsSaid(): void
    {
        $this->folder .= '-gone';
        $problems = $this->check()['Photo rows have their files'];
        $this->folder = substr($this->folder, 0, -strlen('-gone'));

        $this->assertTrue(str_starts_with($problems[0], 'the photo folder does not exist'));
        $this->assertSame(5, count($problems), 'The folder, then the four files of the two photos.');
    }

    // ---- Helpers -------------------------------------------------------------

    /**
     * Copy the test database to a file and check it as the tool does.
     *
     * @return array<string, list<string>> title => problems
     */
    private function check(): array
    {
        $found = [];
        foreach (IntegrityCheck::open($this->copy(), $this->folder)->run() as $finding) {
            $found[$finding->title] = $finding->problems;
        }

        return $found;
    }

    private function copy(): string
    {
        if (is_file($this->file)) {
            unlink($this->file);
        }
        $this->db->run('VACUUM INTO ?', [$this->file]);

        return $this->file;
    }

    /** A photo row with both its files. */
    private function photo(string $entityType, int $entityId, string $name): void
    {
        $this->db->insert('photos', [
            'entity_type' => $entityType, 'entity_id' => $entityId, 'file_name' => $name,
            'width' => 800, 'height' => 600, 'uploaded_by' => $this->grower->id, 'created_at' => Clock::now(),
        ]);
        file_put_contents($this->folder . "/$name.jpg", 'x');
        file_put_contents($this->folder . "/{$name}_thumb.jpg", 'x');
    }

    /**
     * Plant a fault the database itself would refuse: foreign keys, CHECKs
     * and migration 0044's stage triggers are switched off for $plant only.
     * The test database is in memory; the triggers are dropped from it alone.
     */
    private function withoutGuards(callable $plant): void
    {
        $this->db->run('PRAGMA foreign_keys = OFF');
        $this->db->run('PRAGMA ignore_check_constraints = ON');
        foreach ($this->db->fetchColumn("SELECT name FROM sqlite_master WHERE type = 'trigger' AND name LIKE '%stage_guard%'") as $trigger) {
            $this->db->run('DROP TRIGGER ' . $trigger);
        }
        $plant();
        $this->db->run('PRAGMA ignore_check_constraints = OFF');
        $this->db->run('PRAGMA foreign_keys = ON');
    }
}
