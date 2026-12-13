<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Plants;

use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Fields\OptionList;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\PlantTrait;
use SarrSelectReg\Plants\PlantTraitRepository;
use SarrSelectReg\Plants\TraitInheritance;
use SarrSelectReg\Plants\TraitState;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * Import step 1 (IMPORT_PLAN.md section 6; D164; migration 0046): the
 * seventh trait state "Not present (0%)", and the inheritance type each
 * trait of the list "Plant traits" carries.
 *
 * The words of the seven states, the form and the card's own lines are in
 * PlantTraitTest; the import's mapping of a 0 is in Import\SheetCellsTest.
 *
 * SARR-000001 "Old clone" and SARR-000002 "Other clone" are entered directly
 * by $grower.
 */
final class TraitStepOneTest extends ControllerTestCase
{
    private const PAGE = '/plants/SARR-000001';

    private Plant $plant;
    private Plant $other;

    public function setUp(): void
    {
        parent::setUp();
        $this->plant = $this->app()->plantService()->createDirect($this->grower, ['no_cross' => true, 'name' => 'Old clone'], []);
        $this->other = $this->app()->plantService()->createDirect($this->grower, ['no_cross' => true, 'name' => 'Other clone'], []);
    }

    // ---- The migration -------------------------------------------------------

    public function testTheFourTraitsAreRecessiveAndNoOtherChoiceHasAType(): void
    {
        foreach ($this->traits() as $trait) {
            $this->assertSame(TraitInheritance::Recessive, $trait->inheritance, $trait->name);
        }
        $this->assertSame(0, (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM option_items i JOIN option_lists l ON l.id = i.list_id
             WHERE i.inheritance IS NOT NULL AND (l.system_key IS NULL OR l.system_key <> ?)',
            [OptionList::TRAITS]
        ));
    }

    public function testTheOldSixStatesKeepTheirStoredValues(): void
    {
        $this->assertSame(
            ['shows', 'carrier', 'possible_66', 'possible_50', 'possible_25', 'not_present', 'unsure'],
            array_map(static fn (TraitState $state): string => $state->value, TraitState::cases())
        );
    }

    public function testTheDatabaseTakesOnlyTheThreeTypes(): void
    {
        $set = 'UPDATE option_items SET inheritance = ? WHERE id = ?';
        foreach (TraitInheritance::cases() as $type) {
            $this->db->run($set, [$type->value, $this->id('WDwarf (Waccamaw Dwarf)')]);
        }

        $this->assertThrows(\PDOException::class, fn () => $this->db->run($set, ['sex_linked', $this->id('WDwarf (Waccamaw Dwarf)')]));
    }

    // ---- "Not present (0%)" --------------------------------------------------

    public function testNotPresentIsSavedAndShownInTheCardWithNoPill(): void
    {
        $this->saveTraits($this->plant, ['Lidless' => 'not_present']);

        $this->assertSame(TraitState::NotPresent, $this->app()->plantTraitService()->of($this->plant->id)->stateOf($this->trait('Lidless')));
        $this->assertSame([], $this->app()->plantTraitService()->of($this->plant->id)->pills());
        $card = self::card($this->send('GET', self::PAGE)->body());
        $this->assertTrue(str_contains($card, '<dd>Not present (0%)</dd>'));
    }

    public function testThePlantsListFindsPlantsRecordedAsNotHavingATrait(): void
    {
        $this->saveTraits($this->plant, ['Lidless' => 'not_present']);
        $this->saveTraits($this->other, ['Lidless' => 'carrier']);
        $query = ['trait' => (string) $this->id('Lidless')];

        $notPresent = $this->send('GET', '/plants', null, [], $query + ['trait_is' => 'not_present'])->body();
        $this->assertTrue(str_contains($notPresent, 'Old clone'));
        $this->assertFalse(str_contains($notPresent, 'Other clone'));
        $this->assertTrue(str_contains($notPresent, 'recorded as not having Lidless'));

        foreach (['', 'carries_possible'] as $other) {
            $listed = $this->send('GET', '/plants', null, [], $query + ['trait_is' => $other])->body();
            $this->assertFalse(str_contains($listed, 'Old clone'), 'Not present is never a carrier (' . $other . ').');
        }
    }

    // ---- The type on the Traits card -----------------------------------------

    public function testTheCardNamesEachTraitsTypeAndSaysWhatItMeansOnce(): void
    {
        $this->listItems->updateItem($this->admin, $this->id('WDwarf (Waccamaw Dwarf)'), 'WDwarf (Waccamaw Dwarf)', null, 'dominant');
        $this->saveTraits($this->plant, ['Lidless' => 'carrier']);
        $card = self::oneLine(self::card($this->send('GET', self::PAGE)->body()));

        $this->assertTrue(str_contains($card, '<dt>WDwarf (Waccamaw Dwarf) <span class="muted small">(Dominant)</span></dt>'));
        $this->assertSame(1, substr_count($card, 'Recessive: ' . TraitInheritance::Recessive->meaning()));
        $this->assertSame(1, substr_count($card, 'Dominant: ' . TraitInheritance::Dominant->meaning()));
        $this->assertFalse(str_contains($card, 'Incompletely dominant:'), 'Only the types of the traits listed are explained.');
    }

    // ---- Setting the type under Admin > Dropdown lists ------------------------

    public function testANewTraitNeedsAType(): void
    {
        $list = $this->traitList();

        foreach ([null, '', 'sex_linked'] as $sent) {
            $error = $this->assertThrows(ValidationException::class, fn () => $this->listItems->addItems($this->admin, $list->id, 'Giant', null, $sent));
            $this->assertTrue(isset($error->errors()[TraitInheritance::FIELD]));
        }
        $this->assertSame(4, count($this->traits()));

        $this->listItems->addItems($this->admin, $list->id, "Giant\nVariegated", null, 'incompletely_dominant');
        $this->assertSame(TraitInheritance::IncompletelyDominant, $this->trait('Giant')->inheritance);
        $this->assertSame(TraitInheritance::IncompletelyDominant, $this->trait('Variegated')->inheritance);
    }

    public function testATypeIsChangedAndTheChangeIsLogged(): void
    {
        $this->listItems->updateItem($this->admin, $this->id('Lidless'), 'Lidless', null, 'dominant');
        $this->listItems->updateItem($this->admin, $this->id('Lidless'), 'Lidless', null, 'dominant');

        $this->assertSame(TraitInheritance::Dominant, $this->trait('Lidless')->inheritance);
        $this->assertSame(
            [['old_value' => 'recessive', 'new_value' => 'dominant']],
            $this->db->fetchAll(
                "SELECT old_value, new_value FROM change_log WHERE entity_type = 'option_item' AND entity_id = ? AND field = ?",
                [$this->id('Lidless'), TraitInheritance::FIELD]
            ),
            'Saving the same type again logs nothing.'
        );
        $this->assertThrows(ValidationException::class, fn () => $this->listItems->updateItem($this->admin, $this->id('Lidless'), 'Lidless', null, ''));
    }

    public function testAnotherListKeepsNoTypeWhateverIsSent(): void
    {
        [$list] = $this->makeList('Pitcher colour', []);
        $this->listItems->addItems($this->admin, $list->id, 'Red', null, 'dominant');
        $red = $this->itemsByLabel($list)['Red'];
        $this->listItems->updateItem($this->admin, $red->id, 'Deep red', null, 'recessive');

        $this->assertSame(null, $this->itemsByLabel($list)['Deep red']->inheritance);
    }

    public function testOnlyAnAdminSetsAType(): void
    {
        foreach ([$this->grower, $this->moderator] as $notAdmin) {
            $this->assertThrows(HttpException::class, fn () => $this->listItems->updateItem($notAdmin, $this->id('Lidless'), 'Lidless', null, 'dominant'));
            $this->assertThrows(HttpException::class, fn () => $this->listItems->addItems($notAdmin, $this->traitList()->id, 'Giant', null, 'dominant'));
            $sent = $this->send('POST', '/admin/list-items/' . $this->id('Lidless'), $notAdmin, ['label' => 'Lidless', 'inheritance' => 'dominant']);
            $this->assertSame(403, $sent->status());
        }
        $this->assertSame(TraitInheritance::Recessive, $this->trait('Lidless')->inheritance);
    }

    public function testTheAdminPageShowsAndSetsTheType(): void
    {
        $path = '/admin/lists/' . $this->traitList()->id;
        $page = self::oneLine($this->send('GET', $path, $this->admin)->body());

        $this->assertSame(4, substr_count($page, '<span class="muted small">· Recessive</span>'));
        $this->assertTrue(str_contains($page, '<select id="add-inheritance" name="inheritance" required'));
        $this->assertTrue(str_contains($page, 'id="item-inheritance-' . $this->id('WDwarf (Waccamaw Dwarf)') . '"'));

        $refused = $this->send('POST', $path . '/items', $this->admin, ['labels' => 'Giant']);
        $this->assertSame(422, $refused->status());
        $this->assertTrue(str_contains($refused->body(), 'id="add-inheritance-error"'));

        $this->assertRedirect($this->send('POST', $path . '/items', $this->admin, ['labels' => 'Giant', 'inheritance' => 'dominant']), $path);
        $this->assertRedirect($this->send('POST', '/admin/list-items/' . $this->id('WDwarf (Waccamaw Dwarf)'), $this->admin, ['label' => 'WDwarf (Waccamaw Dwarf)', 'inheritance' => 'incompletely_dominant']), $path);
        $this->assertSame(TraitInheritance::Dominant, $this->trait('Giant')->inheritance);
        $this->assertSame(TraitInheritance::IncompletelyDominant, $this->trait('WDwarf (Waccamaw Dwarf)')->inheritance);
    }

    public function testAnotherListsAdminPageAsksForNoType(): void
    {
        [$list] = $this->makeList('Pitcher colour', ['Red']);
        $page = $this->send('GET', '/admin/lists/' . $list->id, $this->admin)->body();

        $this->assertFalse(str_contains($page, 'name="inheritance"'));
        $this->assertFalse(str_contains($page, 'Inheritance not set'));
    }

    // ---- Helpers --------------------------------------------------------------

    /** @param array<string, string> $states trait name => a TraitState value */
    private function saveTraits(Plant $plant, array $states): void
    {
        $traits = [];
        foreach ($states as $name => $state) {
            $traits[$this->id($name)] = $state;
        }
        $this->app()->plantService()->update($this->grower, $plant->id, ['name' => $plant->name, 'no_cross' => true, 'traits' => $traits], []);
    }

    /** @return list<PlantTrait> every trait of the list, as the site reads it */
    private function traits(): array
    {
        return (new PlantTraitRepository($this->db))->traits();
    }

    private function trait(string $name): PlantTrait
    {
        foreach ($this->traits() as $trait) {
            if ($trait->name === $name) {
                return $trait;
            }
        }
        $this->fail("No trait \"$name\".");
    }

    private function id(string $name): int
    {
        return $this->trait($name)->id;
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

        return $start === false ? '' : substr($page, $start, (int) strpos($page, '</section>', $start) - $start);
    }

    private static function oneLine(string $html): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $html));
    }
}
