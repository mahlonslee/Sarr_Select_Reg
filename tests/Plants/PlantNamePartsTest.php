<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Plants;

use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\Migrator;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\PlantInput;
use SarrSelectReg\Plants\Stage;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;
use SarrSelectReg\Users\Role;
use SarrSelectReg\Users\UserRepository;

/**
 * The name in parts (D159, answer a; PLANT_PAGE_PLAN.md step 4): the
 * migration, the save and its history, the form, the Identity card, and that
 * every page which reads a name reads the full name.
 *
 * SARR-000001 ("Old clone") has a typed name and no parts; SARR-000002 has
 * all four parts and its name is made from them. Both are entered directly by
 * $grower. How the name is put together is tested in PlantNameTest.
 */
final class PlantNamePartsTest extends ControllerTestCase
{
    private const PARTS = ['species_or_hybrid' => 'flava', 'variety' => 'var. atropurpurea', 'clone_name' => 'Kimber Red Ruffles', 'breeder_code' => 'MK F195'];
    private const MADE = 'Sarracenia flava var. atropurpurea Kimber Red Ruffles';

    private Plant $typed;
    private Plant $inParts;

    public function setUp(): void
    {
        parent::setUp();
        $this->typed = $this->add(['name' => 'Old clone']);
        $this->inParts = $this->add(self::PARTS);
    }

    // ---- The migration -------------------------------------------------------

    public function testTheMigrationLeavesPlantsOnRecordWithTheirNamesAsTypedAndThePartsEmpty(): void
    {
        // A database as it stood before 0038, with a named and an unnamed plant in it.
        $all = dirname(__DIR__, 2) . '/database/migrations';
        $folder = sys_get_temp_dir() . '/sarrreg_before_0038_' . bin2hex(random_bytes(4));
        mkdir($folder);
        try {
            foreach (glob($all . '/*.sql') ?: [] as $file) {
                if (strcmp(basename($file), '0038') < 0) {
                    copy($file, $folder . '/' . basename($file));
                }
            }
            $db = new Database(':memory:');
            (new Migrator($db, $folder))->migrate();
            $userId = (new UserRepository($db))->create('Gail Grower', 'gail@example.org', self::unusedPasswordHash(), Role::Grower);
            $insert = "INSERT INTO plants (name, name_key, created_by, created_at) VALUES (?, ?, ?, '2026-12-01 10:00:00')";
            $db->run($insert, ['xMoorei Hot Lips', 'xmoorei hot lips', $userId]);
            $db->run($insert, [null, null, $userId]);
            $before = $db->fetchAll('SELECT * FROM plants ORDER BY id');

            copy($all . '/0038_add_plant_name_parts.sql', $folder . '/0038_add_plant_name_parts.sql');
            $this->assertSame(['0038_add_plant_name_parts.sql'], (new Migrator($db, $folder))->migrate());
            $after = $db->fetchAll('SELECT * FROM plants ORDER BY id');
        } finally {
            array_map('unlink', glob($folder . '/*') ?: []);
            rmdir($folder);
        }

        $new = ['species_or_hybrid' => null, 'variety' => null, 'clone_name' => null, 'breeder_code' => null, 'breeder_code_key' => null, 'name_from_parts' => 0];
        foreach ($after as $index => $row) {
            $this->assertSame($before[$index] + $new, $row, 'Every old column as it was; the new ones empty, the name marked as typed.');
        }
        $this->assertSame('xMoorei Hot Lips', $after[0]['name']);
    }

    // ---- The save ------------------------------------------------------------

    public function testThePartsAreStoredAsTypedAndTheFullNameIsMadeFromThem(): void
    {
        $row = $this->row($this->inParts->id);

        $this->assertSame(self::PARTS, array_intersect_key($row, self::PARTS));
        $this->assertSame(self::MADE, $row['name']);
        $this->assertSame('sarracenia flava var. atropurpurea kimber red ruffles', $row['name_key']);
        $this->assertSame('mk f195', $row['breeder_code_key']);
        $this->assertSame(1, (int) $row['name_from_parts']);
        $this->assertSame(self::MADE, $this->inParts->name);
        $this->assertTrue($this->inParts->nameIsFromParts);
    }

    public function testATypedNameIsKeptAsTypedWithOrWithoutParts(): void
    {
        $row = $this->row($this->typed->id);
        $this->assertSame('Old clone', $row['name']);
        $this->assertSame(0, (int) $row['name_from_parts']);
        $this->assertSame([], $this->typed->nameParts());

        $both = $this->add(['name' => 'Clone 3'] + self::PARTS);
        $this->assertSame('Clone 3', $both->name);
        $this->assertFalse($both->nameIsFromParts);
        $this->assertSame(array_values(self::PARTS), array_values($both->nameParts()));
    }

    public function testEverythingIsOptionalAndABreederCodeAloneMakesNoName(): void
    {
        $bare = $this->add([]);
        $this->assertSame(null, $bare->name);
        $this->assertSame([], $bare->nameParts());

        $coded = $this->add(['breeder_code' => 'MK F195']);
        $this->assertSame(null, $coded->name);
        $this->assertFalse($coded->nameIsFromParts);
        $this->assertSame(['Breeder code' => 'MK F195'], $coded->nameParts());
    }

    public function testTheBreederCodeIsNeverInTheFullName(): void
    {
        $this->assertFalse(str_contains((string) $this->inParts->name, 'MK F195'));
    }

    public function testClearingTheTypedNameLetsThePartsMakeItAndTypingOneTakesOver(): void
    {
        $both = $this->add(['name' => 'Clone 3'] + self::PARTS);

        $this->update($both, self::PARTS);
        $this->assertSame(self::MADE, $this->found($both)->name);
        $this->assertTrue($this->found($both)->nameIsFromParts);

        $this->update($both, ['name' => 'Clone 3 again'] + self::PARTS);
        $this->assertSame('Clone 3 again', $this->found($both)->name);
        $this->assertFalse($this->found($both)->nameIsFromParts);
    }

    public function testEmptyingEveryPartOfAMadeNameLeavesThePlantWithoutAName(): void
    {
        $this->update($this->inParts, []);

        $this->assertSame(null, $this->found($this->inParts)->name);
        $this->assertSame(null, $this->row($this->inParts->id)['name_key']);
    }

    public function testAMadeNameThatIsTooLongIsRefusedNotCut(): void
    {
        $long = ['species_or_hybrid' => str_repeat('a', 40), 'variety' => str_repeat('b', 40), 'clone_name' => str_repeat('c', 40)];
        $error = $this->assertThrows(ValidationException::class, fn () => $this->update($this->inParts, $long));
        \assert($error instanceof ValidationException);

        $this->assertSame(['name'], array_keys($error->errors()));
        $this->assertTrue(str_contains($error->errors()['name'], 'The name made from the parts'));
        $this->assertTrue(str_contains($error->errors()['name'], 'longer than 100 characters'));
        $this->assertSame(self::MADE, $this->found($this->inParts)->name, 'Nothing was saved.');

        // A shorter typed name gets the same parts through.
        $this->update($this->inParts, ['name' => 'Short'] + $long);
        $this->assertSame('Short', $this->found($this->inParts)->name);
    }

    public function testAPartThatIsTooLongIsRefusedUnderItsOwnField(): void
    {
        $error = $this->assertThrows(ValidationException::class, fn () => $this->update($this->typed, ['name' => 'Old clone', 'breeder_code' => str_repeat('x', 61)]));
        \assert($error instanceof ValidationException);

        $this->assertSame(['breeder_code'], array_keys($error->errors()));
    }

    public function testAPlantPickedOutOfAGrowoutTakesThePartsToo(): void
    {
        $picked = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['clone_name' => '"Seedling A"', 'breeder_code' => 'G1'], []);

        $this->assertSame('Sarracenia Seedling A', $picked->name);
        $this->assertSame('Seedling A', $picked->cloneName);
        $this->assertSame('G1', $picked->breederCode);
    }

    public function testTheNameRuleFromCultivarUpwardReadsTheFullName(): void
    {
        // Two Cultivars cannot share a name, however the name came about.
        $this->db->run('UPDATE plants SET stage = ? WHERE id IN (?, ?)', [Stage::Cultivar->value, $this->typed->id, $this->inParts->id]);

        $taken = $this->assertThrows(ValidationException::class, fn () => $this->update($this->typed, ['name' => strtoupper(self::MADE), 'clone_name' => 'Kimber Red Ruffles']));
        \assert($taken instanceof ValidationException);
        $this->assertSame(['name'], array_keys($taken->errors()));

        // The same through the parts: SARR-000001 cannot be given parts that make SARR-000002's name ...
        $this->assertThrows(ValidationException::class, fn () => $this->update($this->typed, array_diff_key(self::PARTS, ['breeder_code' => 0])));
        // ... and a Cultivar cannot lose its name by having its parts emptied.
        $this->assertThrows(ValidationException::class, fn () => $this->update($this->inParts, []));
        $this->assertSame(self::MADE, $this->found($this->inParts)->name);
    }

    // ---- History -------------------------------------------------------------

    public function testAChangedPartIsInTheHistoryWithTheNameItChanged(): void
    {
        $this->update($this->inParts, ['variety' => 'var. rugelii', 'breeder_code' => 'MK F200'] + self::PARTS);

        $this->assertSame([
            ['field' => 'variety', 'old_value' => 'var. atropurpurea', 'new_value' => 'var. rugelii'],
            ['field' => 'breeder_code', 'old_value' => 'MK F195', 'new_value' => 'MK F200'],
            ['field' => 'name', 'old_value' => self::MADE, 'new_value' => 'Sarracenia flava var. rugelii Kimber Red Ruffles'],
        ], $this->edits($this->inParts));
    }

    public function testFillingThePartsOfATypedNameLogsThePartsAndLeavesTheNameAlone(): void
    {
        $this->update($this->typed, ['name' => 'Old clone', 'species_or_hybrid' => 'flava']);

        $this->assertSame([['field' => 'species_or_hybrid', 'old_value' => null, 'new_value' => 'flava']], $this->edits($this->typed));
        $this->assertSame('Old clone', $this->found($this->typed)->name);
    }

    public function testSavingWithNothingChangedLogsNothing(): void
    {
        foreach ([$this->typed, $this->inParts] as $plant) {
            $this->assertFalse($this->update($plant, PlantInput::toFormInput($plant)));
            $this->assertSame([], $this->edits($plant));
        }
    }

    public function testAModeratorChangingSomeoneElsesPartsGivesAReason(): void
    {
        $change = ['name' => 'Old clone', 'no_cross' => '1', 'clone_name' => 'Big Red'];

        $this->assertModeratorMustGiveAReason($this->typed->path(), $this->grower, $change, 'plant');
        $this->assertSame('Big Red', $this->found($this->typed)->cloneName);
    }

    // ---- The form ------------------------------------------------------------

    public function testEveryPlantFormHasTheIdentityGroupWithHelpForEachBox(): void
    {
        foreach (['/plants/new', $this->growout->path() . '/plants/new', $this->typed->path() . '/edit'] as $path) {
            $form = self::oneLine($this->send('GET', $path, $this->grower)->body());

            $this->assertTrue(str_contains($form, '<legend>Identity (optional)</legend>'), $path);
            foreach (['species_or_hybrid' => 'Species or hybrid', 'variety' => 'Variety', 'clone_name' => 'Clone name', 'breeder_code' => 'Breeder code'] as $part => $label) {
                $this->assertTrue(str_contains($form, '<label for="field-' . $part . '">' . $label . '</label> <div class="form-field__help" id="field-' . $part . '-help">'), "$path: $part");
            }
            $this->assertTrue(str_contains($form, '<label for="field-name">Full name (leave empty to have it made from the parts)</label>'), $path);
            $this->assertTrue(strpos($form, 'id="field-breeder_code"') < strpos($form, 'id="field-name"'), 'The full name stands under the parts.');
            $this->assertTrue(str_contains($form, 'var. atropurpurea') && str_contains($form, '× moorei'), 'The help says the parts print as typed.');
        }
    }

    public function testSpeciesAndVarietySuggestWhatOtherPlantsHaveMostUsedFirst(): void
    {
        $this->add(['species_or_hybrid' => 'leucophylla', 'variety' => 'var. alba']);
        $this->add(['species_or_hybrid' => 'leucophylla']);
        $removed = $this->add(['species_or_hybrid' => 'gone']);
        $this->db->run("UPDATE plants SET deleted_at = '2026-12-02 10:00:00', deleted_by = ?, delete_reason = 'entered twice' WHERE id = ?", [$this->grower->id, $removed->id]);

        $this->assertSame(
            ['species_or_hybrid' => ['leucophylla', 'flava'], 'variety' => ['var. alba', 'var. atropurpurea']],
            $this->app()->plantRepository()->namePartsInUse()
        );

        $form = self::oneLine($this->send('GET', '/plants/new', $this->grower)->body());
        $this->assertTrue(str_contains($form, 'list="field-species_or_hybrid-suggestions"'));
        $this->assertTrue(str_contains($form, '<datalist id="field-species_or_hybrid-suggestions"> <option value="leucophylla"></option> <option value="flava"></option> </datalist>'));
        $this->assertTrue(str_contains($form, '<datalist id="field-variety-suggestions">'));
        $this->assertFalse(str_contains($form, 'field-clone_name-suggestions') || str_contains($form, 'field-breeder_code-suggestions'));
    }

    public function testSuggestionsIgnoreCaseAndOfferTheSpellingUsedMost(): void
    {
        $this->add(['species_or_hybrid' => 'Leucophylla']);
        $this->add(['species_or_hybrid' => 'leucophylla']);
        $this->add(['species_or_hybrid' => 'leucophylla']);
        $this->add(['species_or_hybrid' => 'Minor']);
        $this->add(['species_or_hybrid' => 'MINOR']);
        $this->add(['variety' => 'Var. Alba']);
        $this->add(['variety' => 'var. alba']);

        // The setUp's plants have "flava" (once) and "var. atropurpurea" (once).
        $inUse = $this->app()->plantRepository()->namePartsInUse();
        $this->assertSame(['leucophylla', 'MINOR', 'flava'], $inUse['species_or_hybrid'], 'Each word once; on a tie, capitals first.');
        $this->assertSame(['Var. Alba', 'var. atropurpurea'], $inUse['variety']);
    }

    public function testTheEditFormShowsFullNameEmptyForAMadeNameAndFilledForATypedOne(): void
    {
        $made = self::oneLine($this->send('GET', $this->inParts->path() . '/edit', $this->grower)->body());
        $this->assertTrue(str_contains($made, 'name="name" value=""'));
        $this->assertTrue(str_contains($made, 'name="clone_name" value="Kimber Red Ruffles"'));
        $this->assertTrue(str_contains($made, 'name="breeder_code" value="MK F195"'));

        $typed = self::oneLine($this->send('GET', $this->typed->path() . '/edit', $this->grower)->body());
        $this->assertTrue(str_contains($typed, 'name="name" value="Old clone"'));
        $this->assertTrue(str_contains($typed, 'name="species_or_hybrid" value=""'));
    }

    public function testAPlantIsAddedInPartsThroughTheForm(): void
    {
        $sent = $this->send('POST', '/plants/new', $this->grower, ['no_cross' => '1', 'species_or_hybrid' => ' × moorei ', 'clone_name' => "'Hot Lips'"]);

        $this->assertRedirect($sent, '/plants/SARR-000003');
        $this->assertSame('Sarracenia × moorei Hot Lips', $this->app()->plantRepository()->find(3)?->name);
    }

    public function testARefusedFormComesBackWithThePartsAsTyped(): void
    {
        $sent = $this->send('POST', $this->typed->path() . '/edit', $this->grower, [
            'no_cross' => '1', 'name' => '', 'species_or_hybrid' => 'flava', 'variety' => str_repeat('v', 61),
        ]);
        $form = self::oneLine($sent->body());

        $this->assertSame(422, $sent->status());
        $this->assertTrue(str_contains($form, 'name="species_or_hybrid" value="flava"'));
        $this->assertTrue(str_contains($form, 'id="field-variety-error"'));
        $this->assertSame('Old clone', $this->found($this->typed)->name);
    }

    // ---- The Identity card and the heading ------------------------------------

    public function testTheCardShowsThePartsOfAMadeNameAndTheHeadingShowsItWhole(): void
    {
        foreach ([null, $this->grower] as $viewer) {
            $page = self::oneLine($this->send('GET', $this->inParts->path(), $viewer)->body());

            $this->assertSame(
                '<dt>Species or hybrid</dt> <dd>flava</dd> <dt>Variety</dt> <dd>var. atropurpurea</dd> '
                . '<dt>Clone name</dt> <dd>Kimber Red Ruffles</dd> <dt>Breeder code</dt> <dd>MK F195</dd>',
                self::facts($page)
            );
            $heading = substr($page, (int) strpos($page, '<h1'), 400);
            $this->assertTrue(str_contains($heading, 'Sarracenia flava var. atropurpurea Kimber Red Ruffles'));
        }
    }

    public function testTheCardShowsATypedNameAsBeforeAndNotNamedForNone(): void
    {
        $this->assertSame('<dt>Name</dt> <dd>Old clone</dd>', self::facts(self::oneLine($this->send('GET', $this->typed->path())->body())));

        $bare = $this->add([]);
        $this->assertSame('<dt>Name</dt> <dd><span class="muted">Not named</span></dd>', self::facts(self::oneLine($this->send('GET', $bare->path())->body())));
    }

    public function testATypedNameWithPartsShowsBothAndOnlyFilledPartsHaveARow(): void
    {
        $both = $this->add(['name' => 'Clone 3', 'species_or_hybrid' => 'flava', 'breeder_code' => 'MK F195']);

        $this->assertSame(
            '<dt>Name</dt> <dd>Clone 3</dd> <dt>Species or hybrid</dt> <dd>flava</dd> <dt>Breeder code</dt> <dd>MK F195</dd>',
            self::facts(self::oneLine($this->send('GET', $both->path())->body()))
        );
    }

    public function testTheMergeWarningNamesThePartsAsNotCopied(): void
    {
        $page = self::oneLine($this->send('GET', $this->typed->path(), $this->moderator)->body());

        $this->assertTrue(str_contains($page, "This record's name and its parts, makeup"));
    }

    // ---- Everything else reads the full name ----------------------------------

    public function testThePlantsListAndItsSearchShowAndFindTheFullName(): void
    {
        $list = $this->send('GET', '/plants')->body();
        $this->assertTrue(str_contains($list, 'Old clone'));
        $this->assertTrue(str_contains($list, 'Sarracenia flava var. atropurpurea Kimber Red Ruffles'));

        $this->assertSame(['SARR-000001'], $this->foundBy('old CLONE'));
        $this->assertSame(['SARR-000002'], $this->foundBy('kimber red'));
        $this->assertSame(['SARR-000002'], $this->foundBy('sarracenia flava var. atro'));
    }

    public function testTheSearchFindsAPlantByItsBreederCode(): void
    {
        $this->assertSame(['SARR-000002'], $this->foundBy('MK F195'));
        $this->assertSame(['SARR-000002'], $this->foundBy('mk  f1'));
        $this->assertSame([], $this->foundBy('MK F999'));

        $page = $this->send('GET', '/plants', null, [], ['q' => 'mk f195'])->body();
        $this->assertTrue(str_contains($page, 'SARR-000002') && !str_contains($page, 'SARR-000001'));
    }

    public function testSameNameComparesTheFullNameHoweverItCameAbout(): void
    {
        $twin = $this->add(['name' => strtolower(self::MADE)]);
        $service = $this->app()->plantService();

        $this->assertSame([$twin->id], array_map(static fn (Plant $plant): int => $plant->id, $service->sameNamed($this->inParts)));
        $this->assertTrue(str_contains($this->send('GET', $this->inParts->path())->body(), '<dt>Same name</dt>'));
        $this->assertSame([], $service->sameNamed($this->typed));
    }

    public function testACrossPageShowsTheFullNameOfAPlantPickedOutOfIt(): void
    {
        $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Typed seedling'], []);
        $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['clone_name' => 'Made Seedling'], []);
        $page = $this->send('GET', $this->growout->path())->body();

        $this->assertTrue(str_contains($page, 'Typed seedling'));
        $this->assertTrue(str_contains($page, 'Sarracenia Made Seedling'));
    }

    // ---- Helpers -------------------------------------------------------------

    /** @param array<string, mixed> $input the name and its parts */
    private function add(array $input): Plant
    {
        return $this->app()->plantService()->createDirect($this->grower, ['no_cross' => true] + $input, []);
    }

    /** @param array<string, mixed> $input the name and its parts; a part left out is sent empty */
    private function update(Plant $plant, array $input): bool
    {
        return $this->app()->plantService()->update($this->grower, $plant->id, ['no_cross' => true] + $input, []);
    }

    private function found(Plant $plant): Plant
    {
        return $this->app()->plantRepository()->find($plant->id) ?? $this->fail('The plant is gone.');
    }

    /** @return array<string, mixed> the plant's row as stored */
    private function row(int $plantId): array
    {
        return $this->db->fetchOne('SELECT * FROM plants WHERE id = ?', [$plantId]) ?? [];
    }

    /** @return list<array{field: string, old_value: ?string, new_value: ?string}> the plant's logged edits, oldest first */
    private function edits(Plant $plant): array
    {
        return $this->db->fetchAll(
            "SELECT field, old_value, new_value FROM change_log WHERE entity_type = 'plant' AND entity_id = ? AND action = 'edit' ORDER BY id",
            [$plant->id]
        );
    }

    /** @return list<string> the IDs of the plants the search on /plants finds, in order */
    private function foundBy(string $text): array
    {
        return array_map(static fn (Plant $plant): string => $plant->code(), $this->app()->plantSearch()->plantsNamed($text)['rows']);
    }

    /** The rows of the Identity card. */
    private static function facts(string $page): string
    {
        $start = (int) strpos($page, '<h2>Identity</h2>');
        $from = (int) strpos($page, '<dl class="facts">', $start) + strlen('<dl class="facts">');

        return trim(substr($page, $from, (int) strpos($page, '</dl>', $from) - $from));
    }

    private static function oneLine(string $html): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $html));
    }
}
