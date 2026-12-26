<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Plants;

use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Fields\OptionList;
use SarrSelectReg\Fields\RecordType;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\PlantTrait;
use SarrSelectReg\Plants\PlantTraits;
use SarrSelectReg\Plants\TraitState;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * A plant's traits (D159, answer d; PLANT_PAGE_PLAN.md step 3). The rules,
 * the form, the history, the Traits card and the trait pills, and the trait
 * list under Admin > Dropdown lists.
 *
 * SARR-000001 is entered directly by $grower (who may edit it); the viewers
 * are a visitor (null), $otherGrower, $grower and $moderator.
 */
final class PlantTraitTest extends ControllerTestCase
{
    private const PAGE = '/plants/SARR-000001';

    /** What follows a trait's name in the Traits card: its inheritance type (0046 sets all four Recessive). */
    private const RECESSIVE = ' <span class="muted small">(Recessive)</span>';

    private Plant $plant;

    public function setUp(): void
    {
        parent::setUp();
        $this->plant = $this->app()->plantService()->createDirect($this->grower, ['no_cross' => true, 'name' => 'Old clone'], []);
    }

    // ---- The migration -------------------------------------------------------

    public function testTheTraitListStartsWithTheFourTraitsInOrder(): void
    {
        $this->assertSame(['Anthocyanin-free', 'Lidless', 'Veinless', 'WDwarf (Waccamaw Dwarf)'], $this->names($this->traits()));
        $this->assertSame(1, (int) $this->db->fetchValue('SELECT COUNT(*) FROM option_lists WHERE system_key = ?', [OptionList::TRAITS]));
    }

    public function testTheDatabaseTakesOnlyTheSevenChoicesAndOneRowForATraitOfAPlant(): void
    {
        $row = 'INSERT INTO plant_traits (plant_id, trait_item_id, state) VALUES (1, ?, ?)';
        foreach (TraitState::cases() as $state) {
            $this->db->run('DELETE FROM plant_traits');
            $this->db->run($row, [$this->id('Lidless'), $state->value]);
        }

        $this->assertThrows(\PDOException::class, fn () => $this->db->run($row, [$this->id('WDwarf (Waccamaw Dwarf)'), 'tested_clear']));
        $this->assertThrows(\PDOException::class, fn () => $this->db->run($row, [$this->id('Lidless'), 'carrier']), 'A second row for the same trait.');
    }

    // ---- The rules -----------------------------------------------------------

    public function testThereAreSevenChoicesInTheseWords(): void
    {
        $this->assertSame(
            ['Homozygous (200%)', 'Heterozygous (Het., 100%)', '66% pHet.', '50% pHet.', '25% pHet.', 'Not present (0%)', '? (Unsure)'],
            array_map(static fn (TraitState $state): string => $state->label(), TraitState::cases())
        );
    }

    public function testTraitsAreSavedAndReadBack(): void
    {
        $this->assertTrue($this->save(['Lidless' => 'carrier', 'WDwarf (Waccamaw Dwarf)' => 'possible_66']));
        $traits = $this->recorded();

        $this->assertSame(
            ['Anthocyanin-free' => null, 'Lidless' => 'Heterozygous (Het., 100%)', 'Veinless' => null, 'WDwarf (Waccamaw Dwarf)' => '66% pHet.'],
            self::inWords($traits)
        );
    }

    public function testEverythingIsOptional(): void
    {
        $this->assertFalse($this->save([]));
        $this->assertTrue($this->recorded()->isEmpty());

        // A trait set back to "Not recorded" loses its row.
        $this->save(['Veinless' => 'unsure']);
        $this->save(['Veinless' => '']);
        $this->assertTrue($this->recorded()->isEmpty());
        $this->assertSame(0, (int) $this->db->fetchValue('SELECT COUNT(*) FROM plant_traits'));
    }

    public function testAnUnknownChoiceIsRefusedAndNothingIsSaved(): void
    {
        $error = $this->assertThrows(ValidationException::class, fn () => $this->save(['Lidless' => 'carrier', 'WDwarf (Waccamaw Dwarf)' => 'tested_clear']));
        \assert($error instanceof ValidationException);

        $this->assertSame(['traits.' . $this->id('WDwarf (Waccamaw Dwarf)')], array_keys($error->errors()));
        $this->assertTrue($this->recorded()->isEmpty());
    }

    public function testARetiredTraitStaysOnPlantsThatHaveItAndIsNotOfferedToOthers(): void
    {
        $this->save(['Veinless' => 'shows']);
        $this->listItems->setItemActive($this->admin, $this->id('Veinless'), false);
        $service = $this->app()->plantTraitService();

        $this->assertSame(['Anthocyanin-free', 'Lidless', 'Veinless', 'WDwarf (Waccamaw Dwarf)'], $this->names($service->of($this->plant->id)->traits));
        $this->assertSame(['Anthocyanin-free', 'Lidless', 'WDwarf (Waccamaw Dwarf)'], $this->names($service->none()->traits));

        // It can still be changed on the plant that has it; another plant cannot take it.
        $this->save(['Veinless' => 'carrier']);
        $this->assertSame('Heterozygous (Het., 100%)', self::inWords($this->recorded())['Veinless']);
        $other = $this->app()->plantService()->createDirect($this->grower, ['no_cross' => true, 'traits' => [$this->id('Veinless') => 'shows']], []);
        $this->assertTrue($service->of($other->id)->isEmpty());

        // Taken off the plant, it is gone from that plant's form and card too.
        $this->save([]);
        $this->assertSame(['Anthocyanin-free', 'Lidless', 'WDwarf (Waccamaw Dwarf)'], $this->names($service->of($this->plant->id)->traits));
    }

    public function testPickingOutOfAGrowoutAsksForNoTraits(): void
    {
        $picked = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, [
            'name' => 'Big Red', 'traits' => [$this->id('Lidless') => 'shows'],
        ], []);

        $this->assertTrue($this->app()->plantTraitService()->of($picked->id)->isEmpty());
        $this->assertFalse(str_contains($this->send('GET', '/growouts/GO-000001/plants/new', $this->grower)->body(), 'name="traits['));
    }

    // ---- The history ---------------------------------------------------------

    public function testEachChangeIsInThePlantsHistoryWithOldAndNewValuesInWords(): void
    {
        $this->save(['Lidless' => 'possible_50', 'WDwarf (Waccamaw Dwarf)' => 'shows']);
        $this->save(['Lidless' => 'carrier']);

        $logged = $this->db->fetchAll(
            "SELECT field, old_value, new_value FROM change_log
             WHERE entity_type = 'plant' AND entity_id = 1 AND action = 'edit' ORDER BY id"
        );
        $this->assertSame([
            ['field' => 'trait:Lidless', 'old_value' => null, 'new_value' => '50% pHet.'],
            ['field' => 'trait:WDwarf (Waccamaw Dwarf)', 'old_value' => null, 'new_value' => 'Homozygous (200%)'],
            ['field' => 'trait:Lidless', 'old_value' => '50% pHet.', 'new_value' => 'Heterozygous (Het., 100%)'],
            ['field' => 'trait:WDwarf (Waccamaw Dwarf)', 'old_value' => 'Homozygous (200%)', 'new_value' => null],
        ], $logged);
    }

    public function testSavingTheSameTraitsChangesAndLogsNothing(): void
    {
        $this->save(['Lidless' => 'carrier']);
        $before = (int) $this->db->fetchValue('SELECT COUNT(*) FROM change_log');

        $this->assertFalse($this->save(['Lidless' => 'carrier']));
        $this->assertSame($before, (int) $this->db->fetchValue('SELECT COUNT(*) FROM change_log'));
    }

    public function testATraitChangeCountsAsTheRecordsLastChange(): void
    {
        $this->assertSame(null, $this->db->fetchValue('SELECT updated_by FROM plants WHERE id = 1'));
        $this->save(['WDwarf (Waccamaw Dwarf)' => 'unsure']);

        $this->assertSame($this->grower->id, (int) $this->db->fetchValue('SELECT updated_by FROM plants WHERE id = 1'));
    }

    public function testAModeratorChangingSomeoneElsesTraitsGivesAReason(): void
    {
        $change = ['name' => 'Old clone', 'no_cross' => '1', 'traits' => [$this->id('Lidless') => 'carrier']];

        $this->assertModeratorMustGiveAReason(self::PAGE, $this->grower, $change, 'plant');
        $this->assertSame('Heterozygous (Het., 100%)', self::inWords($this->recorded())['Lidless']);
    }

    // ---- The form ------------------------------------------------------------

    public function testTheAddFormHasTheTraitsGroupWithADropdownForEachTrait(): void
    {
        $form = self::oneLine($this->send('GET', '/plants/new', $this->grower)->body());

        $this->assertTrue(str_contains($form, '<legend>Traits (optional)</legend>'));
        $this->assertTrue(str_contains($form, 'id="field-traits-help"'), 'The group has a line of help.');
        $this->assertSame(4, substr_count($form, 'name="traits['));
        $this->assertSame(4, substr_count($form, '<option value="">Not recorded</option> <option value="shows" >Homozygous (200%)</option>'));
        foreach (TraitState::cases() as $state) {
            $this->assertSame(4, substr_count($form, '<option value="' . $state->value . '" >' . $state->label() . '</option>'));
        }
        $this->assertTrue(strpos($form, '<legend>Makeup (optional)</legend>') < strpos($form, '<legend>Traits (optional)</legend>'));
    }

    public function testAPlantIsAddedWithItsTraitsThroughTheForm(): void
    {
        $sent = $this->send('POST', '/plants/new', $this->grower, [
            'no_cross' => '1', 'traits' => [$this->id('Anthocyanin-free') => 'shows', $this->id('WDwarf (Waccamaw Dwarf)') => ''],
        ]);

        $this->assertRedirect($sent, '/plants/SARR-000002');
        $this->assertSame([['short' => 'AF', 'full' => 'Anthocyanin-free']], $this->app()->plantTraitService()->of(2)->pills());
    }

    public function testTheEditFormIsFilledWithTheTraitsOnRecord(): void
    {
        $this->save(['Lidless' => 'possible_25']);
        $form = self::oneLine($this->send('GET', self::PAGE . '/edit', $this->grower)->body());

        $this->assertSame(1, substr_count($form, 'selected>25% pHet.</option>'));
        $this->assertTrue(str_contains($form, 'name="traits[' . $this->id('Lidless') . ']"'));
    }

    public function testARefusedFormComesBackWithTheTraitsThatWereChosen(): void
    {
        $sent = $this->send('POST', self::PAGE . '/edit', $this->grower, [
            'name' => str_repeat('x', 200), 'no_cross' => '1', 'traits' => [$this->id('WDwarf (Waccamaw Dwarf)') => 'shows', $this->id('Lidless') => 'nonsense'],
        ]);
        $form = self::oneLine($sent->body());

        $this->assertSame(422, $sent->status());
        $this->assertSame(1, substr_count($form, '<option value="shows" selected>'));
        $this->assertTrue(str_contains($form, 'id="field-trait-' . $this->id('Lidless') . '-error"'));
        $this->assertTrue($this->recorded()->isEmpty());
    }

    // ---- The Traits card -----------------------------------------------------

    public function testWithNothingRecordedAVisitorGetsNoCardAndTheEditorIsInvitedToFillIt(): void
    {
        foreach ([null, $this->otherGrower] as $viewer) {
            $this->assertFalse(str_contains($this->send('GET', self::PAGE, $viewer)->body(), '<h2>Traits</h2>'));
        }
        foreach ([$this->grower, $this->moderator] as $viewer) {
            $card = self::card($this->send('GET', self::PAGE, $viewer)->body());
            $this->assertTrue(str_contains($card, 'Not recorded'));
            $this->assertTrue(str_contains($card, 'href="' . self::PAGE . '/edit#field-traits"'));
            $this->assertFalse(str_contains($card, '<dt>'));
        }
        $this->assertTrue(str_contains($this->send('GET', self::PAGE . '/edit', $this->grower)->body(), 'id="field-traits"'), 'The link has somewhere to land.');
    }

    public function testOnceOneTraitIsRecordedEveryTraitIsListedAndTheOthersReadNotRecorded(): void
    {
        $this->save(['Lidless' => 'carrier']);

        foreach ([null, $this->grower] as $viewer) {
            $card = self::oneLine(self::card($this->send('GET', self::PAGE, $viewer)->body()));
            $this->assertTrue(str_contains(
                $card,
                '<dt>Anthocyanin-free' . self::RECESSIVE . '</dt> <dd class="muted">Not recorded</dd> <dt>Lidless' . self::RECESSIVE . '</dt> <dd>Heterozygous (Het., 100%)</dd> '
                . '<dt>Veinless' . self::RECESSIVE . '</dt> <dd class="muted">Not recorded</dd> <dt>WDwarf (Waccamaw Dwarf)' . self::RECESSIVE . '</dt> <dd class="muted">Not recorded</dd>'
            ));
            $this->assertFalse(str_contains($card, '/edit#field-traits'));
        }
    }

    public function testAPossibleCarrierAndUnsureAreInTheCardInWords(): void
    {
        $this->save(['Anthocyanin-free' => 'possible_66', 'Veinless' => 'unsure']);
        $card = self::oneLine(self::card($this->send('GET', self::PAGE)->body()));

        $this->assertTrue(str_contains($card, '<dt>Anthocyanin-free' . self::RECESSIVE . '</dt> <dd>66% pHet.</dd>'));
        $this->assertTrue(str_contains($card, '<dt>Veinless' . self::RECESSIVE . '</dt> <dd>? (Unsure)</dd>'));
    }

    public function testTheCardEndsWithALineListingTheSevenChoices(): void
    {
        $this->save(['Lidless' => 'carrier']);
        $line = 'Each trait is one of: Homozygous (200%), Heterozygous (Het., 100%), 66% pHet., 50% pHet., 25% pHet., Not present (0%), ? (Unsure).';
        foreach ([null, $this->grower] as $viewer) {
            $this->assertTrue(str_contains(self::oneLine(self::card($this->send('GET', self::PAGE, $viewer)->body())), $line));
        }
    }

    public function testACustomFieldOfTheSectionTraitsIsDrawnInsideTheCard(): void
    {
        $this->makeField(RecordType::Plant, 'Trait note', 'short_text', ['section' => 'Traits']);
        $this->app()->plantService()->update($this->grower, $this->plant->id, ['name' => 'Old clone', 'no_cross' => true], ['trait_note' => 'tested 2025']);
        $page = $this->send('GET', self::PAGE)->body();

        // The field alone is enough for a visitor to get the card.
        $this->assertTrue(str_contains(self::oneLine(self::card($page)), '<dt>Trait note</dt> <dd class="preserve-lines">tested 2025</dd>'));
        $this->assertFalse(str_contains($page, '<h2>More details</h2>'));
    }

    public function testTheTraitsCardStandsAfterMakeupInOnePairAndBeforeOrigin(): void
    {
        $this->save(['WDwarf (Waccamaw Dwarf)' => 'shows']);
        $page = self::oneLine($this->send('GET', self::PAGE, $this->grower)->body());

        $pair = (int) strpos($page, '<div class="card-pair">');
        $this->assertTrue($pair < strpos($page, '<h2>Makeup</h2>'));
        $this->assertTrue(strpos($page, '<h2>Makeup</h2>') < strpos($page, '<h2>Traits</h2>'));
        $this->assertTrue(strpos($page, '<h2>Traits</h2>') < strpos($page, '<h2>Origin</h2>'));
        // Both cards are inside the pair: it closes after the second card and before Origin.
        $this->assertTrue(str_contains($page, '</section> </div> <section class="card" id="origin"> <h2>Origin</h2>'));
    }

    // ---- The trait pills -----------------------------------------------------

    public function testOnlyAShownTraitAndACarrierEarnAPillInListOrderAfterTheClassPill(): void
    {
        $this->assertFalse(str_contains($this->send('GET', self::PAGE)->body(), 'class="trait-pill"'));

        $this->app()->plantService()->update($this->grower, $this->plant->id, [
            'name' => 'Old clone', 'no_cross' => true, 'makeup' => ['class' => 'pure_species'],
            'traits' => [
                $this->id('WDwarf (Waccamaw Dwarf)') => 'shows', $this->id('Lidless') => 'carrier',
                $this->id('Anthocyanin-free') => 'possible_66', $this->id('Veinless') => 'unsure',
            ],
        ], []);
        $page = self::oneLine($this->send('GET', self::PAGE)->body());
        $header = substr($page, (int) strpos($page, 'class="card plant-header"'), 1500);

        // The class pill leads the classification line under the name (D194); the trait pills follow the stage pill.
        $this->assertTrue(str_contains($header, '<span class="class-pill">Pure Species</span>'));
        $this->assertTrue(str_contains(
            $header,
            'Individual Plant Record</span> <span class="trait-pill">Lidless Het.</span> '
            . '<span class="trait-pill" title="WDwarf (Waccamaw Dwarf)"><span aria-hidden="true">WDwarf</span><span class="visually-hidden">WDwarf (Waccamaw Dwarf)</span></span> </p>'
        ));
        $this->assertSame(2, substr_count($page, 'class="trait-pill"'));
    }

    public function testNoStateButShowsAndCarrierHasAPill(): void
    {
        $this->assertSame('Lidless', TraitState::Shows->pillLabel('Lidless'));
        $this->assertSame('Lidless Het.', TraitState::Carrier->pillLabel('Lidless'));
        foreach ([TraitState::Possible66, TraitState::Possible50, TraitState::Possible25, TraitState::Unsure] as $state) {
            $this->assertSame(null, $state->pillLabel('Lidless'));
        }
    }

    public function testTheMergeWarningNamesTheTraitsAsNotCopied(): void
    {
        $page = self::oneLine($this->send('GET', self::PAGE, $this->moderator)->body());

        $this->assertTrue(str_contains($page, 'species shares), traits, stage history and custom fields are not copied'));
    }

    // ---- The trait list under Admin > Dropdown lists --------------------------

    public function testAnAdminAddsRenamesReordersAndRetiresTraits(): void
    {
        $this->save(['Lidless' => 'carrier']);
        $list = $this->traitList();
        $this->listItems->addItems($this->admin, $list->id, "Giant\nVariegated", null, 'dominant');
        $this->listItems->updateItem($this->admin, $this->id('Lidless'), 'Lidless (open pitcher)', null, 'recessive');
        $this->listItems->moveItem($this->admin, $this->id('Lidless'), 'up');
        $this->listItems->setItemActive($this->admin, $this->id('Variegated'), false);

        $this->assertSame(['Lidless (open pitcher)', 'Anthocyanin-free', 'Veinless', 'WDwarf (Waccamaw Dwarf)', 'Giant'], $this->names($this->traits()));
        // The plant keeps its trait under the new name, in the pill too.
        $this->assertSame([['short' => 'Lidless (open pitcher) Het.', 'full' => 'Lidless (open pitcher) Het.']], $this->recorded()->pills());
    }

    public function testTheTraitListAndItsTraitsCannotBeDeletedNorTheListRetired(): void
    {
        $list = $this->traitList();

        $this->assertThrows(ValidationException::class, fn () => $this->lists->deleteList($this->admin, $list->id));
        $this->assertThrows(ValidationException::class, fn () => $this->lists->setListActive($this->admin, $list->id, false));
        $this->assertThrows(ValidationException::class, fn () => $this->listItems->deleteItem($this->admin, $this->id('WDwarf (Waccamaw Dwarf)')));
        $this->assertSame(4, count($this->traits()));
    }

    public function testTheTraitListIsFoundByItsKeyWhateverItIsCalled(): void
    {
        $this->lists->updateList($this->admin, $this->traitList()->id, 'Heritable traits', '', null);

        $this->assertSame(4, count($this->traits()));
    }

    public function testTheAdminPageSaysWhatTheSiteUsesTheListForAndOffersNoDelete(): void
    {
        $page = $this->send('GET', '/admin/lists/' . $this->traitList()->id, $this->admin)->body();

        $this->assertTrue(str_contains($page, 'The site itself uses this list'));
        $this->assertTrue(str_contains($page, 'The site itself: these are the traits of the Traits group'));
        $this->assertFalse(str_contains($page, 'Delete…'));
        $this->assertFalse(str_contains($page, 'Retire list'));
        $this->assertTrue(str_contains($page, '>Retire</button>'), 'A single trait can be retired.');
    }

    // ---- Helpers --------------------------------------------------------------

    /**
     * Save traits on SARR-000001 as its grower, through PlantService. A trait
     * left out is sent as "Not recorded", as the form would.
     *
     * @param array<string, string> $states trait name => a TraitState value, or '' for "Not recorded"
     * @return bool whether anything changed
     */
    private function save(array $states): bool
    {
        $traits = [];
        foreach ($states as $name => $state) {
            $traits[$this->id($name)] = $state;
        }

        return $this->app()->plantService()->update($this->grower, $this->plant->id, ['name' => 'Old clone', 'no_cross' => true, 'traits' => $traits], []);
    }

    /** The traits on record for SARR-000001. */
    private function recorded(): PlantTraits
    {
        return $this->app()->plantTraitService()->of($this->plant->id);
    }

    /** @return list<PlantTrait> the traits a new plant's form offers */
    private function traits(): array
    {
        return $this->app()->plantTraitService()->none()->traits;
    }

    /**
     * @param list<PlantTrait> $traits
     * @return list<string>
     */
    private function names(array $traits): array
    {
        return array_map(static fn (PlantTrait $trait): string => $trait->name, $traits);
    }

    /** @return array<string, ?string> trait name => what is recorded, in words; null for "Not recorded" */
    private static function inWords(PlantTraits $traits): array
    {
        $words = [];
        foreach ($traits->traits as $trait) {
            $words[$trait->name] = $traits->stateOf($trait)?->label();
        }

        return $words;
    }

    /** The id of a trait, by the name the list started with (or was given in a test). */
    private function id(string $name): int
    {
        return (int) $this->db->fetchValue(
            'SELECT i.id FROM option_items i JOIN option_lists l ON l.id = i.list_id WHERE l.system_key = ? AND i.label LIKE ?',
            [OptionList::TRAITS, $name . '%']
        );
    }

    private function traitList(): OptionList
    {
        $id = (int) $this->db->fetchValue('SELECT id FROM option_lists WHERE system_key = ?', [OptionList::TRAITS]);

        return $this->app()->optionListRepository()->findList($id);
    }

    /** The Traits card of a page, from its heading to the end of its section. */
    private static function card(string $page): string
    {
        $start = strpos($page, '<h2>Traits</h2>');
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
