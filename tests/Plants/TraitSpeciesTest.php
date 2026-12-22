<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Plants;

use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Fields\OptionList;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * The traits of each species (D193, trait_species): what the plant form
 * offers, what the server refuses, the short pill names, WDwarf's
 * description, and a trait's species and description under Admin > Lists.
 *
 * SARR-000001 is entered directly by $grower.
 */
final class TraitSpeciesTest extends ControllerTestCase
{
    private const PAGE = '/plants/SARR-000001';

    private Plant $plant;

    public function setUp(): void
    {
        parent::setUp();
        $this->plant = $this->app()->plantService()->createDirect($this->grower, ['no_cross' => true, 'name' => 'Old clone'], []);
    }

    public function testEachTraitHasTheOwnersSpeciesAndShortName(): void
    {
        $bySpecies = [];
        foreach ($this->app()->plantTraitService()->allTraits() as $trait) {
            $bySpecies[$trait->shortName()] = array_map(fn (int $id): string => $this->speciesName($id), $trait->speciesIds);
            sort($bySpecies[$trait->shortName()]);
        }

        $this->assertSame([
            'AF'      => ['Alata', 'Flava', 'Leucophylla', 'Minor', 'Psittacina', 'Purpurea', 'Rubra'],
            'Lidless' => ['Flava', 'Leucophylla'],
            'VL'      => ['Alata', 'Flava', 'Leucophylla', 'Purpurea'],
            'WDwarf'  => ['Flava'],
        ], $bySpecies);
    }

    public function testANewTraitMustOccurInASpeciesOfTheMakeup(): void
    {
        $error = $this->assertThrows(ValidationException::class, fn () => $this->save(['Psittacina' => '100'], ['Lidless' => 'carrier']));
        \assert($error instanceof ValidationException);
        $this->assertSame(
            'Lidless is not currently listed for the species of this plant\'s makeup. Leave it at "Not recorded", or add the species first.',
            $error->errors()['traits.' . $this->trait('Lidless')]
        );

        // AF occurs in Psittacina; a hybrid takes the traits of every species in it.
        $this->save(['Psittacina' => '100'], ['Anthocyanin-free' => 'shows']);
        $this->save(['Psittacina' => '50', 'Flava' => '50'], ['Anthocyanin-free' => 'shows', 'Lidless' => 'carrier']);
        // With no species recorded every trait may be set.
        $this->save([], ['Anthocyanin-free' => 'shows', 'Lidless' => 'carrier', 'WDwarf (Waccamaw Dwarf)' => 'unsure']);
        $this->assertSame(3, count($this->app()->plantTraitService()->of($this->plant->id)->states));
    }

    public function testATraitAlreadyRecordedIsKeptWhateverTheSpecies(): void
    {
        $this->save(['Flava' => '100'], ['WDwarf (Waccamaw Dwarf)' => 'carrier']);
        // The makeup is changed to a species WDwarf is not known in: the recorded trait stays, and can still change.
        $this->save(['Oreophila' => '100'], ['WDwarf (Waccamaw Dwarf)' => 'shows']);

        $this->assertSame(['shows'], array_values(array_map(static fn ($state): string => $state->value, $this->app()->plantTraitService()->of($this->plant->id)->states)));
        $form = $this->send('GET', self::PAGE . '/edit', $this->grower)->body();
        $this->assertTrue(str_contains($form, 'data-species="' . $this->species('Flava') . '" data-recorded>'), 'The form never hides it.');
    }

    public function testTheFormMarksEachTraitWithItsSpeciesForTheScript(): void
    {
        $form = (string) preg_replace('/\s+/', ' ', $this->send('GET', '/plants/new', $this->grower)->body());

        $this->assertTrue(str_contains($form, 'data-species="' . $this->species('Flava') . '">'), 'WDwarf: Flava only.');
        $this->assertTrue(str_contains($form, '/assets/js/trait-species.js'));
        $this->assertTrue(is_file(dirname(__DIR__, 2) . '/public/assets/js/trait-species.js'));
    }

    public function testTheCardGivesWDwarfsDescriptionAndThePillItsShortName(): void
    {
        $this->save(['Flava' => '100'], ['WDwarf (Waccamaw Dwarf)' => 'carrier', 'Anthocyanin-free' => 'shows']);
        $page = (string) preg_replace('/\s+/', ' ', $this->send('GET', self::PAGE)->body());

        $this->assertTrue(str_contains($page, 'WDwarf (Waccamaw Dwarf): The only proven dwarf in Sarracenia so far. It comes from Flava Atropurpurea Waccamaw, which is heterozygous for it.'));
        $this->assertTrue(str_contains($page, '<span class="trait-pill" title="WDwarf (Waccamaw Dwarf) Het."><span aria-hidden="true">WDwarf Het.</span><span class="visually-hidden">WDwarf (Waccamaw Dwarf) Het.</span></span>'));
        $this->assertTrue(str_contains($page, '<span aria-hidden="true">AF</span><span class="visually-hidden">Anthocyanin-free</span>'));
    }

    public function testAnAdminSetsATraitsSpeciesAndDescriptionAndEachChangeIsLogged(): void
    {
        $lidless = $this->trait('Lidless');
        $this->listItems->updateItem($this->admin, $lidless, 'Lidless', null, 'recessive', [$this->species('Flava'), $this->species('Purpurea')], 'No lid at all.');
        $this->listItems->updateItem($this->admin, $lidless, 'Lidless', null, 'recessive', [], '');

        $logged = $this->db->fetchAll("SELECT field, old_value, new_value FROM change_log WHERE entity_type = 'option_item' AND entity_id = ? ORDER BY id", [$lidless]);
        $this->assertSame([
            ['field' => 'description', 'old_value' => null, 'new_value' => 'No lid at all.'],
            ['field' => 'species', 'old_value' => 'Flava, Leucophylla', 'new_value' => 'Flava, Purpurea'],
            ['field' => 'description', 'old_value' => 'No lid at all.', 'new_value' => null],
            ['field' => 'species', 'old_value' => 'Flava, Purpurea', 'new_value' => null],
        ], $logged);
        $this->assertSame([], $this->app()->plantTraitService()->allTraits()[1]->speciesIds, 'None ticked: every species.');

        // A species of another list is refused.
        $this->assertThrows(ValidationException::class, fn () => $this->listItems->updateItem($this->admin, $lidless, 'Lidless', null, 'recessive', [$lidless]));
    }

    public function testTheAdminPageShowsAndSavesATraitsSpecies(): void
    {
        $listId = (int) $this->db->fetchValue('SELECT id FROM option_lists WHERE system_key = ?', [OptionList::TRAITS]);
        $page = (string) preg_replace('/\s+/', ' ', $this->send('GET', '/admin/lists/' . $listId, $this->admin)->body());
        $this->assertTrue(str_contains($page, 'Lidless <span class="muted small">· Recessive</span> <span class="muted small">· Flava, Leucophylla</span>'));
        $this->assertTrue(str_contains($page, '<legend>Occurs in (none ticked: every species)</legend>'));

        $dwarf = $this->trait('WDwarf (Waccamaw Dwarf)');
        $sent = $this->send('POST', '/admin/list-items/' . $dwarf, $this->admin, [
            'label' => 'WDwarf (Waccamaw Dwarf)', 'inheritance' => 'recessive', 'trait_details' => '1',
            'species' => [(string) $this->species('Flava'), (string) $this->species('Alata')], 'description' => 'Changed.',
        ]);
        $this->assertSame(303, $sent->status());
        $this->assertSame('Changed.', $this->db->fetchValue('SELECT description FROM option_items WHERE id = ?', [$dwarf]));
        $this->assertSame(2, (int) $this->db->fetchValue('SELECT COUNT(*) FROM trait_species WHERE trait_item_id = ?', [$dwarf]));
    }

    public function testTheVarietyListPageGroupsTheVarietiesUnderTheirSpecies(): void
    {
        $listId = (int) $this->db->fetchValue('SELECT id FROM option_lists WHERE system_key = ?', [OptionList::VARIETIES]);
        $page = $this->send('GET', '/admin/lists/' . $listId, $this->admin)->body();

        foreach (['Alata', 'Flava', 'Purpurea', 'Minor', 'Rubra'] as $species) {
            $this->assertTrue(str_contains($page, '<h3>' . $species . '</h3>'), $species);
        }
        $this->assertTrue(str_contains($page, 'Okefenokeensis'));
        $this->assertTrue(str_contains($page, 'The site itself uses this list'));
    }

    /**
     * Save SARR-000001's makeup (species => percent, no variety) and traits (name => state).
     *
     * @param array<string, string> $shares
     * @param array<string, string> $traits
     */
    private function save(array $shares, array $traits): void
    {
        $rows = [];
        foreach ($shares as $name => $percent) {
            $rows[] = ['species' => (string) $this->species($name), 'variety' => '', 'percent' => $percent];
        }
        $states = [];
        foreach ($traits as $name => $state) {
            $states[$this->trait($name)] = $state;
        }
        $this->app()->plantService()->update($this->grower, $this->plant->id, [
            'name' => 'Old clone', 'no_cross' => true, 'makeup' => ['class' => '', 'rows' => $rows], 'traits' => $states,
        ], []);
    }

    private function species(string $name): int
    {
        return $this->itemId(OptionList::SPECIES, $name);
    }

    private function speciesName(int $id): string
    {
        return (string) $this->db->fetchValue('SELECT label FROM option_items WHERE id = ?', [$id]);
    }

    private function trait(string $name): int
    {
        return $this->itemId(OptionList::TRAITS, $name);
    }

    private function itemId(string $listKey, string $label): int
    {
        return (int) $this->db->fetchValue(
            'SELECT i.id FROM option_items i JOIN option_lists l ON l.id = i.list_id WHERE l.system_key = ? AND i.label = ?',
            [$listKey, $label]
        );
    }
}
