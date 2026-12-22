<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Plants;

use PDO;
use PDOStatement;
use ReflectionProperty;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\Text;
use SarrSelectReg\Crosses\GrowoutService;
use SarrSelectReg\Crosses\SeedCrossService;
use SarrSelectReg\Plants\PedigreeEntry;
use SarrSelectReg\Plants\PedigreeReader;
use SarrSelectReg\Plants\PedigreeState;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;
use SarrSelectReg\Users\User;

/** The Pedigree page of a plant (D236), and the reader behind it. */
final class PedigreeTest extends ControllerTestCase
{
    // ---- What is read

    public function testAPlantFromAGrowoutHasTheParentsOfItsCross(): void
    {
        $mother = $this->plant('Flava Example');
        $this->app()->parentLinkService()->setCrossParent($this->grower, $this->cross->id, 'pod', $mother->code());
        $plant = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Big Red'], []);

        $this->assertSame([
            "Pod parent: S. flava = {$mother->code()}",
            'Pollen parent: S. purpurea NameOnly',
        ], $this->lines($plant));
    }

    public function testAPlantEnteredDirectlyHasItsOwnParentsAndTheirs(): void
    {
        $grandmother = $this->plant('Grandmother');
        $father = $this->plant('Father', $grandmother, 'Goldie');
        $plant = $this->plant('Child', 'Leuco. from an old collection', $father);

        $this->assertSame([
            'Pod parent: Leuco. from an old collection NameOnly',
            "Pollen parent: Father = {$father->code()}",
            "- Pod parent: Grandmother = {$grandmother->code()}",
            '- Pollen parent: Goldie NameOnly',
        ], $this->lines($plant));
    }

    public function testASelfedPlantHasOneParent(): void
    {
        $parent = $this->plant('Example Moorei');
        $plant = $this->selfOf($parent);

        $this->assertSame(["Selfed: Example Moorei = {$parent->code()}"], $this->lines($plant));
    }

    public function testNamesThatStandForNoPlantAreInPlainWords(): void
    {
        $this->assertSame(['Pod parent: Unknown NoOnePlant', 'Pollen parent: Open pollinated NoOnePlant'], $this->lines($this->plant('Child', '?', 'OP')));
    }

    public function testAnAncestorOnBothSidesIsWrittenOutOnce(): void
    {
        $shared = $this->plant('Shared', 'Alpha', 'Beta');
        $plant = $this->plant('Child', $this->plant('Mother', $shared, 'Gamma'), $this->plant('Father', 'Delta', $shared));

        $this->assertSame([
            'Pod parent: Mother = SARR-000002',
            '- Pod parent: Shared = SARR-000001',
            '-- Pod parent: Alpha NameOnly',
            '-- Pollen parent: Beta NameOnly',
            '- Pollen parent: Gamma NameOnly',
            'Pollen parent: Father = SARR-000003',
            '- Pod parent: Delta NameOnly',
            '- Pollen parent: Shared ShownAbove',
        ], $this->lines($plant));
        $page = $this->page($plant);
        $this->assertTrue(str_contains($page, '<li id="SARR-000001">') && str_contains($page, '<a href="#SARR-000001">shown above</a>'));
    }

    /** Written out where it is further back, its own ancestors could fall outside the page. */
    public function testItIsWrittenOutWhereItIsTheClosestAncestor(): void
    {
        $shared = $this->plant('Shared', 'Alpha', 'Beta');
        $plant = $this->plant('Child', $this->plant('Mother', $this->plant('Grandmother', $shared, 'OP'), 'OP'), $shared);

        $lines = $this->lines($plant);
        $this->assertTrue(in_array('-- Pod parent: Shared ShownBelow', $lines, true));
        $this->assertSame(['Pollen parent: Shared = SARR-000001', '- Pod parent: Alpha NameOnly', '- Pollen parent: Beta NameOnly'], array_slice($lines, -3));
    }

    public function testARemovedAncestorGivesItsTypedNameAndNothingBehindIt(): void
    {
        $mother = $this->plant('Mother', 'Secret Alpha', 'Secret Beta');
        $plant = $this->plant('Child', $mother, 'Goldie');
        $this->db->run('UPDATE plants SET name = ? WHERE id = ?', ['Later Name', $mother->id]);
        $this->app()->plantRemovalService()->remove($this->moderator, $mother->id, 'Made by mistake');

        $this->assertSame(['Pod parent: Mother Removed', 'Pollen parent: Goldie NameOnly'], $this->lines($plant));
        foreach ([null, $this->moderator] as $viewer) {
            $page = $this->page($plant, $viewer);
            $this->assertTrue(str_contains($page, 'record removed'));
            foreach (['Secret', 'Later Name', $mother->code()] as $hidden) {
                $this->assertFalse(str_contains($page, $hidden), $hidden);
            }
        }
    }

    public function testAMergedAncestorLeadsToTheRecordThatWasKept(): void
    {
        $kept = $this->plant('Kept', 'Alpha', 'Beta');
        [$first, $second] = [$this->plant('Entered twice'), $this->plant('Entered three times')];
        $plant = $this->plant('Child', $first, 'Goldie');
        // Merged into a record that was itself merged later.
        $this->app()->plantRemovalService()->merge($this->moderator, $first->id, $second->code(), 'The same plant');
        $this->app()->plantRemovalService()->merge($this->moderator, $second->id, $kept->code(), 'The same plant');

        $this->assertSame([
            "Pod parent: Entered twice = {$kept->code()}",
            '- Pod parent: Alpha NameOnly',
            '- Pollen parent: Beta NameOnly',
            'Pollen parent: Goldie NameOnly',
        ], $this->lines($plant));
    }

    /** Linking refuses a circle; one made in the database must not hang the page. */
    public function testAForcedCircleEnds(): void
    {
        $mother = $this->plant('Mother', 'Alpha', 'Beta');
        $plant = $this->plant('Child', $mother, 'Goldie');
        $this->db->run('UPDATE plants SET pod_parent_plant_id = ? WHERE id = ?', [$plant->id, $mother->id]);

        $this->assertSame([
            "Pod parent: Mother = {$mother->code()}",
            '- Pod parent: Alpha ShownAbove',
            '- Pollen parent: Beta NameOnly',
            'Pollen parent: Goldie NameOnly',
        ], $this->lines($plant, 6));
    }

    public function testThreeGenerationsAreReadInThreeQueries(): void
    {
        $generation = array_map(fn (int $number): Plant => $this->plant("Founder $number"), range(1, 16));
        while (count($generation) > 1) {
            $generation = array_map(fn (array $pair): Plant => $this->plant("Child of {$pair[0]->code()}", $pair[0], $pair[1]), array_chunk($generation, 2));
        }

        $queries = $this->queriesDuring(function () use ($generation, &$pedigree): void {
            $pedigree = $this->app()->pedigreeReader()->of($generation[0]);
        });

        $this->assertSame(3, $queries);
        $this->assertSame(14, count($pedigree->ancestors()));
        $this->assertTrue($pedigree->goesFurther());
    }

    public function testTheNumberOfGenerationsInAnAddress(): void
    {
        $this->assertSame([3, 4, 5, 6], array_map([PedigreeReader::class, 'generationsFrom'], ['3', '4', '5', '6']));
        foreach (['', '2', '7', '04', '4.5', 'all', '-3'] as $text) {
            $this->assertSame(3, PedigreeReader::generationsFrom($text), $text);
        }
    }

    // ---- The page

    public function testTheLineOfAnAncestor(): void
    {
        $mother = $this->app()->plantService()->createDirect($this->grower, [
            'name' => 'Leucophylla Example', 'pod_parent' => 'S. alata', 'pollen_parent' => 'S. minor', 'generation' => 'bc1', 'backcross_to' => 'pod',
            'makeup' => ['class' => 'simple_hybrid'],
        ], []);
        $plant = $this->plant('Child', $mother, 'Goldie');
        $this->app()->plantService()->update($this->grower, $mother->id, [
            'name' => 'New <Name>', 'pod_parent' => 'S. alata', 'pollen_parent' => 'S. minor', 'generation' => 'bc1', 'backcross_to' => 'pod',
            'makeup' => ['class' => 'simple_hybrid'], 'keep_old_name' => '1',
            'other_names' => [['name' => 'Tray 4', 'kind' => 'label', 'note' => 'a note']],
        ], []);

        // The typed name leads, the record's present name follows its ID, and the typed name is not repeated as an other name.
        $this->assertTrue(str_contains(self::text($this->page($plant)), 'Pod parent: Leucophylla Example · '
            . $mother->code() . ' (New <Name>) · Two-species hybrid · BC1 to the pod parent · also known as Tray 4 Pod parent: S. alata · no plant record linked'));
        $this->assertFalse(str_contains($this->page($plant), 'New <Name>'), 'Names are escaped.');
    }

    public function testShowMoreGenerationsIsOfferedOnlyWhenThereAreMore(): void
    {
        $plant = $this->plant('Founder');
        foreach (range(1, 8) as $number) {
            $plant = $this->plant("Line $number", $plant, 'OP');
        }
        $path = $plant->path() . '/pedigree';

        $three = $this->page($plant);
        $this->assertTrue(str_contains($three, "href=\"$path?generations=6\">Show more generations</a>"));
        $this->assertTrue(str_contains($three, 'Line 5') && !str_contains($three, 'Line 4'));

        $six = $this->send('GET', $path, null, [], ['generations' => '6'])->body();
        $this->assertTrue(str_contains($six, 'Line 2') && !str_contains($six, 'Line 1<') && !str_contains($six, 'Show more generations'));
        // The furthest ancestor shown leads on to its own page.
        $this->assertTrue(str_contains($six, 'href="/plants/SARR-000003/pedigree"'));

        $this->assertFalse(str_contains($this->page($this->plant('Short', 'Alpha', 'Beta')), 'Show more generations'));
    }

    public function testOnlyThoseWhoMayEditAreLedToTheGaps(): void
    {
        $mother = $this->plant('Mother');
        $plant = $this->plant('Child', $mother, 'Goldie');
        $links = [
            "href=\"{$plant->path()}#origin\">Link its record<span class=\"visually-hidden\"> (Goldie)</span></a>",
            "href=\"{$mother->path()}/edit\">Add them<span class=\"visually-hidden\"> (the parents of {$mother->code()})</span></a>",
        ];

        foreach ([[null, false], [$this->otherGrower, false], [$this->grower, true], [$this->moderator, true]] as [$viewer, $sees]) {
            foreach ($links as $link) {
                $this->assertSame($sees, str_contains($this->page($plant, $viewer), $link), $link);
            }
        }
        // Everything else reads the same for everyone.
        $forEditor = str_replace([' · Link its record (Goldie)', " · Add them (the parents of {$mother->code()})"], '', self::text($this->page($plant, $this->moderator)));
        $this->assertSame(self::text($this->page($plant)), $forEditor);
    }

    public function testAPlantWithNoRecordedParentsSaysSo(): void
    {
        $plant = $this->plant('Founder');

        $this->assertTrue(str_contains($this->page($plant), 'The parents of this plant are not recorded.'));
        $this->assertFalse(str_contains($this->page($plant), 'To record them'));
        $this->assertTrue(str_contains($this->page($plant, $this->grower), 'To record them'));
    }

    public function testTheOriginCardLinksToItWhenThereAreParents(): void
    {
        $founder = $this->plant('Founder');
        $child = $this->plant('Child', $founder, 'OP');

        $this->assertTrue(str_contains($this->send('GET', $child->path())->body(), "href=\"{$child->path()}/pedigree\""));
        $this->assertFalse(str_contains($this->send('GET', $founder->path())->body(), '/pedigree"'));
    }

    public function testARemovedOrMergedPlantAnswersAsItsRecordPage(): void
    {
        $plant = $this->plant('Mistake', 'Alpha', 'Beta');
        $this->app()->plantRemovalService()->remove($this->moderator, $plant->id, 'Made by mistake');

        $this->assertRedirect($this->send('GET', $plant->path() . '/pedigree'), $plant->path());
        $this->assertSame(404, $this->send('GET', '/plants/SARR-000099/pedigree')->status());
    }

    // ---- Helpers

    /**
     * A plant entered by $grower. A parent given as a plant is typed by its
     * name and linked; with no parents it is "not from a recorded cross".
     */
    private function plant(string $name, Plant|string|null $pod = null, Plant|string|null $pollen = null): Plant
    {
        $typed = static fn (Plant|string|null $parent): string => $parent instanceof Plant ? (string) $parent->name : (string) $parent;
        $plant = $this->app()->plantService()->createDirect($this->grower, ['name' => $name] + ($pod === null
            ? ['no_cross' => '1']
            : ['pod_parent' => $typed($pod), 'pollen_parent' => $typed($pollen)]), []);
        foreach (['pod' => $pod, 'pollen' => $pollen] as $side => $parent) {
            if ($parent instanceof Plant) {
                $this->app()->parentLinkService()->setPlantParent($this->grower, $plant->id, $side, $parent->code());
            }
        }

        return $this->app()->plantRepository()->find($plant->id) ?? $this->fail('The plant is there.');
    }

    /** A plant picked out of a Growout of the self of that plant. */
    private function selfOf(Plant $parent): Plant
    {
        $cross = $this->app()->directionalCrossService()->create($this->grower, ['pod_parent' => (string) $parent->name, 'is_self' => true], []);
        $this->app()->parentLinkService()->setCrossParent($this->grower, $cross->id, 'pod', $parent->code());
        $seedCross = $this->app()->seedCrossService()->create($this->grower, $cross, [
            'made_by' => SeedCrossService::MADE_BY_MEMBER, 'cross_date' => ['year' => '2025'],
        ], []);
        $growout = $this->app()->growoutService()->create($this->grower, $seedCross, [
            'grower' => GrowoutService::GROWER_MEMBER, 'sown_date' => ['year' => '2026'], 'seeds_sown' => '20', 'germinated' => '10',
        ], []);

        return $this->app()->plantService()->pickOut($this->grower, $growout->id, ['name' => 'Selfed seedling'], []);
    }

    /**
     * The pedigree as lines of text, "- " for each generation further back:
     * "Pod parent: Mother = SARR-000002" when the plant is written out there,
     * else the name and the state.
     *
     * @return list<string>
     */
    private function lines(Plant $plant, int $generations = PedigreeReader::GENERATIONS): array
    {
        return self::linesOf($this->app()->pedigreeReader()->of($plant, $generations)->parents, 0);
    }

    /**
     * @param list<PedigreeEntry> $entries
     * @return list<string>
     */
    private static function linesOf(array $entries, int $depth): array
    {
        $lines = [];
        foreach ($entries as $entry) {
            $lines[] = ltrim(str_repeat('-', $depth) . ' ') . "{$entry->side->label()}: {$entry->name()} "
                . ($entry->state === PedigreeState::Linked ? "= {$entry->plant?->code()}" : $entry->state->name);
            array_push($lines, ...self::linesOf($entry->parents, $depth + 1));
        }

        return $lines;
    }

    /** The main part of the plant's Pedigree page. */
    private function page(Plant $plant, ?User $viewer = null): string
    {
        $response = $this->send('GET', $plant->path() . '/pedigree', $viewer);
        $this->assertSame(200, $response->status());

        return substr($response->body(), (int) strpos($response->body(), '<main'));
    }

    /** The words of a page as a reader sees them, on one line. */
    private static function text(string $html): string
    {
        return Text::oneLine(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5));
    }

    /** How many statements the database runs during $work. */
    private function queriesDuring(callable $work): int
    {
        $counter = new class extends PDOStatement {
            public static int $executed = 0;

            public function execute(?array $params = null): bool
            {
                self::$executed++;

                return parent::execute($params);
            }
        };
        $pdo = new ReflectionProperty(Database::class, 'pdo')->getValue($this->db);
        $pdo->setAttribute(PDO::ATTR_STATEMENT_CLASS, [$counter::class]);
        $work();

        return $counter::$executed;
    }
}
