<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Crosses;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Crosses\CrossSearch;
use SarrSelectReg\Crosses\DirectionalCrossRepository;
use SarrSelectReg\Crosses\DirectionalCrossService;
use SarrSelectReg\Crosses\ReciprocalLinkService;
use SarrSelectReg\Crosses\GrowoutRepository;
use SarrSelectReg\Crosses\GrowoutService;
use SarrSelectReg\Crosses\SeedCrossRepository;
use SarrSelectReg\Crosses\SeedCrossService;
use SarrSelectReg\Cultivars\CultivarRepository;
use SarrSelectReg\Plants\PlantRepository;
use SarrSelectReg\Tests\Fields\FieldsTestCase;

/**
 * The /crosses search box: record IDs and parent names.
 */
final class CrossSearchTest extends FieldsTestCase
{
    private CrossSearch $search;

    public function setUp(): void
    {
        parent::setUp();
        $changeLog = new ChangeLog($this->db);
        $crossRepo = new DirectionalCrossRepository($this->db);
        $seedRepo = new SeedCrossRepository($this->db);
        $growoutRepo = new GrowoutRepository($this->db);
        $crosses = new DirectionalCrossService($this->db, $crossRepo, new ReciprocalLinkService($this->db, $crossRepo, $changeLog), $this->values, $changeLog);
        $seedCrosses = new SeedCrossService($this->db, $seedRepo, $growoutRepo, $this->values, $changeLog);
        $growouts = new GrowoutService($this->db, $growoutRepo, $seedRepo, new PlantRepository($this->db), $this->values, $changeLog);

        // DC-1 flava × purpurea (2 seed crosses, 1 growout), DC-2 its reciprocal, DC-3 leucophylla × (50% done).
        $flava = $crosses->create($this->grower, ['pod_parent' => 'S. flava', 'pollen_parent' => 'S. purpurea'], []);
        $crosses->create($this->grower, ['pod_parent' => 'S. purpurea', 'pollen_parent' => 'S. flava'], []);
        $crosses->create($this->grower, ['pod_parent' => 'S. leucophylla', 'pollen_parent' => '50% hybrid_x'], []);
        $seedInput = ['made_by' => SeedCrossService::MADE_BY_MEMBER, 'cross_date' => ['year' => '2025']];
        $seedCross = $seedCrosses->create($this->grower, $flava, $seedInput, []);
        $seedCrosses->create($this->grower, $flava, $seedInput, []);
        $growouts->create($this->grower, $seedCross, ['grower' => GrowoutService::GROWER_MEMBER, 'sown_date' => ['year' => '2026']], []);

        $this->search = new CrossSearch($crossRepo, $seedRepo, $growoutRepo, new PlantRepository($this->db), new CultivarRepository($this->db));
    }

    public function testRecognisesRecordIdsWrittenLoosely(): void
    {
        $this->assertSame('DC-000004', CrossSearch::codeIn('DC-4'));
        $this->assertSame('SC-000012', CrossSearch::codeIn(' sc 12 '));
        $this->assertSame('GO-000003', CrossSearch::codeIn('go000003'));
        // A pasted line break is white space like any other: the ID is still found.
        $this->assertSame('GO-000003', CrossSearch::codeIn("go-3\n"));
        $this->assertSame(null, CrossSearch::codeIn('DC-0'));
        $this->assertSame(null, CrossSearch::codeIn('flava'));
        $this->assertSame('SARR-000001', CrossSearch::codeIn('sarr 1'));
        $this->assertSame(null, CrossSearch::codeIn('SAR-1'));
    }

    public function testAnExistingIdLeadsToItsRecord(): void
    {
        $this->assertSame('/crosses/DC-000002', $this->search->recordPath('DC-000002'));
        $this->assertSame('/seed-crosses/SC-000001', $this->search->recordPath('SC-000001'));
        $this->assertSame('/growouts/GO-000001', $this->search->recordPath('GO-000001'));
        $this->assertSame(null, $this->search->recordPath('GO-000009'));
        $this->assertSame(null, $this->search->recordPath('SARR-000001'), 'No plants exist yet.');
    }

    public function testParentNamesMatchIgnoringCaseSpacesAndX(): void
    {
        $this->assertSame(['DC-000002', 'DC-000001'], $this->codes($this->named('FLAVA')));
        $this->assertSame(['DC-000001'], $this->codes($this->named('s.  flava x s. purp')));
        $this->assertSame(['DC-000001'], $this->codes($this->named('FLAVA x')));
        $this->assertSame(['DC-000002'], $this->codes($this->named('x S. flava')));
        $this->assertSame(3, count($this->named('')));
        $this->assertSame([], $this->named('nepenthes'));
    }

    public function testPodAndPollenCanBeNamedShortly(): void
    {
        // Stored as "s. flava × s. purpurea": each half is looked for in its own parent,
        // and the direction counts (DC-2 is purpurea × flava).
        $this->assertSame(['DC-000001'], $this->codes($this->named('flava x purpurea')));
        $this->assertSame(['DC-000001'], $this->codes($this->named('FLAVA × purp')));
        $this->assertSame(['DC-000002'], $this->codes($this->named('purpurea x flava')));
        $this->assertSame([], $this->named('flava x leucophylla'));
    }

    public function testLikeWildcardsInTheTextMatchOnlyThemselves(): void
    {
        $this->assertSame(['DC-000003'], $this->codes($this->named('50%')));
        $this->assertSame(['DC-000003'], $this->codes($this->named('hybrid_')));
        $this->assertSame([], $this->named('%zzz'));
    }

    public function testOverviewCountsSeedCrossesAndGrowouts(): void
    {
        $rows = $this->named('');
        $flava = $rows[2]; // newest first, so DC-1 is last

        $this->assertSame('DC-000001', $flava['cross']->code());
        $this->assertSame(2, $flava['seed_crosses']);
        $this->assertSame(1, $flava['growouts']);
        $this->assertSame(0, $rows[0]['seed_crosses']);
    }

    public function testTheListComesAPageAtATimeNewestFirst(): void
    {
        $first = $this->search->crossesNamed('', 1, 2);
        $this->assertSame(['DC-000003', 'DC-000002'], $this->codes($first['rows']));
        $this->assertSame(3, $first['pagination']->total);
        $this->assertSame(2, $first['pagination']->pageCount);

        $this->assertSame(['DC-000001'], $this->codes($this->search->crossesNamed('', 2, 2)['rows']));
        // A page past the end shows the last page.
        $late = $this->search->crossesNamed('', 9, 2);
        $this->assertSame(2, $late['pagination']->page);
        $this->assertSame(['DC-000001'], $this->codes($late['rows']));
    }

    public function testASearchIsCountedAndPagedOnItsOwn(): void
    {
        $found = $this->search->crossesNamed('flava', 2, 1);

        $this->assertSame(2, $found['pagination']->total, 'Only the matching crosses are counted.');
        $this->assertSame(['DC-000001'], $this->codes($found['rows']));
        $this->assertSame(0, $this->search->crossesNamed('nepenthes')['pagination']->total);
    }

    // ---- Partial IDs (D171) ------------------------------------------------------

    public function testDigitsAloneAreASearchNotARecordId(): void
    {
        $this->assertSame(null, CrossSearch::codeIn('17'));
        $this->assertSame(null, CrossSearch::codeIn('001'));
        $this->assertSame('DC-000017', CrossSearch::codeIn('dc17'));
    }

    public function testDigitsListTheCrossesWhoseIdContainsThem(): void
    {
        $this->assertSame(['DC-000001'], $this->codes($this->named('1')));
        $this->assertSame(['DC-000003'], $this->codes($this->named('003')));
        // Every code holds "0000": newest first, as the plain list.
        $this->assertSame(['DC-000003', 'DC-000002', 'DC-000001'], $this->codes($this->named('0000')));
        $this->assertSame([], $this->named('9'));
        $this->assertSame(1, $this->search->crossesNamed('2')['pagination']->total);
    }

    public function testTheCrossTheDigitsNumberComesFirst(): void
    {
        $this->crossNumbered(1012);

        // Newest first would put DC-001012 first; the exact number goes before it.
        $this->assertSame(['DC-000001', 'DC-001012'], $this->codes($this->named('1')));
        $this->assertSame(['DC-001012'], $this->codes($this->named('101')));
    }

    public function testSeedCrossesAndGrowoutsAreFoundByTheirIdToo(): void
    {
        $found = $this->search->idMatchesOf('1');
        $this->assertSame(['SC-000001'], array_map(static fn ($match): string => $match->code, $found['seed_crosses']));
        $this->assertSame(['GO-000001'], array_map(static fn ($match): string => $match->code, $found['growouts']));
        // Labelled with the parents of their Directional Cross, which every visitor may read.
        $this->assertSame('S. flava × S. purpurea', $found['growouts'][0]->label);
        $this->assertSame('/seed-crosses/SC-000001', $found['seed_crosses'][0]->path);
        $this->assertFalse($found['more_seed_crosses']);

        $this->assertSame(['SC-000002', 'SC-000001'], array_map(static fn ($match): string => $match->code, $this->search->idMatchesOf('0000')['seed_crosses']));
        $this->assertTrue($this->search->idMatchesOf('0000', 1)['more_seed_crosses'], 'Two found, one shown.');
    }

    public function testAPrefixKeepsTheSearchToItsKindOfRecord(): void
    {
        $this->assertSame([], $this->search->idMatchesOf('DC-1')['seed_crosses']);
        $this->assertSame([], $this->search->idMatchesOf('SC-1')['growouts']);
        $this->assertSame(['SC-000001'], array_map(static fn ($match): string => $match->code, $this->search->idMatchesOf('sc 1')['seed_crosses']));
        $this->assertSame([], $this->named('SC-1'), 'A Seed Cross ID lists no Directional Crosses.');
        $this->assertSame(['DC-000002'], $this->codes($this->named('dc-2')));
        $this->assertSame([], $this->search->idMatchesOf('flava')['seed_crosses']);
    }

    /** A cross with no Seed Crosses, renumbered so its code holds other crosses' digits. */
    private function crossNumbered(int $id): void
    {
        $repository = new DirectionalCrossRepository($this->db);
        $crossId = $repository->create([
            'pod_parent' => 'S. minor', 'pollen_parent' => 'S. rubra',
            'pod_parent_key' => 's. minor', 'pollen_parent_key' => 's. rubra', 'is_self' => 0,
        ], $this->grower->id);
        $this->db->run('UPDATE directional_crosses SET id = ? WHERE id = ?', [$id, $crossId]);
    }

    /**
     * Every cross matching the text (the sample data fits on one page).
     *
     * @return list<array{cross: \SarrSelectReg\Crosses\DirectionalCross, seed_crosses: int, growouts: int}>
     */
    private function named(string $query): array
    {
        return $this->search->crossesNamed($query)['rows'];
    }

    /**
     * @param list<array{cross: \SarrSelectReg\Crosses\DirectionalCross}> $rows
     * @return list<string>
     */
    private function codes(array $rows): array
    {
        return array_map(static fn (array $row): string => $row['cross']->code(), $rows);
    }
}
