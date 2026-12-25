<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Plants;

use SarrSelectReg\Fields\OptionList;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\PlantListFilter;
use SarrSelectReg\Plants\PlantMakeup;
use SarrSelectReg\Plants\Species;
use SarrSelectReg\Plants\SpeciesShare;
use SarrSelectReg\Plants\Stage;
use SarrSelectReg\Plants\Variety;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * The Plants list's filters and columns (D159, answer i; PLANT_PAGE_PLAN.md
 * step 7): class, species and trait filters that work with the search box,
 * the stage filter and each other; their values in the address; the line
 * that says what is filtered; the Makeup column and the pills under the name.
 *
 * Four plants, all entered directly by $grower:
 *
 *   SARR-000001 Alpha  Two-species hybrid   Flava 50, Leucophylla 50   shows Lidless
 *   SARR-000002 Beta   Complex Hybrid  Flava 25, Purpurea 50      Lidless Het., Dwarf 50% pHet.
 *   SARR-000003 Gamma  Pure Species    Leucophylla 100            shows Anthocyanin-free; a Candidate
 *   SARR-000004 Delta  nothing recorded
 */
final class PlantListTest extends ControllerTestCase
{
    private Plant $alpha;
    private Plant $beta;
    private Plant $gamma;
    private Plant $delta;

    public function setUp(): void
    {
        parent::setUp();
        $this->alpha = $this->plant('Alpha', 'simple_hybrid', ['Flava' => '50', 'Leucophylla' => '50'], ['Lidless' => 'shows']);
        $this->beta = $this->plant('Beta', 'complex_hybrid', ['Flava' => '25', 'Purpurea' => '50'], ['Lidless' => 'carrier', 'WDwarf (Waccamaw Dwarf)' => 'possible_50']);
        $this->gamma = $this->plant('Gamma', 'pure_species', ['Leucophylla' => '100'], ['Anthocyanin-free' => 'shows']);
        $this->delta = $this->plant('Delta', '', [], []);
        $this->db->run('UPDATE plants SET stage = ? WHERE id = ?', [Stage::Candidate->value, $this->gamma->id]);
    }

    // ---- Each filter alone -----------------------------------------------------

    public function testTheClassFilterListsOnlyThatClass(): void
    {
        $this->assertSame(['Alpha'], $this->listed(['class' => 'simple_hybrid']));
        $this->assertSame(['Beta'], $this->listed(['class' => 'complex_hybrid']));
        $this->assertSame(['Gamma'], $this->listed(['class' => 'pure_species']));
    }

    public function testTheGenerationFilterReadsThePlantsOwnAndItsCrosss(): void
    {
        $this->app()->directionalCrossService()->update($this->grower, $this->cross->id, ['pod_parent' => 'S. flava', 'pollen_parent' => 'S. purpurea', 'generation' => 'f2'], []);
        $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Seedling'], []);
        $this->app()->plantService()->createDirect($this->grower, ['name' => 'Direct', 'no_cross' => '1', 'generation' => 'f2'], []);

        $this->assertSame(['Direct', 'Seedling'], $this->listed(['generation' => 'f2']));
        $this->assertSame([], $this->listed(['generation' => 'f1']));
        $body = $this->list(['generation' => 'f2']);
        $this->assertTrue(str_contains($body, 'of the generation F2'));
        $this->assertTrue(str_contains($body, '<option value="f2" selected>F2</option>'));
    }

    public function testTheSpeciesFilterListsEveryPlantWithAShareOfIt(): void
    {
        $this->assertSame(['Beta', 'Alpha'], $this->listed(['species' => $this->species('Flava')]));
        $this->assertSame(['Gamma', 'Alpha'], $this->listed(['species' => $this->species('Leucophylla')]));
        $this->assertSame([], $this->listed(['species' => $this->species('Minor')]));
    }

    public function testTheTraitFilterReadsShowsCarriesOrEither(): void
    {
        $lidless = $this->trait('Lidless');
        $this->assertSame(['Beta', 'Alpha'], $this->listed(['trait' => $lidless]), 'Without a choice: shows or carries.');
        $this->assertSame(['Beta', 'Alpha'], $this->listed(['trait' => $lidless, 'trait_is' => 'either']));
        $this->assertSame(['Alpha'], $this->listed(['trait' => $lidless, 'trait_is' => 'shows']));
        $this->assertSame(['Beta'], $this->listed(['trait' => $lidless, 'trait_is' => 'carries']));
        // A possible carrier is a chance, not a fact: never listed, as it earns no pill.
        $this->assertSame([], $this->listed(['trait' => $this->trait('WDwarf (Waccamaw Dwarf)')]));
        // "Shows or carries" with no trait chosen narrows nothing.
        $this->assertSame(['Delta', 'Gamma', 'Beta', 'Alpha'], $this->listed(['trait_is' => 'shows']));
    }

    public function testPossibleCarriersTooWidensCarriesButNeverToUnsure(): void
    {
        $dwarf = $this->trait('WDwarf (Waccamaw Dwarf)');
        $this->plant('Epsilon', '', [], ['WDwarf (Waccamaw Dwarf)' => 'unsure']);
        $this->plant('Zeta', '', [], ['WDwarf (Waccamaw Dwarf)' => 'possible_25']);
        $this->plant('Eta', '', [], ['WDwarf (Waccamaw Dwarf)' => 'possible_66']);
        $this->plant('Theta', '', [], ['WDwarf (Waccamaw Dwarf)' => 'carrier']);
        $this->plant('Iota', '', [], ['WDwarf (Waccamaw Dwarf)' => 'shows']);

        $this->assertSame(['Theta'], $this->listed(['trait' => $dwarf, 'trait_is' => 'carries']));
        // Carriers and the 66%, 50% and 25% pHet.s; not "Unsure", not "shows".
        $this->assertSame(['Theta', 'Eta', 'Zeta', 'Beta'], $this->listed(['trait' => $dwarf, 'trait_is' => 'carries_possible']));
        $this->assertSame(['Beta'], $this->listed(['trait' => $this->trait('Lidless'), 'trait_is' => 'carries_possible']));

        $body = $this->list(['trait' => $dwarf, 'trait_is' => 'carries_possible']);
        $this->assertTrue(str_contains($body, '4 plants match: carrying or possibly carrying WDwarf (Waccamaw Dwarf).'));
        $this->assertTrue(str_contains($body, '<option value="carries_possible" selected>carries (possible carriers too)</option>'));
    }

    public function testShowsFollowsHowTheTraitIsInherited(): void
    {
        $lidless = $this->trait('Lidless');
        $shows = ['trait' => $lidless, 'trait_is' => 'shows'];

        // Recessive: a Heterozygous plant carries it without showing it.
        $this->assertSame(['Alpha'], $this->listed($shows));
        $this->assertTrue(str_contains($this->list($shows), '1 plant matches: showing Lidless.'));

        // Dominant: Beta, Heterozygous, shows it too.
        $this->db->run('UPDATE option_items SET inheritance = ? WHERE id = ?', ['dominant', $lidless]);
        $this->assertSame(['Beta', 'Alpha'], $this->listed($shows));
        $this->assertTrue(str_contains($this->list($shows), '2 plants match: showing Lidless (dominant, so Heterozygous plants show it too).'));
        $this->assertSame(['Beta'], $this->listed(['trait' => $lidless, 'trait_is' => 'carries']));
        $this->assertSame(['Beta', 'Alpha'], $this->listed(['trait' => $lidless]));

        // Incompletely dominant: it shows in part.
        $this->db->run('UPDATE option_items SET inheritance = ? WHERE id = ?', ['incompletely_dominant', $lidless]);
        $this->assertSame(['Beta', 'Alpha'], $this->listed($shows));
        $this->assertTrue(str_contains($this->list($shows), 'showing Lidless (incompletely dominant, so Heterozygous plants show it in part).'));
    }

    public function testAVarietyOfAnotherSpeciesIsSaidToBeLeftOut(): void
    {
        $venosa = (string) $this->db->fetchValue("SELECT id FROM option_items WHERE system_key = 'purpurea_venosa' AND parent_item_id IS NOT NULL");
        $asked = ['species' => $this->species('Flava'), 'variety' => $venosa];
        $note = 'Venosa is a variety of Purpurea, not of Flava, so the list is not narrowed to it.';

        $this->assertSame(['Beta', 'Alpha'], $this->listed($asked));
        $this->assertTrue(str_contains($this->list($asked), $note));
        // Said once: the page links and "Show all" do not carry it on.
        $this->assertSame(['species' => $asked['species']], $this->filter($asked)->toQuery());

        // Nothing was left out: a variety of its own species, or alone.
        $this->assertFalse(str_contains($this->list(['species' => $this->species('Purpurea'), 'variety' => $venosa]), 'not narrowed to it'));
        $this->assertFalse(str_contains($this->list(['variety' => $venosa]), 'not narrowed to it'));
    }

    public function testFindByAncestryLeadsToTheSpeciesTheSearchTextNames(): void
    {
        $flava = $this->species('Flava');

        // A search for "flava" reads names and parents, and here finds none of the two plants with Flava in them.
        $searched = ['q' => 'S. flava', 'class' => 'simple_hybrid', 'sort' => 'name'];
        $this->assertSame([], $this->listed($searched));
        $body = $this->list($searched);
        $this->assertTrue(str_contains($body, 'For every plant with Flava in its makeup:'));
        // The species takes the place of the text; the other filters and the order stay.
        $this->assertTrue(str_contains($body, '<a href="/plants?species=' . $flava . '&amp;class=simple_hybrid&amp;sort=name">Find by ancestry</a>'));

        // No species named, or two: to Browse by classification.
        foreach ([[], ['q' => 'alpha'], ['q' => 'flava x leucophylla'], ['q' => 'flavax']] as $values) {
            $this->assertTrue(str_contains($this->list($values), '<a href="/classification">Find by ancestry</a>'), implode('', $values));
        }
        // A species is chosen already: the list is by ancestry.
        $this->assertFalse(str_contains($this->list(['species' => $flava]), 'Find by ancestry'));
    }

    // ---- Together -------------------------------------------------------------

    public function testTheFiltersWorkTogetherAndWithTheSearchAndStage(): void
    {
        $flava = $this->species('Flava');
        $leuco = $this->species('Leucophylla');

        $this->assertSame(['Alpha'], $this->listed(['species' => $flava, 'class' => 'simple_hybrid']));
        $this->assertSame(['Beta'], $this->listed(['species' => $flava, 'trait' => $this->trait('Lidless'), 'trait_is' => 'carries']));
        $this->assertSame(['Alpha'], $this->listed(['q' => 'alp', 'species' => $leuco]));
        $this->assertSame(['Gamma'], $this->listed(['stage' => 'candidate', 'species' => $leuco]));
        $this->assertSame(['Gamma'], $this->listed([
            'stage' => 'candidate', 'class' => 'pure_species', 'species' => $leuco,
            'trait' => $this->trait('Anthocyanin-free'), 'trait_is' => 'shows', 'q' => 'gamma',
        ]));
    }

    public function testACombinationNoPlantMeetsListsNothing(): void
    {
        $this->assertSame([], $this->listed(['stage' => 'candidate', 'species' => $this->species('Flava')]));
        $this->assertSame([], $this->listed(['class' => 'pure_species', 'trait' => $this->trait('Lidless')]));
        $this->assertSame([], $this->listed(['q' => 'delta', 'class' => 'simple_hybrid']));
    }

    public function testAValueTheSiteDoesNotKnowIsIgnored(): void
    {
        $filter = $this->filter(['class' => 'mixed', 'species' => '99999', 'trait' => 'lidless', 'trait_is' => 'maybe', 'stage' => 'seed']);

        $this->assertFalse($filter->isNarrowed());
        $this->assertSame([], $filter->toQuery());
        $this->assertSame(['Delta', 'Gamma', 'Beta', 'Alpha'], $this->names($filter));
        // A trait's id from the species list is not a trait.
        $this->assertSame(null, $this->filter(['trait' => $this->species('Flava')])->trait);
    }

    public function testTheFilterGoesBackIntoTheAddressAsItCame(): void
    {
        $values = [
            'q' => 'alp', 'stage' => 'individual', 'class' => 'simple_hybrid',
            'species' => $this->species('Flava'), 'trait' => $this->trait('Lidless'), 'trait_is' => 'shows',
        ];
        $this->assertSame($values, $this->filter($values)->toQuery());
        // "Either" is the plain meaning of a trait, so it stays out of the address.
        $this->assertSame(['trait' => $this->trait('Lidless')], $this->filter(['trait' => $this->trait('Lidless'), 'trait_is' => 'either'])->toQuery());
    }

    public function testTheCountAndPagesFollowTheFilter(): void
    {
        $search = $this->app()->plantSearch();
        $filter = $this->filter(['species' => $this->species('Flava')]);

        $second = $search->plantsListed($filter, 2, 1);
        $this->assertSame(2, $second['pagination']->total);
        $this->assertSame(['Alpha'], array_map(static fn (Plant $plant): ?string => $plant->name, $second['rows']));
        $this->assertSame([$this->alpha->id], array_keys($second['makeups']), 'Makeups are read for the page shown only.');
    }

    // ---- Partial IDs (D171) ------------------------------------------------------

    public function testDigitsListThePlantsWhoseIdContainsThem(): void
    {
        $this->assertSame(['Alpha'], $this->listed(['q' => '1']));
        $this->assertSame(['Beta'], $this->listed(['q' => '002']));
        $this->assertSame(['Delta', 'Gamma', 'Beta', 'Alpha'], $this->listed(['q' => '0000']));
        $this->assertSame(['Gamma'], $this->listed(['q' => '3', 'stage' => 'candidate']), 'With the other filters.');
        $this->assertSame([], $this->listed(['q' => '9']));
    }

    public function testThePlantTheDigitsNumberComesFirst(): void
    {
        $this->plantNumbered('Kappa', 1012);

        $this->assertSame(['Alpha', 'Kappa'], $this->listed(['q' => '1']), 'Newest first would put Kappa first.');
        $this->assertSame(['Kappa'], $this->listed(['q' => 'sarr 101']));
    }

    public function testDigitsStillFindNamesThatHoldThem(): void
    {
        $this->plant('Red 4 Ever', '', [], []);

        // SARR-000004 by its number, so first; SARR-000005 by its name.
        $this->assertSame(['Delta', 'Red 4 Ever'], $this->listed(['q' => '4']));
    }

    public function testAnIdThatDoesNotExistListsThePlantsHoldingItsNumber(): void
    {
        $this->plantNumbered('Kappa', 1012);

        $body = $this->list(['q' => 'SARR-101']);
        $this->assertTrue(str_contains($body, 'There is no record SARR-000101.'));
        $this->assertTrue(str_contains($body, '1 plant matches: ID, name or parent matching “SARR-101”.'));
        $this->assertTrue(str_contains($body, 'SARR-001012'));

        // An ID of another kind lists no plants by number.
        $this->assertSame([], $this->listed(['q' => 'DC-1']));
        $this->assertTrue(str_contains($this->list(['q' => 'SARR-77']), 'There is no record SARR-000077.'));
    }

    public function testTheSearchBoxAsksForSuggestions(): void
    {
        $body = $this->list([]);
        $this->assertTrue(str_contains($body, 'id="plants-search"'));
        $this->assertTrue(str_contains($body, 'autocomplete="off" data-suggest="plants"'));
        // The layout loads the script and tells it where to ask.
        $this->assertTrue(str_contains($body, 'js/search-suggest.js'));
        $this->assertTrue(str_contains($body, 'data-suggest-url="/search/suggest"'));
    }

    // ---- The page -------------------------------------------------------------

    public function testThePageSaysWhatIsFilteredAndHowManyMatch(): void
    {
        $body = $this->list(['species' => $this->species('Flava'), 'class' => 'simple_hybrid']);
        $this->assertTrue(str_contains($body, '1 plant matches: Two-species hybrid; with Flava in their makeup.'));
        $this->assertTrue(str_contains($body, $this->alpha->code()));
        $this->assertFalse(str_contains($body, $this->beta->code()));

        $body = $this->list(['trait' => $this->trait('Lidless'), 'trait_is' => 'carries', 'stage' => 'individual']);
        $this->assertTrue(str_contains($body, '1 plant matches: at the stage Individual Plant Record; carrying Lidless.'));

        $body = $this->list(['trait' => $this->trait('Lidless')]);
        $this->assertTrue(str_contains($body, '2 plants match: showing or carrying Lidless.'));
    }

    public function testAnEmptyResultSaysWhatWasAskedFor(): void
    {
        $body = $this->list(['q' => 'delta', 'class' => 'simple_hybrid']);
        $this->assertTrue(str_contains($body, 'No plants match: name or parent matching “delta”; Two-species hybrid.'));
        $this->assertTrue(str_contains($body, 'Show all'));
    }

    public function testTheFiltersKeepTheirChoicesInTheForm(): void
    {
        $flava = $this->species('Flava');
        $body = $this->list(['species' => $flava, 'class' => 'complex_hybrid', 'trait' => $this->trait('WDwarf (Waccamaw Dwarf)'), 'trait_is' => 'carries']);

        $this->assertTrue(str_contains($body, '<option value="complex_hybrid" selected>'));
        $this->assertTrue(str_contains($body, '<option value="' . $flava . '" selected>'));
        $this->assertTrue(str_contains($body, '<option value="' . $this->trait('WDwarf (Waccamaw Dwarf)') . '" selected>'));
        $this->assertTrue(str_contains($body, '<option value="carries" selected>'));
    }

    public function testTheFiltersStandOnTwoLinesOfOneGridWithSearchEndingTheFirst(): void
    {
        $body = $this->list([]);

        // The first line: the search box, stage, class and the Search button (D180).
        $lines = explode('<div class="plant-filters__line">', $body);
        $this->assertSame(3, count($lines), 'Two lines of filters.');
        $first = substr($lines[1], 0, (int) strpos($lines[1], '<details'));
        foreach (['plants-search', 'plants-stage', 'plants-class'] as $id) {
            $this->assertTrue(str_contains($first, 'id="' . $id . '"'), $id);
        }
        $this->assertTrue(str_contains($first, '<button type="submit" class="btn plant-filters__submit">Search</button>'));
        $second = substr($lines[2], 0, (int) strpos($lines[2], '</form>'));
        foreach (['plants-species', 'plants-trait', 'plants-trait-is', 'plants-generation'] as $id) {
            $this->assertTrue(str_contains($second, 'id="' . $id . '"'), $id);
        }

        // Both lines have the same columns, so their boxes line up.
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/css/site.css');
        $this->assertTrue((bool) preg_match('#\.plant-filters__line \{\s*display: grid;\s*grid-template-columns: [^;]+;#', $css));
    }

    public function testOnAPhoneTheSecondLineIsFoldedUnlessInUse(): void
    {
        // Open in the markup, so it shows without JavaScript; plant-filters.js folds it on a phone.
        $body = $this->list([]);
        $this->assertTrue(str_contains($body, '<details class="plant-filters__more" open data-fold-on-phone>'));
        $this->assertTrue(str_contains($body, '<summary>More filters</summary>'));
        $this->assertTrue(str_contains($body, 'src="/assets/js/plant-filters.js'));

        // A species, trait or generation in use keeps it open on a phone too.
        foreach ([['species' => $this->species('Flava')], ['trait' => $this->trait('Lidless')], ['generation' => 'f1']] as $values) {
            $this->assertTrue(str_contains($this->list($values), '<details class="plant-filters__more" open>'), implode(',', array_keys($values)));
        }
        // A filter of the first line does not.
        $this->assertTrue(str_contains($this->list(['stage' => 'candidate']), 'open data-fold-on-phone>'));

        // The summary shows on a phone only; there every box is the screen's width.
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/css/site.css');
        $phone = explode('@media (max-width: 500px)', explode('@media (max-width: 700px)', $css, 2)[1], 2)[0];
        $this->assertTrue(str_contains($css, ".plant-filters__more > summary {\n    display: none;"));
        $this->assertTrue(str_contains($phone, ".plant-filters__line {\n        grid-template-columns: minmax(0, 1fr);"));
        $this->assertTrue(str_contains($phone, ".plant-filters__more > summary {\n        display: list-item;"));
    }

    public function testOnAPhoneTheSearchButtonStandsAfterMoreFilters(): void
    {
        // R3-13, D198: a second Search button after the fold, the one for a phone.
        $body = $this->list([]);
        $afterFold = substr($body, (int) strpos($body, '</details>'), (int) strpos($body, '</form>') - (int) strpos($body, '</details>'));
        $this->assertTrue(str_contains($afterFold, '<button type="submit" class="btn plant-filters__submit--phone">Search</button>'));
        $this->assertSame(2, substr_count(substr($body, (int) strpos($body, 'class="plant-filters"'), (int) strpos($body, '</form>') - (int) strpos($body, 'class="plant-filters"')), '<button type="submit"'));

        // Each shows at its own width only: the first line's on a wider screen, the second on a phone.
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/css/site.css');
        $phone = explode('@media (max-width: 500px)', explode('@media (max-width: 700px)', $css, 2)[1], 2)[0];
        $wide = substr($css, 0, (int) strpos($css, '@media (max-width: 700px)'));
        $this->assertTrue(str_contains($wide, ".plant-filters__submit--phone {\n    display: none;"));
        $this->assertTrue(str_contains($phone, ".plant-filters__submit {\n        display: none;"));
        $this->assertTrue(str_contains($phone, ".plant-filters__submit--phone {\n        display: inline-block;"));
    }

    public function testANarrowedVarietyFilterNamesTheVarietyAlone(): void
    {
        // R3-12, D198: "Venosa (Purpurea)" without JavaScript; dependent-select.js puts the short words in.
        $body = $this->list([]);
        $this->assertTrue((bool) preg_match('#data-short-label="Venosa">\s*Venosa \(Purpurea\)\s*</option>#', $body));
        $script = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/js/dependent-select.js');
        $this->assertTrue(str_contains($script, "option.textContent = option.getAttribute('data-short-label');"));
    }

    public function testShowAllStandsInTheLineSayingWhatMatches(): void
    {
        $body = $this->list(['class' => 'simple_hybrid']);
        $this->assertTrue((bool) preg_match('#1 plant matches: Two-species hybrid\.\s*<a href="/plants">Show all</a></p>#', $body));

        $none = $this->list(['class' => 'simple_hybrid', 'stage' => 'select']);
        $this->assertTrue(str_contains($none, 'No plants match: at the stage Select; Two-species hybrid. <a href="/plants">Show all</a>'));

        $this->assertFalse(str_contains($this->list([]), 'Show all'), 'Nothing to clear.');
    }

    public function testAPhoneSortsWithASortByDropdown(): void
    {
        $body = $this->list(['stage' => 'individual', 'sort' => '-added_by,name']);
        $form = substr($body, (int) strpos($body, '<form method="get" action="/plants" class="sort-select">'));
        $form = substr($form, 0, (int) strpos($form, '</form>'));

        // It keeps the filters, and offers every order, "Added by", "From" and "Added" included.
        $this->assertTrue(str_contains($form, '<input type="hidden" name="stage" value="individual">'));
        $this->assertTrue(str_contains($form, '<label for="plants-sort">Sort by</label>'));
        $this->assertSame(14, substr_count($form, '<option '), 'Seven columns, each way round.');
        foreach (['ID (highest first)', 'Stage (highest first)', 'Stage (lowest first)', 'From (lowest Growout ID first)', 'Added (newest first)', 'Added by (A to Z)'] as $label) {
            $this->assertTrue(str_contains($form, '>' . $label . '</option>'), $label);
        }
        // The main column of the order in use is the one selected.
        $this->assertTrue(str_contains($form, '<option value="-added_by" selected>Added by (Z to A)</option>'));
        $this->assertSame(1, substr_count($form, ' selected>'));
        $this->assertTrue(str_contains($form, '<button type="submit" class="btn btn--small btn--outline">Sort</button>'));

        // The default order selects "ID (highest first)".
        $this->assertTrue(str_contains($this->list([]), '<option value="-id" selected>ID (highest first)</option>'));

        // A phone shows the dropdown and hides the headings; a wider screen the other way round.
        $this->assertTrue(str_contains($body, '<table class="table table--sort-select plant-list">'));
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/css/site.css');
        $phone = explode('@media (max-width: 500px)', explode('@media (max-width: 700px)', $css, 2)[1], 2)[0];
        $this->assertTrue((bool) preg_match('#\.sort-select \{\s*display: none;#', $css));
        $this->assertTrue((bool) preg_match('#\.sort-select \{\s*display: flex;#', $phone));
        $this->assertTrue((bool) preg_match('#\.table\.table--sort-select thead,[^{}]*\{\s*position: absolute;#', $phone));
        $this->assertTrue((bool) preg_match('#\.table\.table--sort-select thead:focus-within \{\s*position: static;#', $phone), 'A focused heading link shows.');
        $this->assertTrue((bool) preg_match('#\.sort-line__hint \{\s*display: none;#', $phone), 'The words about clicking a heading are hidden.');
    }

    public function testFromIsALesserColumnAndTheParentsAreNot(): void
    {
        $body = $this->list([]);
        $this->assertTrue(str_contains($body, '<th scope="col" class="table__sortable table__lesser">'));
        $this->assertTrue((bool) preg_match('#<th scope="col" class="table__sortable table__lesser">\s*<a class="sort-link" href="[^"]*">From</a>#', $body));
        $this->assertTrue((bool) preg_match('#<th scope="col" class="table__sortable table__wrap-heading">\s*<a class="sort-link" href="[^"]*">Pod parent × pollen parent</a>#u', $body));
    }

    public function testARetiredSpeciesStaysAChoiceMarkedRetired(): void
    {
        $this->db->run('UPDATE option_items SET is_active = 0 WHERE id = ?', [$this->species('Purpurea')]);

        $this->assertTrue(str_contains($this->list([]), 'With Purpurea (retired)'));
        $this->assertSame(['Beta'], $this->listed(['species' => $this->species('Purpurea')]));
    }

    public function testTheSpeciesFilterOffersTheEightSpeciesAndReadsAnOldAddressOfAFormAsItsVariety(): void
    {
        $venosa = (string) $this->db->fetchValue(
            "SELECT v.id FROM option_items v JOIN option_lists l ON l.id = v.list_id WHERE l.system_key = 'varieties' AND v.system_key = 'purpurea_venosa'"
        );
        $this->app()->plantService()->createDirect($this->grower, [
            'no_cross' => true, 'name' => 'Kappa',
            'makeup' => ['class' => '', 'rows' => [['species' => $this->species('Purpurea'), 'variety' => $venosa, 'percent' => '100']]],
        ], []);
        $retiredVenosa = (string) $this->db->fetchValue("SELECT id FROM option_items WHERE system_key = 'purpurea_venosa' AND is_active = 0");

        $body = $this->list([]);
        $start = (int) strpos($body, 'id="plants-species"');
        $this->assertSame(8 + 1, substr_count(substr($body, $start, (int) strpos($body, '</select>', $start) - $start), '<option'), 'The eight species and "Any species".');
        $this->assertFalse(str_contains($body, 'Purpurea Venosa'));

        // /plants?species=<the retired "Purpurea Venosa"> lists the plants of Purpurea var. Venosa.
        $filter = $this->filter(['species' => $retiredVenosa]);
        $this->assertSame('Purpurea', $filter->species?->name);
        $this->assertSame('Venosa', $filter->variety?->name);
        $this->assertSame(['species' => $this->species('Purpurea'), 'variety' => $venosa], $filter->toQuery());
        $this->assertSame(['Kappa'], $this->names($filter));
        $this->assertSame(['Kappa', 'Beta'], $this->listed(['species' => $this->species('Purpurea')]), 'The species alone takes every variety.');
        $this->assertTrue(str_contains($this->list(['species' => $retiredVenosa]), '1 plant matches: with Purpurea var. Venosa in their makeup.'));
        // A variety of another species is ignored.
        $this->assertSame(null, $this->filter(['species' => $this->species('Flava'), 'variety' => $venosa])->variety);
    }

    public function testTheMakeupColumnAndThePillsUnderTheName(): void
    {
        $body = $this->list([]);

        $this->assertTrue(str_contains($body, '<th scope="col">Makeup</th>'));
        $this->assertTrue(str_contains($body, '>Flava 50, Leuco. 50</span>'));
        $this->assertTrue(str_contains($body, 'title="Two-species hybrid: Flava 50%, Leucophylla 50%"'), 'The full line as a tooltip.');
        $this->assertTrue(str_contains($body, '>Flava 25, Purp. 50, Unknown 25</span>'));
        $this->assertTrue(str_contains($body, '<span class="class-pill">Two-species hybrid</span>'));
        $this->assertTrue(str_contains($body, '<span class="trait-pill">Lidless</span>'));
        $this->assertTrue(str_contains($body, '<span class="trait-pill">Lidless Het.</span>'));
        $this->assertFalse(str_contains($body, 'WDwarf Het.'), 'A possible carrier earns no pill.');
        // Every column of before but "Added by" is still there, a sortable heading (D175); the lesser ones
        // hide at phone width. "Added by" was left out so the table fits a desktop page (D180).
        $headings = ['ID' => '', 'Name' => '', 'Pod parent × pollen parent' => ' table__wrap-heading', 'From' => ' table__lesser', 'Stage' => '', 'Added' => ' table__lesser'];
        foreach ($headings as $heading => $lesser) {
            $pattern = '#<th scope="col" class="table__sortable' . $lesser . '"[^>]*>\s*<a class="sort-link" href="[^"]*">' . preg_quote($heading, '#') . '(</a>|<span)#u';
            $this->assertTrue((bool) preg_match($pattern, $body), $heading);
        }
        $this->assertFalse(str_contains($body, '">Added by</a>'), 'No "Added by" heading.');
    }

    public function testAtPhoneWidthEachPlantIsABlockOfTheSameMarkup(): void
    {
        $body = $this->send('GET', '/plants')->body();
        $this->assertTrue(str_contains($body, '<table class="table table--sort-select plant-list">'), 'One table, desktop and phone alike.');
        $this->assertSame(1, substr_count($body, '<thead>'), 'The headings are still there to be read out.');

        // The phone rules: inside the 700 px block, the list leaves the sideways-scrolling rule and becomes blocks.
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/css/site.css');
        $phone = explode('@media (max-width: 500px)', explode('@media (max-width: 700px)', $css, 2)[1], 2)[0];
        foreach (['.table-scroll .table:not(.table--stack):not(.plant-list) {', '.plant-list tr {', 'display: grid;', '.plant-list td.table__thumb {'] as $rule) {
            $this->assertTrue(str_contains($phone, $rule), $rule);
        }
        // Before the rules for each width (section 6) the list has only its closer cells (D187); the rest of its desktop rules are on its parts.
        $everyWidth = explode('/* 6. Screen widths', $css, 2)[0];
        $this->assertSame(2, preg_match_all('/\.plant-list[ ,{]/', $everyWidth), 'Only ".plant-list th, .plant-list td" outside section 6.');
        $this->assertTrue((bool) preg_match('#\.plant-list th,\s*\.plant-list td \{\s*padding-left: 6px;\s*padding-right: 6px;\s*\}#', $css));
    }

    public function testAtPhoneWidthAnEmptyCellIsLeftOutNotADashLine(): void
    {
        // Delta has nothing recorded; with no name either, both its Name and Makeup cells are empty.
        $this->db->run('UPDATE plants SET name = NULL, name_key = NULL WHERE id = ?', [$this->delta->id]);
        $body = $this->list([]);
        $row = explode('</tr>', explode($this->delta->code(), $body, 2)[1], 2)[0];

        $this->assertSame(2, substr_count($row, 'plant-list__empty">'), 'Name and Makeup are marked empty.');
        $this->assertTrue(str_contains($row, '<td class="plant-list__name plant-list__empty">'));
        $this->assertSame(2, substr_count($row, '>—</span>'), 'A wide screen still shows the dash, so the columns line up.');
        $this->assertTrue(str_contains($row, 'Not from a recorded cross'), 'The parents line says something, and stays.');

        // A plant with a name and a makeup has no empty cell.
        $alphaRow = explode('</tr>', explode($this->alpha->code(), $body, 2)[1], 2)[0];
        $this->assertFalse(str_contains($alphaRow, 'plant-list__empty'));

        // No name but pills: the dash before the pills is marked, the cell is not.
        $this->db->run('UPDATE plants SET name = NULL, name_key = NULL WHERE id = ?', [$this->alpha->id]);
        $alphaRow = explode('</tr>', explode($this->alpha->code(), $this->list([]), 2)[1], 2)[0];
        $this->assertTrue(str_contains($alphaRow, '<span class="muted plant-list__none">—</span>'));
        $this->assertSame(0, substr_count($alphaRow, 'plant-list__empty'), 'The pills keep the Name line.');

        // The rule that hides them is in the phone block only.
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/css/site.css');
        $phone = explode('@media (max-width: 500px)', explode('@media (max-width: 700px)', $css, 2)[1], 2)[0];
        $this->assertTrue(str_contains($phone, ".plant-list td.plant-list__empty,"), 'Hidden at phone width.');
    }

    // ---- Fitting a desktop page (D187) ----------------------------------------------

    public function testTheMakeupColumnIsLeftOutWhenNoPlantOfThePageHasShares(): void
    {
        // Delta alone has no shares: a page of Delta only has no Makeup column at all, not a column of dashes.
        $body = $this->list(['q' => 'Delta']);
        $this->assertTrue(str_contains($body, $this->delta->code()));
        $this->assertFalse(str_contains($body, '<th scope="col">Makeup</th>'));
        $row = explode('</tr>', explode($this->delta->code(), $body, 2)[1], 2)[0];
        $this->assertFalse(str_contains($row, 'plant-list__empty'), 'No Makeup cell, so no empty one.');
        $this->assertSame(8 - 1, substr_count(explode('</tr>', explode('<thead>', $body, 2)[1], 2)[0], '<th'), 'Seven headings.');

        // One plant with shares on the page brings the column back, and the others show a dash in it.
        $body = $this->list([]);
        $this->assertTrue(str_contains($body, '<th scope="col">Makeup</th>'));
        $row = explode('</tr>', explode($this->delta->code(), $body, 2)[1], 2)[0];
        $this->assertTrue(str_contains($row, '<td class="plant-list__empty">'), "Delta's Makeup cell is there, marked empty.");

        // The rule is the page's, not the whole list's: the service says so for the plants it read.
        $search = $this->app()->plantSearch();
        $this->assertFalse($search->plantsNamed('Delta')['makeupColumn']);
        $this->assertTrue($search->plantsNamed('')['makeupColumn']);
    }

    public function testAddedShowsTheMonthInTheViewersTimeZone(): void
    {
        // 3 AM on New Year's Day in UTC is still December in the site's own time zone (Pacific).
        $this->db->run('UPDATE plants SET created_at = ? WHERE id = ?', ['2026-01-01 03:00:00', $this->delta->id]);
        $row = explode('</tr>', explode($this->delta->code(), $this->list([]), 2)[1], 2)[0];

        $this->assertTrue(str_contains($row, '<td class="table__lesser nowrap">Dec 2025</td>'));
    }

    public function testTheStagePillMayWrapInTheList(): void
    {
        $body = $this->list([]);
        $this->assertSame(4, substr_count($body, '<td class="plant-list__stage"><span class="stage-pill'), 'Every row marks its stage cell.');

        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/css/site.css');
        $this->assertTrue((bool) preg_match('#\.plant-list__stage \.stage-pill \{\s*white-space: normal;#', $css));
        // The one long heading may wrap too, so it does not set the parents column's width.
        $this->assertTrue((bool) preg_match('#\.table__wrap-heading \.sort-link \{\s*white-space: normal;#', $css));
    }

    public function testTheShortLineUsesTheFixedShortNames(): void
    {
        $this->assertSame('Leuco.', PlantMakeup::shortName(new Species(1, 'Leucophylla', true, 'leucophylla')));
        $this->assertSame('Purp.', PlantMakeup::shortName(new Species(2, 'Purpurea', true, 'purpurea')));
        // The forms keep their short names, as retired species and as varieties (D193).
        $this->assertSame('R. Alabamensis', PlantMakeup::shortName(new Species(3, 'Rubra Alabamensis', false, 'alabamensis')));
        $this->assertSame('P. Montana', PlantMakeup::shortName(new Species(4, 'Purpurea Montana', false, 'purpurea_montana')));
        $purpurea = new Species(2, 'Purpurea', true, 'purpurea');
        $this->assertSame('P. Montana', (new SpeciesShare($purpurea, 50, new Variety(9, 2, 'Montana', true, 'purpurea_montana')))->shortName());
        $this->assertSame('P. Spotted', (new SpeciesShare($purpurea, 50, new Variety(10, 2, 'Spotted', true)))->shortName(), 'A variety an Admin added.');
        $this->assertSame('Flava', PlantMakeup::shortName(new Species(5, 'Flava', true, 'flava')));
        // The short name follows the key, so an Admin's new label does not change it...
        $this->assertSame('Leuco.', PlantMakeup::shortName(new Species(1, 'White-top', true, 'leucophylla')));
        // ...and a species with no key, or a key with no short name, shows its full label.
        $this->assertSame('Leucophylla hybrid swarm', PlantMakeup::shortName(new Species(6, 'Leucophylla hybrid swarm', true)));
        $this->assertSame('Something new', PlantMakeup::shortName(new Species(7, 'Something new', true, 'something_new')));
        $this->assertSame('', $this->app()->plantMakeupService()->of($this->delta->id)->shortLine());
        $this->assertSame('Leuco. 100', $this->app()->plantMakeupService()->of($this->gamma->id)->shortLine());
    }

    public function testThePageReadsTheSameMakeupsAndTraitsAsThePlantPage(): void
    {
        $ids = [$this->alpha->id, $this->beta->id, $this->gamma->id, $this->delta->id];
        $makeups = $this->app()->plantMakeupService();
        $traits = $this->app()->plantTraitService();
        $listMakeups = $makeups->ofPlants($ids);
        $listTraits = $traits->ofPlants($ids);

        foreach ($ids as $id) {
            $this->assertSame($makeups->of($id)->line(), $listMakeups[$id]->line(), "makeup of $id");
            $this->assertSame($traits->of($id)->pills(), $listTraits[$id]->pills(), "pills of $id");
        }
        $this->assertSame([], $makeups->ofPlants([]));
        $this->assertSame([], $traits->ofPlants([]));
    }

    // ---- Helpers --------------------------------------------------------------

    /**
     * @param array<string, string> $shares species name => percent
     * @param array<string, string> $traits trait name => state
     */
    private function plant(string $name, string $class, array $shares, array $traits): Plant
    {
        $rows = [];
        foreach ($shares as $species => $percent) {
            $rows[] = ['species' => $this->species($species), 'variety' => '', 'percent' => $percent];
        }
        $states = [];
        foreach ($traits as $trait => $state) {
            $states[$this->trait($trait)] = $state;
        }

        return $this->app()->plantService()->createDirect($this->grower, [
            'no_cross' => true, 'name' => $name,
            'makeup'   => ['class' => $class, 'rows' => $rows],
            'traits'   => $states,
        ], []);
    }

    /** A plant with nothing recorded but its name, renumbered so its code holds other plants' digits. */
    private function plantNumbered(string $name, int $id): void
    {
        $plant = $this->plant($name, '', [], []);
        $this->db->run('UPDATE plants SET id = ? WHERE id = ?', [$id, $plant->id]);
    }

    /** @param array<string, string> $values */
    private function filter(array $values): PlantListFilter
    {
        return $this->app()->plantSearch()->filterFrom($values);
    }

    /**
     * The names the list shows for these address values, newest first.
     *
     * @param array<string, string> $values
     * @return list<string|null>
     */
    private function listed(array $values): array
    {
        return $this->names($this->filter($values));
    }

    /** @return list<string|null> */
    private function names(PlantListFilter $filter): array
    {
        return array_map(static fn (Plant $plant): ?string => $plant->name, $this->app()->plantSearch()->plantsListed($filter)['rows']);
    }

    /** @param array<string, string> $values */
    private function list(array $values): string
    {
        $response = $this->send('GET', '/plants', null, [], $values);
        $this->assertSame(200, $response->status());

        return $response->body();
    }

    private function species(string $name): string
    {
        return $this->itemId(OptionList::SPECIES, $name);
    }

    private function trait(string $name): string
    {
        return $this->itemId(OptionList::TRAITS, $name);
    }

    private function itemId(string $listKey, string $label): string
    {
        return (string) $this->db->fetchValue(
            'SELECT i.id FROM option_items i JOIN option_lists l ON l.id = i.list_id WHERE l.system_key = ? AND i.label = ?',
            [$listKey, $label]
        );
    }
}
