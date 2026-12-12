<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Plants;

use SarrSelectReg\Crosses\GrowoutService;
use SarrSelectReg\Crosses\SeedCrossService;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * A plant is the offspring of a parent through its cross too (D136): a plant
 * picked out of a Growout of a Directional Cross that has a plant record
 * linked as pod or pollen parent is listed under that parent, in "Used as a
 * parent" and in the Family strip, beside the plants that name the parent on
 * their own record.
 *
 * SARR-1 "Mother clone" and SARR-2 "Father clone" are entered directly and
 * linked as the pod and pollen parent of DC-1. SARR-3 and SARR-4 are picked
 * out of GO-1, a Growout of DC-1. SARR-5 "Direct child" is entered directly
 * with SARR-1 linked as its pod parent on its own record.
 */
final class OffspringThroughCrossTest extends ControllerTestCase
{
    private const MOTHER = 1;
    private const FATHER = 2;
    private const MOTHER_PAGE = '/plants/SARR-000001';

    public function setUp(): void
    {
        parent::setUp();
        $plants = $this->app()->plantService();
        $links = $this->app()->parentLinkService();
        $this->db->run('UPDATE growouts SET germinated = 100 WHERE id = ?', [$this->growout->id]);

        $plants->createDirect($this->grower, ['no_cross' => true, 'name' => 'Mother clone', 'grows_it' => '1'], []);
        $plants->createDirect($this->grower, ['no_cross' => true, 'name' => 'Father clone', 'grows_it' => '1'], []);
        $links->setCrossParent($this->grower, $this->cross->id, 'pod', 'SARR-1');
        $links->setCrossParent($this->grower, $this->cross->id, 'pollen', 'SARR-2');

        $plants->pickOut($this->grower, $this->growout->id, ['name' => 'Seedling A'], []);
        $plants->pickOut($this->grower, $this->growout->id, ['name' => 'Seedling B'], []);
        $child = $plants->createDirect($this->grower, ['pod_parent' => 'Mother clone', 'pollen_parent' => 'S. alata', 'name' => 'Direct child', 'grows_it' => '1'], []);
        $links->setPlantParent($this->grower, $child->id, 'pod', 'SARR-1');
    }

    public function testAPlantFromTheCrossIsOffspringOfThePodParent(): void
    {
        $this->assertSame([3, 4, 5], $this->offspringIds(self::MOTHER), 'Through the cross and by its own link, oldest first.');
        $this->assertSame(3, $this->app()->plantRepository()->countOffspringOf(self::MOTHER));

        $page = $this->send('GET', self::MOTHER_PAGE)->body();
        $this->assertTrue(str_contains($page, '<h2>Used as a parent</h2>'));
        $this->assertTrue(str_contains($page, 'Seedling A') && str_contains($page, 'Seedling B') && str_contains($page, 'Direct child'));
        $this->assertTrue(str_contains($page, '(pod parent, through <a href="/crosses/DC-000001">DC-000001</a>)'), 'It says which cross the plant comes through.');
    }

    public function testAPlantFromTheCrossIsOffspringOfThePollenParent(): void
    {
        $this->assertSame([3, 4], $this->offspringIds(self::FATHER));

        $page = $this->send('GET', '/plants/SARR-000002')->body();
        $this->assertTrue(str_contains($page, 'Seedling A') && !str_contains($page, 'Direct child'));
        $this->assertTrue(str_contains($page, '(pollen parent, through <a href="/crosses/DC-000001">DC-000001</a>)'));
    }

    public function testAPlantLinkedBothWaysIsListedOnce(): void
    {
        // The mother is made the pollen parent as well: of the cross, and of the plant that names her on its own record.
        $this->db->run('UPDATE directional_crosses SET pollen_parent_plant_id = ? WHERE id = ?', [self::MOTHER, $this->cross->id]);
        $this->db->run('UPDATE plants SET pollen_parent_plant_id = ? WHERE id = 5', [self::MOTHER]);

        $this->assertSame([3, 4, 5], $this->offspringIds(self::MOTHER));
        $this->assertSame(3, $this->app()->plantRepository()->countOffspringOf(self::MOTHER));
        $this->assertSame([3, 4, 5], $this->app()->plantRepository()->offspringIdsOf(self::MOTHER));
        $page = $this->send('GET', self::MOTHER_PAGE)->body();
        $this->assertSame(1, substr_count($page, 'href="/plants/SARR-000003"'));
        $this->assertSame(1, substr_count($page, 'href="/plants/SARR-000005"'));
        $this->assertTrue(str_contains($page, '(both parents, through <a href="/crosses/DC-000001">DC-000001</a>)') && str_contains($page, '(both parents)'));
    }

    public function testTheOffspringOfASelfingAreListedOnceUnderThePlant(): void
    {
        $selfed = $this->pickOutOfANewSelfOf('Mother clone', 'SARR-1', 'Selfed seedling');

        $this->assertSame([3, 4, 5, $selfed->id], $this->offspringIds(self::MOTHER));
        $this->assertSame(4, $this->app()->plantRepository()->countOffspringOf(self::MOTHER));

        $page = $this->send('GET', self::MOTHER_PAGE)->body();
        $this->assertSame(1, substr_count($page, 'href="' . $selfed->path() . '"'));
        $this->assertTrue(str_contains($page, '(self-pollinated, through <a href="/crosses/DC-000002">DC-000002</a>)'));
        $this->assertSame([3, 4], $this->offspringIds(self::FATHER), 'A self is no offspring of anyone else.');
    }

    public function testARemovedPlantIsNeitherShownNorCounted(): void
    {
        $this->app()->plantRemovalService()->remove($this->moderator, 4, 'Made by mistake');

        $this->assertSame([3, 5], $this->offspringIds(self::MOTHER));
        $this->assertSame(2, $this->app()->plantRepository()->countOffspringOf(self::MOTHER));
        $this->assertSame([3, 5], $this->app()->plantRepository()->offspringIdsOf(self::MOTHER));
        // Moderators see no more of a removed plant here than a visitor does.
        foreach ([null, $this->moderator] as $viewer) {
            $this->assertFalse(str_contains($this->send('GET', self::MOTHER_PAGE, $viewer)->body(), 'Seedling B'));
        }
    }

    public function testTheListShowsTwentyPlantsThenShowMore(): void
    {
        // 19 more seedlings: 22 offspring of the mother in all, 3 of them from before.
        foreach (range(1, 19) as $number) {
            $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => sprintf('Extra %02d', $number)], []);
        }
        $this->app()->plantRemovalService()->remove($this->moderator, 4, 'Made by mistake');

        $page = $this->send('GET', self::MOTHER_PAGE)->body();
        $this->assertTrue(str_contains($page, 'Extra 18') && !str_contains($page, 'Extra 19'), 'The first 20, oldest first.');
        $this->assertTrue(str_contains($page, 'href="/plants/SARR-000001?plants=2#plants">Show 1 more</a>'));
        $this->assertTrue(str_contains($page, 'Showing 20 of 21.'), 'The removed plant is not counted.');

        $all = $this->send('GET', self::MOTHER_PAGE, null, [], ['plants' => '2'])->body();
        $this->assertTrue(str_contains($all, 'Extra 19') && !str_contains($all, 'plants=3'));
    }

    public function testTheFamilyStripShowsOffspringThroughTheCross(): void
    {
        // A public photo for the mother's four relatives: the three offspring and nobody else.
        foreach ([3, 4, 5] as $plantId) {
            $this->db->insert('photos', [
                'entity_type' => 'grower_copy',
                'entity_id'   => (int) $this->db->fetchValue('SELECT MIN(id) FROM grower_copies WHERE plant_id = ?', [$plantId]),
                'file_name'   => md5("photo of plant $plantId"), 'width' => 800, 'height' => 600,
                'is_public'   => 1, 'uploaded_by' => $this->grower->id, 'created_at' => '2020-01-01 00:00:00',
            ]);
        }

        $strip = $this->app()->plantFamily()->strip($this->app()->plantRepository()->find(self::MOTHER));
        $this->assertSame([3, 4, 5], array_map(static fn (array $item): int => $item['plant']->id, $strip['items']));
        $this->assertSame(['offspring', 'offspring', 'offspring'], array_column($strip['items'], 'relation'));
        $this->assertSame(3, $strip['more']->total);

        $this->app()->plantRemovalService()->remove($this->moderator, 4, 'Made by mistake');
        $this->assertSame(2, $this->app()->plantFamily()->strip($this->app()->plantRepository()->find(self::MOTHER))['more']->total);
    }

    /** @return list<int> the ids of the plants listed as the offspring of that plant, in order */
    private function offspringIds(int $parentId): array
    {
        return array_map(static fn (Plant $plant): int => $plant->id, $this->app()->plantRepository()->offspringOf($parentId));
    }

    /** A self-pollinated cross of that name, linked to the plant, with a Seed Cross, a Growout and one plant picked out. */
    private function pickOutOfANewSelfOf(string $parentName, string $parentCode, string $seedlingName): Plant
    {
        $self = $this->app()->directionalCrossService()->create($this->grower, ['pod_parent' => $parentName, 'is_self' => true], []);
        $this->app()->parentLinkService()->setCrossParent($this->grower, $self->id, 'pod', $parentCode);
        $seedCross = $this->app()->seedCrossService()->create($this->grower, $self, [
            'made_by' => SeedCrossService::MADE_BY_MEMBER, 'cross_date' => ['year' => '2025'],
        ], []);
        $growout = $this->app()->growoutService()->create($this->grower, $seedCross, [
            'grower' => GrowoutService::GROWER_MEMBER, 'sown_date' => ['year' => '2026'],
            'seeds_sown' => '20', 'germinated' => '10',
        ], []);

        return $this->app()->plantService()->pickOut($this->grower, $growout->id, ['name' => $seedlingName], []);
    }
}
