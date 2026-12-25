<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Plants;

use SarrSelectReg\Fields\OptionList;
use SarrSelectReg\Plants\ClassificationBranch;
use SarrSelectReg\Plants\ClassificationLine;
use SarrSelectReg\Plants\HybridClass;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\PlantMakeup;
use SarrSelectReg\Plants\Species;
use SarrSelectReg\Plants\SpeciesShare;
use SarrSelectReg\Plants\Variety;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * Browse by classification (D194): the counts at each level of the
 * hierarchy (class > species > variety > traits, D193), that every count
 * agrees with the Plants list it links to, the page and its menu link, the
 * Plants list's variety filter, and the classification line on a plant's page.
 *
 * Nine plants, all entered directly by $grower:
 *
 *   Alpha    Pure Species    Purpurea var. Venosa 100                 shows Anthocyanin-free
 *   Beta     Pure Species    Purpurea var. Montana 50, var. Venosa 50 Veinless Het.
 *   Gamma    Pure Species    Purpurea 100 (no variety)
 *   Delta    Pure Species    Leucophylla 100
 *   Epsilon  Two-species hybrid  Flava 50, Leucophylla 50                 shows Lidless
 *   Zeta     Two-species hybrid  Leucophylla 60, Flava 40
 *   Eta      Complex Hybrid  Flava 25, Purpurea var. Venosa 50
 *   Theta    nothing recorded
 *   Iota     Pure Species    Flava 100, removed: counted nowhere
 */
final class ClassificationTest extends ControllerTestCase
{
    private Plant $alpha;
    private Plant $beta;
    private Plant $gamma;
    private Plant $epsilon;
    private Plant $eta;
    private Plant $theta;

    public function setUp(): void
    {
        parent::setUp();
        $venosa = ['Purpurea', 'Venosa'];
        $this->alpha = $this->plant('Alpha', 'pure_species', [[$venosa, '100']], ['Anthocyanin-free' => 'shows']);
        $this->beta = $this->plant('Beta', 'pure_species', [[$venosa, '50'], [['Purpurea', 'Montana'], '50']], ['Veinless' => 'carrier']);
        $this->gamma = $this->plant('Gamma', 'pure_species', [[['Purpurea'], '100']], []);
        $this->plant('Delta', 'pure_species', [[['Leucophylla'], '100']], []);
        $this->epsilon = $this->plant('Epsilon', 'simple_hybrid', [[['Flava'], '50'], [['Leucophylla'], '50']], ['Lidless' => 'shows']);
        $this->plant('Zeta', 'simple_hybrid', [[['Leucophylla'], '60'], [['Flava'], '40']], []);
        $this->eta = $this->plant('Eta', 'complex_hybrid', [[['Flava'], '25'], [$venosa, '50']], []);
        $this->theta = $this->plant('Theta', '', [], []);
        $iota = $this->plant('Iota', 'pure_species', [[['Flava'], '100']], ['Lidless' => 'shows']);
        $this->db->run(
            "UPDATE plants SET deleted_at = '2026-12-01 00:00:00', deleted_by = ?, delete_reason = 'entered twice' WHERE id = ?",
            [$this->grower->id, $iota->id]
        );
    }

    // ---- The counts ----------------------------------------------------------------

    public function testEachLevelIsCountedWithRemovedPlantsLeftOut(): void
    {
        $tree = $this->app()->classificationReader()->tree();

        $this->assertSame(['All plants', 8], [$tree->label, $tree->count]);
        $this->assertSame(
            ['Pure Species' => 4, 'Two-species hybrid' => 2, 'Complex Hybrid' => 1, 'Class not recorded' => 1],
            self::counts($tree->children)
        );
        $this->assertSame(['Anthocyanin-free' => 1, 'Lidless' => 1, 'Veinless' => 1], self::counts($tree->traits), 'Iota is removed.');

        [$pure, $primary, $complex, $none] = $tree->children;
        // A species in the order of the species list; only those with plants.
        $this->assertSame(['Leucophylla' => 1, 'Purpurea' => 3], self::counts($pure->children));
        $purpurea = $pure->children[1];
        // Beta is under both its varieties; Gamma has none recorded.
        $this->assertSame(['var. Montana' => 1, 'var. Venosa' => 2, 'No variety recorded' => 1], self::counts($purpurea->children));
        $this->assertSame(['Anthocyanin-free' => 1, 'Veinless' => 1], self::counts($purpurea->traits));
        $this->assertSame(['Veinless' => 1], self::counts($purpurea->children[0]->traits));
        // Leucophylla has no varieties to record, so no "No variety recorded" line under it.
        $this->assertSame([], $pure->children[0]->children);

        // A Two-species hybrid by its two species, either direction; and by each species in it.
        $this->assertSame(['Flava × Leucophylla' => 2], self::counts($primary->pairs));
        $this->assertSame(['Flava' => 2, 'Leucophylla' => 2], self::counts($primary->children));
        $this->assertSame(['Lidless' => 1], self::counts($primary->traits));

        $this->assertSame(['Flava' => 1, 'Purpurea' => 1], self::counts($complex->children));
        $this->assertSame(['var. Venosa' => 1], self::counts($complex->children[1]->children));
        // "No variety recorded" is said under Pure Species only: under a hybrid it repeats the count (D197).
        $this->assertSame([], $complex->children[0]->children, 'Eta\'s Flava has no variety, and no line says so.');
        $this->assertSame([], $primary->children[0]->children);
        $this->assertSame([], $complex->pairs, 'Pairs are for Two-species hybrids only.');

        $this->assertSame(null, $none->query, 'The list has no filter for "no class".');
        $this->assertSame([], $none->children);
    }

    public function testNoVarietyRecordedLeavesOutAPlantWithAVarietyOnOneOfItsShares(): void
    {
        // Half var. Venosa, the other half not known.
        $this->plant('Kappa', 'pure_species', [[['Purpurea', 'Venosa'], '50'], [['Purpurea'], '50']], []);

        $purpurea = $this->app()->classificationReader()->tree()->children[0]->children[1];

        $this->assertSame(['var. Montana' => 1, 'var. Venosa' => 3, 'No variety recorded' => 1], self::counts($purpurea->children), 'Still Gamma only.');
    }

    public function testEveryLinkedCountIsTheNumberThePlantsListShows(): void
    {
        $search = $this->app()->plantSearch();
        $checked = 0;
        $walk = function (ClassificationBranch $branch) use (&$walk, $search, &$checked): void {
            if ($branch->query !== null) {
                $listed = $search->plantsListed($search->filterFrom($branch->query))['pagination']->total;
                $this->assertSame($branch->count, $listed, $branch->label . ' ' . http_build_query($branch->query));
                $checked++;
            }
            foreach ([...$branch->children, ...$branch->traits, ...$branch->pairs] as $child) {
                $walk($child);
            }
        };
        $walk($this->app()->classificationReader()->tree());

        $this->assertTrue($checked > 20, "$checked links checked.");
    }

    public function testAnEmptyRegistryHasOnlyTheRoot(): void
    {
        $this->db->run("UPDATE plants SET deleted_at = '2026-12-01 00:00:00', deleted_by = ?, delete_reason = 'test'", [$this->grower->id]);
        $tree = $this->app()->classificationReader()->tree();

        $this->assertSame(0, $tree->count);
        $this->assertSame([], $tree->children);
        $this->assertSame([], $tree->traits);
        $this->assertTrue(str_contains($this->page(), 'No plants are recorded yet.'));
    }

    // ---- The page ---------------------------------------------------------------------

    public function testThePageLinksEachCountToThePlantsList(): void
    {
        $body = $this->page();
        $purpurea = $this->species('Purpurea');
        $venosa = $this->variety('Purpurea', 'Venosa');

        $this->assertTrue(str_contains($body, '<h1>Browse by classification</h1>'));
        $this->assertTrue(str_contains($body, '<a href="/plants">Plants</a>'), 'The breadcrumb.');
        $this->assertTrue(str_contains(
            $body,
            '<a class="classification__name" href="/plants?class=pure_species">Pure Species</a> <span class="classification__count">4</span>'
        ));
        $this->assertTrue(str_contains(
            $body,
            '<a class="classification__name" href="/plants?class=pure_species&amp;species=' . $purpurea . '&amp;variety=' . $venosa . '">var. Venosa</a>'
            . ' <span class="classification__count">2</span>'
        ));
        $this->assertTrue(str_contains($body, '<span class="classification__name">No variety recorded</span> <span class="classification__count">1</span>'));
        $this->assertTrue(str_contains($body, '<a class="classification__name" href="/plants?class=simple_hybrid&amp;species=' . $this->species('Flava')
            . '&amp;with=' . $this->species('Leucophylla') . '">Flava × Leucophylla</a> <span class="classification__count">2</span>'));
        $this->assertTrue(str_contains($body, '<h3>By species</h3>'));
        $this->assertTrue(str_contains($body, '<h3>By species in the makeup</h3>'));
        $this->assertTrue(str_contains($body, '<h3>By their two species</h3>'));
        $this->assertTrue(str_contains(
            $body,
            '<a class="classification__name" href="/plants?trait=' . $this->trait('Lidless') . '">Lidless</a>'
        ));
        // Counts have a thousands separator (Text::number()).
        $this->assertTrue(str_contains($body, '<span class="classification__count">8</span>'));
    }

    public function testThePageIsKeptShort(): void
    {
        $body = $this->page();
        $purpurea = $this->species('Purpurea');
        $af = $this->trait('Anthocyanin-free');

        // What is under a species is folded, closed, under its name and count (D197). The link stays
        // outside the summary: a link inside a summary is a control inside a control.
        $this->assertTrue(str_contains(
            $body,
            '<li><a class="classification__name" href="/plants?class=pure_species&amp;species=' . $purpurea . '">Purpurea</a>'
            . ' <span class="classification__count">3</span><details class="classification__fold">'
            . '<summary>Varieties and traits<span class="visually-hidden"> of Purpurea</span></summary>'
        ));
        $this->assertSame(0, preg_match('#<summary>[^/]*<a #', $body));
        $this->assertTrue(str_contains($body, '<summary>Varieties<span class="visually-hidden"> of Purpurea</span></summary>'), 'Eta\'s Purpurea: a variety, no trait.');
        $this->assertTrue(str_contains($body, '<summary>Traits<span class="visually-hidden"> of Flava</span></summary>'), 'Epsilon\'s Flava: a trait, no variety.');
        $this->assertSame(0, substr_count($body, '<details class="classification__fold" open'));
        // Leucophylla under Pure Species has nothing under it: no fold.
        $this->assertTrue(str_contains(
            $body,
            '<li><a class="classification__name" href="/plants?class=pure_species&amp;species=' . $this->species('Leucophylla') . '">Leucophylla</a>'
            . ' <span class="classification__count">1</span></li>'
        ));
        // The class cards stay open, with links to them at the top.
        foreach (['pure_species' => 'Pure Species', 'simple_hybrid' => 'Two-species hybrid', 'complex_hybrid' => 'Complex Hybrid', 'none' => 'Class not recorded'] as $id => $label) {
            $this->assertTrue(str_contains($body, '<li><a href="#class-' . $id . '">' . $label . '</a></li>'), $label);
            $this->assertTrue(str_contains($body, '<section class="card classification" id="class-' . $id . '">'), $label);
        }
        $this->assertTrue(str_contains($body, 'class="classification__list classification__list--top classification__list--species"'));
        $this->assertTrue(str_contains($body, 'class="classification__list classification__list--top classification__list--pairs"'));

        // Traits by their short names, the full name as the title and for a screen reader.
        $this->assertTrue(str_contains(
            $body,
            '<a class="classification__name" href="/plants?trait=' . $af . '" title="Anthocyanin-free">'
            . '<span aria-hidden="true">AF</span><span class="visually-hidden">Anthocyanin-free</span></a> <span class="classification__count">1</span>'
        ));
        $this->assertFalse(str_contains($body, '>Anthocyanin-free</a>'));
        // Explained once at the top, for the traits on record only.
        $key = $this->between($body, '<p class="trait-key">', '</p>');
        $this->assertSame('Traits are written short: AF Anthocyanin-free · Lidless · VL Veinless', self::words($key));
        $this->assertTrue(strpos($body, '<p class="trait-key">') < strpos($body, '<section class="card classification">'));
    }

    public function testTheMenuLinksToThePageAndMarksOnlyIt(): void
    {
        $body = $this->page();
        $this->assertTrue((bool) preg_match('#<a href="/classification"\s+class="main-nav__link is-current"\s+aria-current="page">Classification</a>#', $body));
        $this->assertTrue((bool) preg_match('#<a href="/plants"\s+class="main-nav__link"\s+>Plants</a>#', $body), 'Plants is not marked as well.');

        // On every page, for visitors too.
        $this->assertTrue(str_contains($this->send('GET', '/')->body(), 'href="/classification"'));
    }

    // ---- The Plants list's variety filter --------------------------------------------------

    public function testTheVarietyFilterFollowsTheSpeciesAndNarrowsTheList(): void
    {
        $purpurea = $this->species('Purpurea');
        $venosa = $this->variety('Purpurea', 'Venosa');

        $body = $this->list([]);
        $this->assertTrue(str_contains($body, '<span class="plant-filters__variety" data-hide-when-empty>'));
        $this->assertTrue(str_contains($body, '<select name="variety" id="plants-variety" data-depends-on="plants-species">'));
        $this->assertTrue(str_contains($body, '<label class="visually-hidden" for="plants-variety">Variety of that species</label>'));
        // Every variety, each marked with its species, so the dropdown can show only that species' (dependent-select.js).
        $this->assertSame(25 + 1, substr_count($this->between($body, 'id="plants-variety"', '</select>'), '<option'), 'The 25 varieties and "Any variety".');
        $this->assertTrue((bool) preg_match('#<option value="' . $venosa . '" data-parent="' . $purpurea . '" data-short-label="Venosa">\s*Venosa \(Purpurea\)\s*</option>#', $body));
        // Species and variety stand in the species' column of the second line.
        $this->assertTrue(str_contains($this->between($body, '<div class="plant-filters__species">', '<label class="visually-hidden" for="plants-trait">'), 'id="plants-variety"'));

        // Chosen: the list narrows to it, and the form keeps it.
        $chosen = $this->list(['species' => $purpurea, 'variety' => $venosa]);
        $this->assertTrue((bool) preg_match('#<option value="' . $venosa . '" data-parent="' . $purpurea . '" data-short-label="Venosa" selected>#', $chosen));
        $this->assertTrue(str_contains($chosen, '3 plants match: with Purpurea var. Venosa in their makeup.'));
        $form = $this->between($chosen, 'class="plant-filters"', '</form>');
        $this->assertSame(1, substr_count($form, 'name="variety"'), 'The variety is the dropdown, no longer a hidden value as well.');

        $filter = $this->app()->plantSearch()->filterFrom(['species' => $purpurea, 'variety' => $venosa]);
        $names = array_map(static fn (Plant $plant): ?string => $plant->name, $this->app()->plantSearch()->plantsListed($filter)['rows']);
        $this->assertSame(['Eta', 'Beta', 'Alpha'], $names);
    }

    // ---- The line on a plant's page ---------------------------------------------------------

    public function testAPlantPageShowsItsPlaceInTheClassification(): void
    {
        $purpurea = $this->species('Purpurea');
        $venosa = $this->variety('Purpurea', 'Venosa');

        $line = $this->line($this->alpha);
        $this->assertTrue(str_contains($line, '<span class="visually-hidden">Classification:</span>'));
        $this->assertTrue(str_contains($line, '<a href="/plants?class=pure_species"><span class="class-pill">Pure Species</span></a>'));
        $this->assertTrue(str_contains($line, '<a href="/plants?class=pure_species&amp;species=' . $purpurea . '">Purpurea</a>'));
        $this->assertTrue(str_contains($line, '<a href="/plants?class=pure_species&amp;species=' . $purpurea . '&amp;variety=' . $venosa . '">var. Venosa</a>'));
        $this->assertSame(2, substr_count($line, '›'));
        $this->assertSame('Pure Species › Purpurea › var. Venosa', self::words($line));

        // An intergrade names both, in the variety list's order.
        $this->assertSame('Pure Species › Purpurea › var. Montana, var. Venosa', self::words($this->line($this->beta)));
        $this->assertSame('Pure Species › Purpurea', self::words($this->line($this->gamma)));
        $this->assertSame('Two-species hybrid › Flava × Leucophylla', self::words($this->line($this->epsilon)));
        $this->assertSame('Complex Hybrid', self::words($this->line($this->eta)));
        $this->assertFalse(str_contains($this->send('GET', $this->theta->path())->body(), 'class="classification-line"'), 'No class, no line.');
    }

    public function testTheLineIsWorkedOutFromTheMakeupAlone(): void
    {
        $flava = new Species(1, 'Flava', true, 'flava');
        $leuco = new Species(2, 'Leucophylla', true, 'leucophylla');
        $purpurea = new Species(3, 'Purpurea', true, 'purpurea');
        $venosa = new Variety(9, 3, 'Venosa', true, 'purpurea_venosa');

        $this->assertSame([], ClassificationLine::of(new PlantMakeup(null, [new SpeciesShare($flava, 100)])));
        $this->assertSame(
            [[['label' => 'Pure Species', 'query' => ['class' => 'pure_species']]]],
            ClassificationLine::of(new PlantMakeup(HybridClass::PureSpecies, [])),
            'A class with no shares.'
        );
        $this->assertSame(
            [
                [['label' => 'Pure Species', 'query' => ['class' => 'pure_species']]],
                [['label' => 'Purpurea', 'query' => ['class' => 'pure_species', 'species' => '3']]],
                [['label' => 'var. Venosa', 'query' => ['class' => 'pure_species', 'species' => '3', 'variety' => '9']]],
            ],
            ClassificationLine::of(new PlantMakeup(HybridClass::PureSpecies, [new SpeciesShare($purpurea, 100, $venosa)]))
        );
        // Shares that do not fit the class stop the line at the class.
        $this->assertSame(1, count(ClassificationLine::of(new PlantMakeup(HybridClass::PureSpecies, [new SpeciesShare($flava, 50), new SpeciesShare($leuco, 50)]))));
        $this->assertSame(1, count(ClassificationLine::of(new PlantMakeup(HybridClass::SimpleHybrid, [new SpeciesShare($flava, 100)]))));
    }

    // ---- Helpers ----------------------------------------------------------------------

    /**
     * @param list<array{0: array{0: string, 1?: string}, 1: string}> $shares [[species, variety?], percent]
     * @param array<string, string>                                  $traits trait name => state
     */
    private function plant(string $name, string $class, array $shares, array $traits): Plant
    {
        $rows = [];
        foreach ($shares as [$what, $percent]) {
            $rows[] = [
                'species' => $this->species($what[0]),
                'variety' => isset($what[1]) ? $this->variety($what[0], $what[1]) : '',
                'percent' => $percent,
            ];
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

    /**
     * Each branch's label => its count, in order.
     *
     * @param list<ClassificationBranch> $branches
     * @return array<string, int>
     */
    private static function counts(array $branches): array
    {
        $counts = [];
        foreach ($branches as $branch) {
            $counts[$branch->label] = $branch->count;
        }

        return $counts;
    }

    private function page(): string
    {
        $response = $this->send('GET', '/classification');
        $this->assertSame(200, $response->status());

        return $response->body();
    }

    /** @param array<string, string> $values */
    private function list(array $values): string
    {
        $response = $this->send('GET', '/plants', null, [], $values);
        $this->assertSame(200, $response->status());

        return $response->body();
    }

    /** The classification line of a plant's page. */
    private function line(Plant $plant): string
    {
        $body = $this->send('GET', $plant->path())->body();

        return $this->between($body, '<p class="classification-line">', '</p>');
    }

    /** The words of a line, as read: "Pure Species › Purpurea". */
    private static function words(string $html): string
    {
        $text = str_replace('Classification:', '', strip_tags($html));

        return trim((string) preg_replace(['/\s+/u', '/ ,/'], [' ', ','], $text));
    }

    private function between(string $text, string $from, string $to): string
    {
        $start = strpos($text, $from);
        $this->assertTrue($start !== false, "Missing: $from");
        $rest = substr($text, (int) $start);

        return substr($rest, 0, (int) strpos($rest, $to));
    }

    private function species(string $name): string
    {
        return $this->itemId(OptionList::SPECIES, $name);
    }

    private function trait(string $name): string
    {
        return $this->itemId(OptionList::TRAITS, $name);
    }

    /** A variety's id, found under its species ("Cuprea" is a variety of two). */
    private function variety(string $species, string $name): string
    {
        return (string) $this->db->fetchValue(
            'SELECT v.id FROM option_items v JOIN option_lists l ON l.id = v.list_id
             WHERE l.system_key = ? AND v.label = ? AND v.parent_item_id = ?',
            [OptionList::VARIETIES, $name, $this->species($species)]
        );
    }

    private function itemId(string $listKey, string $label): string
    {
        return (string) $this->db->fetchValue(
            'SELECT i.id FROM option_items i JOIN option_lists l ON l.id = i.list_id WHERE l.system_key = ? AND i.label = ?',
            [$listKey, $label]
        );
    }
}
