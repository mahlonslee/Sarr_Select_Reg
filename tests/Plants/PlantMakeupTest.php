<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Plants;

use SarrSelectReg\Core\Csrf;
use SarrSelectReg\Core\RecordCode;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\Response;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Fields\OptionList;
use SarrSelectReg\Fields\RecordType;
use SarrSelectReg\Plants\HybridClass;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\PlantMakeup;
use SarrSelectReg\Plants\PlantMakeupRepository;
use SarrSelectReg\Plants\PlantMakeupService;
use SarrSelectReg\Plants\Species;
use SarrSelectReg\Plants\SpeciesShare;
use SarrSelectReg\Plants\Variety;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * A plant's makeup: its hybrid class and species shares (D159, answer c;
 * PLANT_PAGE_PLAN.md step 2). The rules, the form, the history, the Makeup
 * card and the class pill, and the species list under Admin > Dropdown lists.
 *
 * SARR-000001 is entered directly by $grower (who may edit it); the viewers
 * are a visitor (null), $otherGrower, $grower and $moderator.
 */
final class PlantMakeupTest extends ControllerTestCase
{
    private const PAGE = '/plants/SARR-000001';

    private Plant $plant;

    public function setUp(): void
    {
        parent::setUp();
        $this->plant = $this->app()->plantService()->createDirect($this->grower, ['no_cross' => true, 'name' => 'Old clone'], []);
    }

    // ---- The migration -------------------------------------------------------

    public function testTheSpeciesListOffersTheOwnersEightSpeciesInOrder(): void
    {
        $names = array_map(static fn (Species $species): string => $species->name, $this->offered());

        // 0036's nine, less Alabamensis, which with 0042's five forms became a variety in 0051 (D193).
        $this->assertSame(['Alata', 'Flava', 'Leucophylla', 'Minor', 'Psittacina', 'Purpurea', 'Rubra', 'Oreophila'], $names);
        $this->assertSame(1, (int) $this->db->fetchValue('SELECT COUNT(*) FROM option_lists WHERE system_key = ?', [OptionList::SPECIES]));
    }

    public function testTheDatabaseTakesOnlyTheThreeClassesAndSharesUpToAHundred(): void
    {
        foreach (HybridClass::cases() as $class) {
            $this->db->run('UPDATE plants SET hybrid_class = ? WHERE id = 1', [$class->value]);
        }
        $this->assertThrows(\PDOException::class, fn () => $this->db->run("UPDATE plants SET hybrid_class = 'mixed' WHERE id = 1"));
        $share = 'INSERT INTO plant_species_shares (plant_id, species_item_id, variety_item_id, percent) VALUES (1, ?, ?, ?)';
        $this->assertThrows(\PDOException::class, fn () => $this->db->run($share, [$this->id('Flava'), null, 100.5]));
        $this->assertThrows(\PDOException::class, fn () => $this->db->run($share, [$this->id('Flava'), null, 0]));
        // One share per species and variety, "no variety" counting as one.
        $this->db->run($share, [$this->id('Flava'), null, 50]);
        $this->assertThrows(\PDOException::class, fn () => $this->db->run($share, [$this->id('Flava'), null, 10]));
        $this->db->run($share, [$this->id('Flava'), $this->varietyId('Flava', 'Maxima'), 10]);
        $this->assertThrows(\PDOException::class, fn () => $this->db->run($share, [$this->id('Flava'), $this->varietyId('Flava', 'Maxima'), 10]));
    }

    // ---- The rules -----------------------------------------------------------

    public function testAClassAndSharesAreSavedAndReadBack(): void
    {
        $this->save('simple_hybrid', ['Flava' => '50', 'Leucophylla' => '50']);
        $makeup = $this->app()->plantMakeupService()->of($this->plant->id);

        $this->assertSame(HybridClass::SimpleHybrid, $makeup->class);
        $this->assertSame('Two-species hybrid: Flava 50%, Leucophylla 50%', $makeup->line());
    }

    public function testEverythingIsOptional(): void
    {
        $this->save('', []);
        $this->assertTrue($this->app()->plantMakeupService()->of($this->plant->id)->isEmpty());

        $this->save('complex_hybrid', []);
        $this->assertSame('Complex Hybrid', $this->app()->plantMakeupService()->of($this->plant->id)->line());

        $this->save('', ['Rubra' => '100']);
        $this->assertSame('Rubra 100%', $this->app()->plantMakeupService()->of($this->plant->id)->line());
    }

    public function testSharesMayHaveDecimalsAndTotalLessThanAHundred(): void
    {
        $this->save('complex_hybrid', ['Flava' => '12.5', 'Minor' => '37,5', 'Purpurea' => '25 %']);
        $makeup = $this->app()->plantMakeupService()->of($this->plant->id);

        $this->assertSame('Complex Hybrid: Flava 12.5%, Minor 37.5%, Purpurea 25%, Unknown 25%', $makeup->line());
        $this->assertSame(25.0, $makeup->unknownPercent());
    }

    public function testThirdsThatAddToAHundredAreNotTakenForMore(): void
    {
        $this->save('complex_hybrid', ['Flava' => '33.33', 'Minor' => '33.33', 'Purpurea' => '33.34']);

        $this->assertSame(0.0, $this->app()->plantMakeupService()->of($this->plant->id)->unknownPercent());
    }

    public function testSharesCannotTotalMoreThanAHundred(): void
    {
        $errors = $this->refused('simple_hybrid', ['Flava' => '60', 'Leucophylla' => '50']);

        $this->assertTrue(str_contains($errors['makeup.total'], 'add up to 110%'));
        $this->assertTrue($this->app()->plantMakeupService()->of($this->plant->id)->isEmpty(), 'Nothing was saved.');
    }

    public function testAShareIsANumberFromNoughtToAHundredWithTwoDecimalsAtMost(): void
    {
        foreach (['half', '-5', '12.345', '1e2', '101'] as $typed) {
            $errors = $this->refused('', ['Flava' => $typed]);
            $this->assertTrue(isset($errors['makeup.row.0.percent']), "\"$typed\" is refused.");
        }
    }

    public function testAnEmptyRowIsNoShareAndASpeciesNeedsItsShare(): void
    {
        $this->saveRows('', [['species' => '', 'variety' => '', 'percent' => ''], $this->row('Rubra', '100')]);

        $this->assertSame('Rubra 100%', $this->app()->plantMakeupService()->of($this->plant->id)->line());
        $this->assertSame(1, (int) $this->db->fetchValue('SELECT COUNT(*) FROM plant_species_shares'));

        foreach (['', '0'] as $typed) {
            $errors = $this->refusedRows('', [$this->row('Flava', $typed)]);
            $this->assertTrue(str_contains($errors['makeup.row.0.percent'], 'Type this share'), "\"$typed\" for a species is refused.");
        }
        $errors = $this->refusedRows('', [['species' => '', 'variety' => '', 'percent' => '50']]);
        $this->assertTrue(str_contains($errors['makeup.row.0.species'], 'Choose the species'));
    }

    // ---- Varieties (D193) -----------------------------------------------------

    public function testAShareKeepsItsVarietyAndAPlantMayHoldTwoVarietiesOfOneSpecies(): void
    {
        $this->save('pure_species', ['Purpurea var. Venosa' => '50', 'Purpurea var. Montana' => '50']);
        $makeup = $this->app()->plantMakeupService()->of($this->plant->id);

        $this->assertSame('Pure Species: Purpurea var. Montana 50%, Purpurea var. Venosa 50%', $makeup->line(), 'Two varieties are still one species; the variety list\'s order.');
        $this->assertSame([$this->id('Purpurea')], $makeup->speciesIds());
        $this->assertSame('P. Montana 50, P. Venosa 50', $makeup->shortLine());
        $this->assertSame(['purpurea_montana', 'purpurea_venosa'], array_column($makeup->barParts(), 'colour'), 'The forms keep their shades.');

        $this->save('simple_hybrid', ['Flava var. Rubricorpora' => '50', 'Minor var. Okefenokeensis' => '25', 'Minor' => '25']);
        $makeup = $this->app()->plantMakeupService()->of($this->plant->id);
        $this->assertSame('Two-species hybrid: Flava var. Rubricorpora 50%, Minor 25%, Minor var. Okefenokeensis 25%', $makeup->line());
        $this->assertSame('F. Rubricorpora 50, Minor 25, M. Oke 25', $makeup->shortLine());
        $this->assertSame(['flava', 'minor', 'minor'], array_column($makeup->barParts(), 'colour'), 'A variety with no colour of its own takes its species\'.');
    }

    public function testAVarietyMustBelongToItsRowsSpecies(): void
    {
        $errors = $this->refusedRows('', [['species' => (string) $this->id('Flava'), 'variety' => (string) $this->varietyId('Purpurea', 'Venosa'), 'percent' => '50']]);

        $this->assertSame('Choose a variety of Flava, or "No variety recorded".', $errors['makeup.row.0.variety']);
        $this->assertTrue($this->app()->plantMakeupService()->of($this->plant->id)->isEmpty());
    }

    public function testTheSameSpeciesAndVarietyCannotBeInTwoRows(): void
    {
        $errors = $this->refusedRows('', [$this->row('Purpurea var. Venosa', '30'), $this->row('Purpurea var. Venosa', '20')]);

        $this->assertTrue(str_contains($errors['makeup.row.1.species'], 'Purpurea var. Venosa is in another row too'));
    }

    public function testChangingOnlyAVarietyIsLoggedAsOneRowUnderTheSpecies(): void
    {
        $this->save('', ['Purpurea' => '100']);
        $this->save('', ['Purpurea var. Venosa' => '100']);
        $this->save('', ['Purpurea var. Montana' => '100']);

        // R3-11: not "Purpurea share 100% → (empty)" and then "Purpurea var. Venosa share (empty) → 100%".
        $this->assertSame([
            ['field' => 'species_share:Purpurea', 'old_value' => null, 'new_value' => '100%'],
            ['field' => 'species_share:Purpurea', 'old_value' => 'no variety', 'new_value' => 'var. Venosa'],
            ['field' => 'species_share:Purpurea', 'old_value' => 'var. Venosa', 'new_value' => 'var. Montana'],
        ], $this->loggedShares());
        $this->assertSame('Purpurea var. Montana 100%', $this->app()->plantMakeupService()->of($this->plant->id)->line());
    }

    public function testAChangeOfSpeciesOrOfSizeStaysTwoRows(): void
    {
        $this->save('', ['Flava' => '100']);
        $this->save('', ['Purpurea' => '100']);
        $this->save('', ['Purpurea var. Venosa' => '50']);

        $this->assertSame([
            ['field' => 'species_share:Flava', 'old_value' => null, 'new_value' => '100%'],
            ['field' => 'species_share:Flava', 'old_value' => '100%', 'new_value' => null],
            ['field' => 'species_share:Purpurea', 'old_value' => null, 'new_value' => '100%'],
            ['field' => 'species_share:Purpurea', 'old_value' => '100%', 'new_value' => null],
            ['field' => 'species_share:Purpurea var. Venosa', 'old_value' => null, 'new_value' => '50%'],
        ], $this->loggedShares());
    }

    public function testTwoVarietiesOfASpeciesChangedAtOnceAreNotPairedByGuess(): void
    {
        $this->save('', ['Purpurea var. Venosa' => '50', 'Purpurea var. Montana' => '50']);
        $this->save('', ['Purpurea var. Rosea' => '50', 'Purpurea' => '50']);

        $logged = array_slice($this->loggedShares(), 2);
        $this->assertSame(4, count($logged), 'Two off and two on: which became which is not known.');
        $this->assertSame([], array_values(array_filter($logged, static fn (array $row): bool => $row['old_value'] !== null && $row['new_value'] !== null)));
    }

    public function testARetiredVarietyStaysOnPlantsThatHaveItAndIsNotOfferedToOthers(): void
    {
        $this->save('', ['Rubra var. Wherryi' => '100']);
        $this->listItems->setItemActive($this->admin, $this->varietyId('Rubra', 'Wherryi'), false);
        $makeups = $this->app()->plantMakeupService();

        $this->assertSame('Rubra var. Wherryi 100%', $makeups->of($this->plant->id)->line());
        $held = array_map(static fn ($variety): string => $variety->name, $makeups->varietiesOffered($makeups->of($this->plant->id)));
        $this->assertTrue(in_array('Wherryi', $held, true), 'Still on its own form.');
        $new = array_map(static fn ($variety): string => $variety->name, $makeups->varietiesOffered(new PlantMakeup(null, [])));
        $this->assertFalse(in_array('Wherryi', $new, true), 'Not offered for a new plant.');
        $this->assertSame(24, count($new));
    }

    public function testTheVarietyListCannotBeDeletedAndAVarietyInUseCannotMove(): void
    {
        $this->save('', ['Flava var. Maxima' => '100']);
        $varietyList = (int) $this->db->fetchValue('SELECT id FROM option_lists WHERE system_key = ?', [OptionList::VARIETIES]);

        $this->assertThrows(ValidationException::class, fn () => $this->lists->deleteList($this->admin, $varietyList));
        $this->assertThrows(ValidationException::class, fn () => $this->listItems->updateItem($this->admin, $this->varietyId('Flava', 'Maxima'), 'Maxima', $this->id('Alata')));
        $this->assertThrows(ValidationException::class, fn () => $this->listItems->deleteItem($this->admin, $this->varietyId('Alata', 'Cuprea')));
    }

    public function testAPureSpeciesCannotHaveTwoSpecies(): void
    {
        $errors = $this->refused('pure_species', ['Flava' => '50', 'Leucophylla' => '50']);
        $this->assertTrue(str_contains($errors['makeup.class'], 'one species'));

        // One species is fine, whatever its share; so is a pure species with no share recorded.
        $this->save('pure_species', ['Flava' => '100']);
        $this->save('pure_species', ['Flava' => '80']);
        $this->save('pure_species', []);
    }

    public function testTheClassIsNotWorkedOutFromTheShares(): void
    {
        // A backcross: two species, yet the grower calls it complex. Three species, called simple: also the grower's call.
        $this->save('complex_hybrid', ['Flava' => '75', 'Leucophylla' => '25']);
        $this->save('simple_hybrid', ['Flava' => '50', 'Leucophylla' => '25', 'Minor' => '25']);

        $this->assertSame(HybridClass::SimpleHybrid, $this->app()->plantMakeupService()->of($this->plant->id)->class);
    }

    public function testAClassContradictsTheSharesOnlyWhenTheyCannotBothBeTrue(): void
    {
        $two = ['Flava', 'Oreophila'];
        $three = ['Flava', 'Leucophylla', 'Purpurea'];

        $this->assertSame(
            'The class is Two-species hybrid (two species), but the shares name 3: Flava, Leucophylla, Purpurea.',
            HybridClass::SimpleHybrid->contradiction($three, 100)
        );
        $this->assertSame('The class is Two-species hybrid (two species), but the shares name only 1: Rubra.', HybridClass::SimpleHybrid->contradiction(['Rubra'], 100));
        $this->assertSame(
            'The class is Complex Hybrid (three or more species), but the shares name only 2: Flava, Oreophila.',
            HybridClass::ComplexHybrid->contradiction($two, 99.99)
        );
        $this->assertSame('The class is Pure Species (one species), but the shares name 2: Flava, Oreophila.', HybridClass::PureSpecies->contradiction($two, 100));

        $this->assertSame(null, HybridClass::PureSpecies->contradiction(['Flava'], 100));
        $this->assertSame(null, HybridClass::SimpleHybrid->contradiction($two, 100));
        $this->assertSame(null, HybridClass::ComplexHybrid->contradiction($three, 100));
        // The part that is "Unknown" may be the species not named; three named are too many for a Two-species hybrid whatever is unknown.
        $this->assertSame(null, HybridClass::SimpleHybrid->contradiction(['Rubra'], 50));
        $this->assertSame(null, HybridClass::ComplexHybrid->contradiction($two, 75));
        $this->assertTrue(HybridClass::SimpleHybrid->contradiction($three, 75) !== null);
    }

    public function testAHybridClassThatContradictsTheSharesIsSavedWithAWarning(): void
    {
        $warning = 'The class is Two-species hybrid (two species), but the shares name only 1: Flava.';
        $rows = [$this->row('Flava var. Maxima', '50'), $this->row('Flava', '50')];
        $form = ['name' => 'Old clone', 'no_cross' => '1', 'makeup' => ['class' => 'simple_hybrid', 'rows' => $rows]];

        [$response, $messages] = $this->sendForMessages('/plants/new', $form);
        $this->assertSame(303, $response->status());
        $this->assertTrue(str_contains($messages, $warning . ' Both are saved as you chose.'), $messages);
        $added = (int) $this->db->fetchValue('SELECT MAX(id) FROM plants');
        $this->assertSame('simple_hybrid', $this->db->fetchValue('SELECT hybrid_class FROM plants WHERE id = ?', [$added]), 'Never changed by the site.');

        // The Edit form says it while it stands, tied to the class dropdown, and is not an error.
        $page = '/plants/' . RecordCode::format('SARR', $added);
        $edit = $this->send('GET', $page . '/edit', $this->grower)->body();
        $this->assertTrue(str_contains($edit, 'id="field-makeup-class-warning">On record now: ' . $warning));
        $this->assertTrue(str_contains($edit, 'aria-describedby="field-makeup-class-help field-makeup-class-warning"'));
        $this->assertFalse(str_contains($edit, 'aria-invalid'));

        // An edit of something else does not say it again; one that settles it is quiet.
        [, $messages] = $this->sendForMessages($page . '/edit', ['name' => 'Older clone'] + $form);
        $this->assertFalse(str_contains($messages, $warning), $messages);
        $form['makeup']['class'] = 'pure_species';
        [, $messages] = $this->sendForMessages($page . '/edit', $form);
        $this->assertFalse(str_contains($messages, 'The class is'), $messages);
        $this->assertFalse(str_contains($this->send('GET', $page . '/edit', $this->grower)->body(), 'field-makeup-class-warning'));
        // An edit that brings it says so.
        $form['makeup']['class'] = 'complex_hybrid';
        [, $messages] = $this->sendForMessages($page . '/edit', $form);
        $this->assertTrue(str_contains($messages, 'The class is Complex Hybrid (three or more species), but the shares name only 1: Flava.'), $messages);
    }

    public function testAnUnknownClassIsRefused(): void
    {
        $this->assertTrue(isset($this->refused('grex', [])['makeup.class']));
    }

    public function testARetiredSpeciesStaysOnPlantsThatHaveItAndIsNotOfferedToOthers(): void
    {
        $this->save('simple_hybrid', ['Flava' => '50', 'Minor' => '50']);
        $this->listItems->setItemActive($this->admin, $this->id('Minor'), false);
        $makeups = $this->app()->plantMakeupService();

        $this->assertSame('Two-species hybrid: Flava 50%, Minor 50%', $makeups->of($this->plant->id)->line(), 'Still shown.');
        $this->assertTrue(in_array('Minor', $this->names($makeups->speciesOffered($makeups->of($this->plant->id))), true), 'Still on its own form.');
        $this->assertFalse(in_array('Minor', $this->names($this->offered()), true), 'Not offered for a new plant.');

        // Sent for a plant that does not have it, a retired species is not read.
        $errors = $this->assertThrows(ValidationException::class, fn () => $this->app()->plantService()->createDirect($this->grower, [
            'no_cross' => true, 'makeup' => ['rows' => [$this->row('Minor', '40'), $this->row('Rubra', '60')]],
        ], []));
        \assert($errors instanceof ValidationException);
        $this->assertSame('Choose one of the species in the list.', $errors->errors()['makeup.row.0.species']);
    }

    public function testPickingOutOfAGrowoutAsksForNoMakeup(): void
    {
        $picked = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, [
            'name' => 'Big Red', 'makeup' => ['class' => 'pure_species', 'rows' => [$this->row('Flava', '100')]],
        ], []);

        $this->assertTrue($this->app()->plantMakeupService()->of($picked->id)->isEmpty());
        $this->assertFalse(str_contains($this->send('GET', '/growouts/GO-000001/plants/new', $this->grower)->body(), 'name="makeup['));
    }

    // ---- The history ---------------------------------------------------------

    public function testEachChangeIsInThePlantsHistoryWithOldAndNewValues(): void
    {
        $this->save('simple_hybrid', ['Flava' => '50', 'Leucophylla' => '50']);
        $this->save('complex_hybrid', ['Flava' => '75', 'Minor' => '12.5']);

        $logged = $this->db->fetchAll(
            "SELECT field, old_value, new_value FROM change_log
             WHERE entity_type = 'plant' AND entity_id = 1 AND action = 'edit' ORDER BY id"
        );
        $this->assertSame([
            ['field' => 'hybrid_class', 'old_value' => null, 'new_value' => 'Two-species hybrid'],
            ['field' => 'species_share:Flava', 'old_value' => null, 'new_value' => '50%'],
            ['field' => 'species_share:Leucophylla', 'old_value' => null, 'new_value' => '50%'],
            ['field' => 'hybrid_class', 'old_value' => 'Two-species hybrid', 'new_value' => 'Complex Hybrid'],
            ['field' => 'species_share:Flava', 'old_value' => '50%', 'new_value' => '75%'],
            ['field' => 'species_share:Leucophylla', 'old_value' => '50%', 'new_value' => null],
            ['field' => 'species_share:Minor', 'old_value' => null, 'new_value' => '12.5%'],
        ], $logged);
    }

    public function testSavingTheSameMakeupChangesAndLogsNothing(): void
    {
        $this->save('simple_hybrid', ['Flava' => '50', 'Leucophylla' => '50']);
        $before = (int) $this->db->fetchValue('SELECT COUNT(*) FROM change_log');

        $this->assertFalse($this->save('simple_hybrid', ['Flava' => '50.0', 'Leucophylla' => '50']));
        $this->assertSame($before, (int) $this->db->fetchValue('SELECT COUNT(*) FROM change_log'));
    }

    public function testAMakeupChangeCountsAsTheRecordsLastChange(): void
    {
        $this->assertSame(null, $this->db->fetchValue('SELECT updated_by FROM plants WHERE id = 1'));
        $this->save('pure_species', []);

        $this->assertSame($this->grower->id, (int) $this->db->fetchValue('SELECT updated_by FROM plants WHERE id = 1'));
    }

    public function testAModeratorChangingSomeoneElsesMakeupGivesAReason(): void
    {
        $change = ['name' => 'Old clone', 'no_cross' => '1', 'makeup' => ['class' => 'pure_species', 'rows' => [$this->row('Alata', '100')]]];

        $this->assertModeratorMustGiveAReason(self::PAGE, $this->grower, $change, 'plant');
        $this->assertSame('Pure Species: Alata 100%', $this->app()->plantMakeupService()->of($this->plant->id)->line());
    }

    // ---- The form ------------------------------------------------------------

    public function testTheAddFormHasTheMakeupGroupWithRowsOfSpeciesVarietyAndShare(): void
    {
        $form = $this->send('GET', '/plants/new', $this->grower)->body();

        $this->assertTrue(str_contains($form, '<legend>Makeup (optional)</legend>'));
        $this->assertTrue(str_contains($form, 'name="makeup[class]"'));
        foreach (HybridClass::cases() as $class) {
            $this->assertTrue(str_contains($form, '<option value="' . $class->value . '" >' . $class->label() . '</option>'));
        }
        $this->assertSame(PlantMakeupService::MIN_ROWS, substr_count($form, '][species]"'));
        $this->assertSame(PlantMakeupService::MIN_ROWS, substr_count($form, '][percent]"'));
        $form = self::oneLine($form);
        // The variety follows its row's species, and hides for a species with none (dependent-select.js).
        $this->assertTrue(str_contains($form, '<div class="makeup-row__part makeup-row__variety" data-hide-when-empty> <label for="field-makeup-row-0-variety">Variety</label>'));
        $this->assertTrue(str_contains($form, 'data-depends-on="field-makeup-row-0-species"'));
        // "Venosa (Purpurea)" without JavaScript; "Venosa" once the list is narrowed (data-short-label, D198).
        $this->assertTrue(str_contains($form, '<option value="' . $this->varietyId('Purpurea', 'Venosa') . '" data-parent="' . $this->id('Purpurea') . '" data-short-label="Venosa" >Venosa (Purpurea)</option>'));
        $this->assertSame(8 + 1, substr_count(substr($form, (int) strpos($form, 'id="field-makeup-row-0-species"'), (int) strpos($form, '</select>', (int) strpos($form, 'id="field-makeup-row-0-species"')) - (int) strpos($form, 'id="field-makeup-row-0-species"')), '<option'), 'The eight species and None.');
        $this->assertTrue(str_contains($form, 'id="field-makeup-class-help"') && str_contains($form, 'id="field-makeup-shares-help"'), 'Each has a line of help.');
    }

    public function testTheShareBoxesLineUpWhetherOrNotARowHasAVariety(): void
    {
        // R3-14, R3-15, D198: each part has its own grid area, so a hidden variety leaves its column empty.
        $form = self::oneLine($this->send('GET', '/plants/new', $this->grower)->body());
        $this->assertTrue(str_contains($form, '<div class="makeup-row__part makeup-row__species"> <label for="field-makeup-row-0-species">'));
        $this->assertTrue(str_contains($form, '<div class="makeup-row__part makeup-row__percent"> <label for="field-makeup-row-0-percent">'));

        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/css/site.css');
        $this->assertTrue(str_contains($css, 'grid-template-areas: "species variety share";'));
        foreach (['species' => 'species', 'variety' => 'variety', 'percent' => 'share'] as $part => $area) {
            $this->assertTrue(str_contains($css, ".makeup-row__{$part} {\n    grid-area: {$area};"), $part);
        }
        // On a phone the species and the share are on one line, the variety under them.
        $phone = explode('@media (max-width: 500px)', explode('@media (max-width: 700px)', $css, 2)[1], 2)[0];
        $this->assertTrue((bool) preg_match('#\.makeup-row \{\s*grid-template-columns: [^;]+;\s*grid-template-areas:\s*"species share"\s*"variety variety";#', $phone));
    }

    public function testARunningTotalStandsUnderTheShareRows(): void
    {
        // R3-16, D198: hidden until makeup-total.js fills it, so it never shows a stale sum without JavaScript.
        $form = self::oneLine($this->send('GET', '/plants/new', $this->grower)->body());
        $this->assertTrue(str_contains($form, '<p class="makeup-total" id="field-makeup-total" role="status" hidden></p>'));
        $this->assertSame(PlantMakeupService::MIN_ROWS, substr_count($form, 'data-makeup-share'));
        $this->assertTrue(str_contains($form, 'src="/assets/js/makeup-total.js'));

        // The script reads a share as the server does, and says when the total is short of or over 100.
        $script = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/js/makeup-total.js');
        $this->assertTrue(str_contains($script, '/^\d{1,3}(\.\d{1,2})?$/'));
        $this->assertTrue(str_contains($script, "'makeup-total--over'") && str_contains($script, "'makeup-total--short'"));
    }

    public function testAPlantIsAddedWithItsMakeupThroughTheForm(): void
    {
        $sent = $this->send('POST', '/plants/new', $this->grower, [
            'no_cross' => '1', 'makeup' => ['class' => 'pure_species', 'rows' => [$this->row('Flava var. Atropurpurea', '100'), $this->row('', '')]],
        ]);

        $this->assertRedirect($sent, '/plants/SARR-000002');
        $this->assertSame('Pure Species: Flava var. Atropurpurea 100%', $this->app()->plantMakeupService()->of(2)->line());
    }

    public function testTheEditFormIsFilledWithTheMakeupOnRecord(): void
    {
        $this->save('simple_hybrid', ['Flava' => '62.5', 'Leucophylla' => '37.5']);
        $form = $this->send('GET', self::PAGE . '/edit', $this->grower)->body();

        $this->assertTrue(str_contains($form, '<option value="simple_hybrid" selected>'));
        $form = self::oneLine($form);
        $this->assertTrue(str_contains($form, '<option value="' . $this->id('Flava') . '" selected>Flava</option>'));
        $this->assertTrue(str_contains($form, 'name="makeup[rows][0][percent]" value="62.5"'));
        $this->assertTrue(str_contains($form, 'name="makeup[rows][1][percent]" value="37.5"'));
        $this->assertSame(4, substr_count($form, '][percent]"'), 'Two shares and two empty rows.');
    }

    public function testARefusedFormComesBackWithWhatWasTypedAndTheProblem(): void
    {
        $sent = $this->send('POST', self::PAGE . '/edit', $this->grower, [
            'name' => 'Old clone', 'no_cross' => '1',
            'makeup' => ['class' => 'pure_species', 'rows' => [$this->row('Flava', '70'), $this->row('Minor', 'lots')]],
        ]);
        $form = self::oneLine($sent->body());

        $this->assertSame(422, $sent->status());
        $this->assertTrue(str_contains($form, 'name="makeup[rows][0][percent]" value="70"'));
        $this->assertTrue(str_contains($form, 'name="makeup[rows][1][percent]" value="lots" aria-describedby="field-makeup-shares-help field-makeup-row-1-percent-error" aria-invalid="true"'));
        $this->assertTrue(str_contains($form, 'Type a number from 0 to 100'));
        $this->assertTrue(str_contains($form, '<option value="pure_species" selected>'));
    }

    // ---- The Makeup card and the class pill ---------------------------------

    public function testWithNothingRecordedAVisitorGetsNoCardAndTheEditorIsInvitedToFillIt(): void
    {
        foreach ([null, $this->otherGrower] as $viewer) {
            $this->assertFalse(str_contains($this->send('GET', self::PAGE, $viewer)->body(), '<h2>Makeup</h2>'));
        }
        foreach ([$this->grower, $this->moderator] as $viewer) {
            $card = self::card($this->send('GET', self::PAGE, $viewer)->body());
            $this->assertTrue(str_contains($card, 'Not recorded'));
            $this->assertTrue(str_contains($card, 'href="' . self::PAGE . '/edit#field-makeup-class"'));
        }
    }

    public function testTheCardShowsTheLineAndABarHiddenFromScreenReaders(): void
    {
        $this->save('simple_hybrid', ['Flava' => '50', 'Leucophylla' => '50']);

        foreach ([null, $this->grower] as $viewer) {
            $card = self::oneLine(self::card($this->send('GET', self::PAGE, $viewer)->body()));
            $this->assertTrue(str_contains($card, '<p class="makeup-line">Two-species hybrid: Flava 50%, Leucophylla 50%</p>'));
            $this->assertTrue(str_contains($card, '<svg class="makeup-bar" viewBox="0 0 100 4" preserveAspectRatio="none" aria-hidden="true"'));
            // Each species in its own colour, with a gap between.
            $this->assertTrue(str_contains($card, 'makeup-bar__part--flava" x="0" y="0" width="49.4"'));
            $this->assertTrue(str_contains($card, 'makeup-bar__part--leucophylla" x="50" y="0" width="49.4"'));
            $this->assertFalse(str_contains($card, 'Not recorded'));
            $this->assertFalse(str_contains($card, 'style='), 'No inline style: the Content-Security-Policy would drop it.');
        }
    }

    public function testWhatTheSharesLeaveShowsAsUnknownAndIsNotDrawn(): void
    {
        $this->save('', ['Flava' => '50']);
        $card = self::card($this->send('GET', self::PAGE)->body());

        $this->assertTrue(str_contains($card, 'Flava 50%, Unknown 50%'));
        $this->assertSame(1, substr_count($card, '<rect'));
    }

    public function testAClassAloneShowsNoBar(): void
    {
        $this->save('complex_hybrid', []);
        $card = self::card($this->send('GET', self::PAGE)->body());

        $this->assertTrue(str_contains($card, '<p class="makeup-line">Complex Hybrid</p>'));
        $this->assertFalse(str_contains($card, '<svg'));
    }

    public function testACustomFieldOfTheSectionMakeupIsDrawnInsideTheCard(): void
    {
        $this->makeField(RecordType::Plant, 'Makeup note', 'short_text', ['section' => 'Makeup']);
        $this->app()->plantService()->update($this->grower, $this->plant->id, ['name' => 'Old clone', 'no_cross' => true], ['makeup_note' => 'from the label']);
        $page = $this->send('GET', self::PAGE)->body();

        // The field alone is enough for a visitor to get the card.
        $this->assertTrue(str_contains(self::oneLine(self::card($page)), '<dt>Makeup note</dt> <dd class="preserve-lines">from the label</dd>'));
        $this->assertFalse(str_contains($page, '<h2>More details</h2>'));
    }

    public function testTheMakeupCardStandsBetweenIdentityAndOrigin(): void
    {
        $this->save('pure_species', ['Flava' => '100']);
        $page = $this->send('GET', self::PAGE)->body();

        $this->assertTrue(strpos($page, '<h2>Identity</h2>') < strpos($page, '<h2>Makeup</h2>'));
        $this->assertTrue(strpos($page, '<h2>Makeup</h2>') < strpos($page, '<h2>Origin</h2>'));
    }

    public function testTheHeaderHasAClassPillOnlyWhenAClassIsRecorded(): void
    {
        $this->assertFalse(str_contains($this->send('GET', self::PAGE)->body(), 'class="class-pill"'));

        $this->save('pure_species', []);
        $page = self::oneLine($this->send('GET', self::PAGE)->body());
        $header = substr($page, (int) strpos($page, 'class="card plant-header"'), 1500);

        // The pill leads the classification line under the name (D194), a link to the Plants list of its class.
        $this->assertTrue(str_contains($header, '<p class="classification-line"> <span class="visually-hidden">Classification:</span> <a href="/plants?class=pure_species"><span class="class-pill">Pure Species</span></a> </p>'));
    }

    public function testTheMergeWarningNamesTheMakeupAsNotCopied(): void
    {
        $page = self::oneLine($this->send('GET', self::PAGE, $this->moderator)->body());

        $this->assertTrue(str_contains($page, 'makeup (hybrid class and species shares), traits, stage history and custom fields are not copied'));
    }

    // ---- The bar -------------------------------------------------------------

    public function testEachSpeciesKeepsItsColourWhateverItsPlaceOrName(): void
    {
        $this->save('simple_hybrid', ['Flava' => '50', 'Leucophylla' => '50']);
        $colours = fn (): array => array_column($this->app()->plantMakeupService()->of($this->plant->id)->barParts(), 'colour');
        $this->assertSame(['flava', 'leucophylla'], $colours());

        // Sorted, moved and renamed under Admin > Dropdown lists: the colours stay (D160, item 13).
        $this->listItems->moveItem($this->admin, $this->id('Leucophylla'), 'up');
        $this->listItems->updateItem($this->admin, $this->id('Flava'), 'Flava (yellow pitcher)', null);
        $this->assertSame(['leucophylla', 'flava'], $colours(), 'The bar follows the new order; each part keeps its colour.');
    }

    public function testTheMigrationsKeyEverySpeciesAndASpeciesWithNoColourTakesThePlainOne(): void
    {
        $keys = array_map(static fn (Species $one): ?string => $one->key, (new PlantMakeupRepository($this->db))->species());
        $varietyKeys = array_filter(array_map(static fn (Variety $one): ?string => $one->key, (new PlantMakeupRepository($this->db))->varieties()));
        $this->assertSame([], array_values(array_diff(PlantMakeup::SPECIES_COLOURS, [...$keys, ...$varietyKeys])), 'Every colour is a species or variety of the lists.');
        foreach (['purpurea_purpurea', 'purpurea_venosa', 'purpurea_montana', 'purpurea_rosea', 'rubra_jonesii', 'rubra_alabamensis'] as $form) {
            $this->assertTrue(in_array($form, $varietyKeys, true) && in_array($form, PlantMakeup::SPECIES_COLOURS, true), "$form keeps its shade as a variety");
        }
        $this->assertSame(array_keys(PlantMakeup::SHORT_NAMES), $keys, 'Every species has its own short name.');

        // Every species of the list as it will be, with its own colour; anything else, the plain one.
        foreach (PlantMakeup::SPECIES_COLOURS as $key) {
            $this->assertSame($key, (new Species(1, 'Any', true, $key))->colour());
        }
        $this->assertSame(15, count(PlantMakeup::SPECIES_COLOURS));
        $this->assertSame(PlantMakeup::OTHER_COLOUR, (new Species(1, 'Added by an Admin', true))->colour());
        $this->assertSame(PlantMakeup::OTHER_COLOUR, (new Species(1, 'Odd', true, 'x" onclick="'))->colour());

        $this->listItems->addItems($this->admin, $this->speciesList()->id, 'Gulf form', null);
        $this->save('simple_hybrid', ['Gulf form' => '50', 'Rubra' => '50']);
        $card = self::oneLine(self::card($this->send('GET', self::PAGE)->body()));
        $this->assertTrue(str_contains($card, 'makeup-bar__part--rubra"') && str_contains($card, 'makeup-bar__part--other"'));
    }

    public function testEverySpeciesColourIsInBothThemes(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/css/site.css');
        foreach ([...PlantMakeup::SPECIES_COLOURS, PlantMakeup::OTHER_COLOUR] as $key) {
            $variable = '--species-' . str_replace('_', '-', $key);
            $this->assertSame(2, substr_count($css, $variable . ':'), $variable . ' in both themes');
            $this->assertTrue(str_contains($css, '.makeup-bar__part--' . $key . ' { fill: var(' . $variable . '); }'), $key);
        }
    }

    // ---- The species list under Admin > Dropdown lists ------------------------

    public function testAnAdminAddsRenamesReordersAndRetiresSpecies(): void
    {
        $list = $this->speciesList();
        $this->listItems->addItems($this->admin, $list->id, "Gulf form\nWhite form", null);
        $this->listItems->updateItem($this->admin, $this->id('Alata'), 'Alata (pale pitcher)', null);
        $this->listItems->moveItem($this->admin, $this->id('Flava'), 'up');
        $this->listItems->setItemActive($this->admin, $this->id('White form'), false);

        $this->assertSame(
            ['Flava', 'Alata (pale pitcher)', 'Leucophylla', 'Minor', 'Psittacina', 'Purpurea', 'Rubra', 'Oreophila', 'Gulf form'],
            $this->names($this->offered())
        );
    }

    public function testASpeciesRenamedKeepsItsPlacesOnPlants(): void
    {
        $this->save('pure_species', ['Flava' => '100']);
        $this->listItems->updateItem($this->admin, $this->id('Flava'), 'Flava (yellow trumpet)', null);

        $this->assertSame('Pure Species: Flava (yellow trumpet) 100%', $this->app()->plantMakeupService()->of($this->plant->id)->line());
    }

    public function testTheSpeciesListAndItsSpeciesCannotBeDeletedNorTheListRetired(): void
    {
        $list = $this->speciesList();

        $this->assertThrows(ValidationException::class, fn () => $this->lists->deleteList($this->admin, $list->id));
        $this->assertThrows(ValidationException::class, fn () => $this->lists->setListActive($this->admin, $list->id, false));
        // Not even a species no plant has: a later import or restore may count on it.
        $this->assertThrows(ValidationException::class, fn () => $this->listItems->deleteItem($this->admin, $this->id('Oreophila')));
        $this->assertSame(8, count($this->offered()));
    }

    public function testTheSpeciesListIsFoundByItsKeyWhateverItIsCalled(): void
    {
        $list = $this->speciesList();
        $this->lists->updateList($this->admin, $list->id, 'Species of Sarracenia', '', null);

        $this->assertSame(8, count($this->offered()));
    }

    public function testTheAdminPageSaysTheSiteUsesTheListAndOffersNoDelete(): void
    {
        $list = $this->speciesList();
        $page = $this->send('GET', '/admin/lists/' . $list->id, $this->admin)->body();

        $this->assertTrue(str_contains($page, 'The site itself uses this list'));
        $this->assertFalse(str_contains($page, 'Delete…'));
        $this->assertFalse(str_contains($page, 'Retire list'));
        $this->assertTrue(str_contains($page, '>Retire</button>'), 'A single species can be retired.');
        $this->assertTrue(str_contains($this->send('GET', '/admin/lists', $this->admin)->body(), 'The site itself'));

        // An ordinary list keeps its buttons.
        [$other] = $this->makeList('Pitcher colour', ['red']);
        $this->assertTrue(str_contains($this->send('GET', '/admin/lists/' . $other->id, $this->admin)->body(), 'Delete…'));
    }

    public function testAPlantJustPickedOutIsOfferedItsMakeupAndTraits(): void
    {
        $pick = $this->growout->path() . '/plants/new';
        $this->assertTrue(str_contains($this->send('GET', $pick, $this->grower)->body(), 'Its makeup and traits are added afterwards, from its page.'));

        [$response, $messages] = $this->sendForMessages($pick, ['name' => 'Seedling 7']);
        $this->assertTrue(str_contains($messages, 'Press "Add makeup and traits" below'), $messages);
        $page = '/plants/' . RecordCode::format('SARR', (int) $this->db->fetchValue('SELECT MAX(id) FROM plants'));
        $link = '<a href="' . $page . '/edit#field-makeup-class">Add makeup and traits</a>';
        $this->assertTrue(str_contains($this->send('GET', $page, $this->grower)->body(), $link));
        $this->assertFalse(str_contains($this->send('GET', $page)->body(), $link), 'Not for a visitor, who cannot add them.');
    }

    // ---- Helpers --------------------------------------------------------------

    /**
     * Post a form as the grower and read the one-time messages it left, which
     * live in the session of the App that answered.
     *
     * @param array<string, mixed> $post
     * @return array{0: Response, 1: string} the answer, and the messages joined
     */
    private function sendForMessages(string $path, array $post): array
    {
        $app = $this->app($this->grower);
        $post[Csrf::FIELD_NAME] = $app->csrf()->token();
        $response = $app->handle(new Request('POST', $path, [], $post, [], '', false, ['User-Agent' => self::BROWSER]));

        return [$response, implode("\n", array_column($app->flash()->takeAll(), 'message'))];
    }

    /** @return list<array{field: string, old_value: ?string, new_value: ?string}> the makeup rows of the plant's history, oldest first */
    private function loggedShares(): array
    {
        return $this->db->fetchAll(
            "SELECT field, old_value, new_value FROM change_log
             WHERE entity_type = 'plant' AND action = 'edit' AND field LIKE 'species_share:%' ORDER BY id"
        );
    }

    /**
     * Save a makeup on SARR-000001 as its grower, through PlantService, one row per share.
     *
     * @param array<string, string> $shares "Flava" or "Purpurea var. Venosa" => what is typed as its share
     * @return bool whether anything changed
     */
    private function save(string $class, array $shares): bool
    {
        $rows = [];
        foreach ($shares as $name => $typed) {
            $rows[] = $this->row($name, $typed);
        }

        return $this->saveRows($class, $rows);
    }

    /** @param list<array{species: string, variety: string, percent: string}> $rows as the form sends them */
    private function saveRows(string $class, array $rows): bool
    {
        return $this->app()->plantService()->update(
            $this->grower,
            $this->plant->id,
            ['name' => 'Old clone', 'no_cross' => true, 'makeup' => ['class' => $class, 'rows' => $rows]],
            []
        );
    }

    /**
     * One row of the form: "Purpurea var. Venosa" => the ids of Purpurea and
     * its Venosa; '' => an empty species.
     *
     * @return array{species: string, variety: string, percent: string}
     */
    private function row(string $name, string $typed): array
    {
        [$species, $variety] = array_pad(explode(' var. ', $name, 2), 2, null);

        return [
            'species' => $species === '' ? '' : (string) $this->id($species),
            'variety' => $variety === null ? '' : (string) $this->varietyId($species, $variety),
            'percent' => $typed,
        ];
    }

    /**
     * @param array<string, string> $shares
     * @return array<string, string> the problems the save was refused with
     */
    private function refused(string $class, array $shares): array
    {
        $error = $this->assertThrows(ValidationException::class, fn () => $this->save($class, $shares));
        \assert($error instanceof ValidationException);

        return $error->errors();
    }

    /**
     * @param list<array{species: string, variety: string, percent: string}> $rows
     * @return array<string, string> the problems the save was refused with
     */
    private function refusedRows(string $class, array $rows): array
    {
        $error = $this->assertThrows(ValidationException::class, fn () => $this->saveRows($class, $rows));
        \assert($error instanceof ValidationException);

        return $error->errors();
    }

    /** The id of a variety, by its species' first name and its own label. */
    private function varietyId(string $species, string $variety): int
    {
        return (int) $this->db->fetchValue(
            'SELECT v.id FROM option_items v JOIN option_lists l ON l.id = v.list_id
             WHERE l.system_key = ? AND v.label = ? AND v.parent_item_id = ?',
            [OptionList::VARIETIES, $variety, $this->id($species)]
        );
    }

    /** @return list<Species> the species a new plant's form offers */
    private function offered(): array
    {
        return $this->app()->plantMakeupService()->speciesOffered(new PlantMakeup(null, []));
    }

    /**
     * @param list<Species> $species
     * @return list<string>
     */
    private function names(array $species): array
    {
        return array_map(static fn (Species $one): string => $one->name, $species);
    }

    /** The id of a species, by the name the list started with (an Admin's rename may add to it). */
    private function id(string $name): int
    {
        return (int) $this->db->fetchValue(
            'SELECT i.id FROM option_items i JOIN option_lists l ON l.id = i.list_id
             WHERE l.system_key = ? AND (i.label = ? OR i.label LIKE ?) ORDER BY i.label = ? DESC, i.id LIMIT 1',
            [OptionList::SPECIES, $name, $name . ' (%', $name]
        );
    }

    private function speciesList(): OptionList
    {
        $id = (int) $this->db->fetchValue('SELECT id FROM option_lists WHERE system_key = ?', [OptionList::SPECIES]);

        return $this->app()->optionListRepository()->findList($id);
    }

    /** The Makeup card of a page, from its heading to the end of its section. */
    private static function card(string $page): string
    {
        $start = strpos($page, '<h2>Makeup</h2>');
        if ($start === false) {
            return '';
        }

        return substr($page, $start, (int) strpos($page, '</section>', $start) - $start);
    }

    private static function oneLine(string $html): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $html));
    }
}
