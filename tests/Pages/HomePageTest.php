<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Pages;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\Stage;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;
use SarrSelectReg\Users\Role;
use SarrSelectReg\Users\UserRepository;

/**
 * The Home page (D149, choices 1 to 3): totals, the newest plants with a
 * public photo, the newest Growouts, a featured plant, and "Your registry"
 * for a signed-in member.
 *
 * ControllerTestCase gives one cross, one Seed Cross and one Growout (GO-1),
 * all added by $grower, and three accounts ($grower, $otherGrower,
 * $moderator). Plants are picked out of GO-1; photos and copies are written
 * straight to the tables.
 */
final class HomePageTest extends ControllerTestCase
{
    // ---- Totals

    public function testTotalsLeaveOutRemovedPlantsAndAccountsThatCannotSignIn(): void
    {
        $this->plant('Kept');
        $gone = $this->plant('Gone');
        $this->remove($gone);

        $users = new UserRepository($this->db);
        $blocked = $users->create('Blocked Bill', 'bill@example.org', self::unusedPasswordHash(), Role::Grower);
        $waiting = $users->create('Waiting Wendy', 'wendy@example.org', self::unusedPasswordHash(), Role::Grower);
        $this->db->run('UPDATE users SET is_blocked = 1 WHERE id = ?', [$blocked]);
        $this->db->run("UPDATE users SET approval = 'waiting' WHERE id = ?", [$waiting]);
        $canSignIn = (int) $this->db->fetchValue("SELECT COUNT(*) FROM users WHERE is_blocked = 0 AND approval = 'approved'");

        $totals = $this->app()->homeReader()->totals();

        $this->assertSame(1, $totals['plants'], 'The removed plant is not counted.');
        $this->assertSame(1, $totals['crosses']);
        $this->assertSame(1, $totals['growouts']);
        $this->assertSame($canSignIn, $totals['growers'], 'Blocked and waiting accounts are not growers.');
        $this->assertSame((int) $this->db->fetchValue('SELECT COUNT(*) FROM users') - 2, $totals['growers']);
    }

    public function testEveryStageIsListedWithItsCount(): void
    {
        $this->plant('One');
        $this->plant('Two', Stage::Select);
        $removed = $this->plant('Three', Stage::Select);
        $this->remove($removed);

        $counts = [];
        foreach ($this->app()->homeReader()->totals()['stages'] as $row) {
            $counts[$row['stage']->value] = $row['plants'];
        }

        $this->assertSame(
            ['individual' => 1, 'candidate' => 0, 'select' => 1, 'cultivar' => 0, 'registered_cultivar' => 0],
            $counts
        );
    }

    // ---- The newest plants

    public function testNewestPlantsAreOnlyThoseWithAPhotoEveryoneMaySee(): void
    {
        $public = $this->plant('Public Pat');
        $this->photo($public);
        $private = $this->plant('Private Pru');
        $this->photo($private, ['is_public' => 0]);
        $taken = $this->plant('Taken Down');
        $this->photo($taken, ['removed_at' => Clock::now(), 'removed_by' => $this->grower->id]);
        $this->plant('No Photo');
        $removed = $this->plant('Removed Rex');
        $this->photo($removed);
        $this->remove($removed);

        $names = array_map(static fn (Plant $plant): ?string => $plant->name, $this->app()->homeReader()->newestPlantsWithPhoto());

        $this->assertSame(['Public Pat'], $names);
    }

    public function testNewestPlantsAreTheSixNewestNewestFirst(): void
    {
        foreach (range(1, 8) as $number) {
            $this->photo($this->plant("Plant $number"));
        }

        $names = array_map(static fn (Plant $plant): ?string => $plant->name, $this->app()->homeReader()->newestPlantsWithPhoto());

        $this->assertSame(['Plant 8', 'Plant 7', 'Plant 6', 'Plant 5', 'Plant 4', 'Plant 3'], $names);
    }

    // ---- The featured plant

    public function testNoFeaturedPlantWithoutASelectOrHigherPlantWithAPublicPhoto(): void
    {
        $this->photo($this->plant('Only A Candidate', Stage::Candidate));
        $this->plant('Select Without Photo', Stage::Select);
        $this->photo($this->plant('Select Private Photo', Stage::Select), ['is_public' => 0]);

        $this->assertSame(null, $this->app()->homeReader()->featuredPlant('2026-12-08'));
    }

    public function testFeaturedPlantIsTheSameAllDayAndMovesOnTheNextDay(): void
    {
        $this->photo($this->plant('First', Stage::Select));
        $this->photo($this->plant('Second', Stage::Cultivar));
        $this->photo($this->plant('Third', Stage::RegisteredCultivar));
        $this->photo($this->plant('Low', Stage::Individual));
        $reader = $this->app()->homeReader();

        $today = $reader->featuredPlant('2026-12-08');
        $this->assertSame($today?->name, $reader->featuredPlant('2026-12-08')?->name, 'The same plant all day.');

        $seen = [];
        foreach (['2026-12-08', '2026-12-09', '2026-12-10'] as $day) {
            $seen[] = $reader->featuredPlant($day)?->name;
        }
        sort($seen);
        $this->assertSame(['First', 'Second', 'Third'], $seen, 'Three days show the three plants that qualify, never the low one.');
    }

    public function testFeaturedPlantSkipsAPlantWithoutAPublicPhoto(): void
    {
        $this->plant('No Photo', Stage::Select);
        $this->photo($this->plant('Has Photo', Stage::Select));
        $reader = $this->app()->homeReader();

        $this->assertSame('Has Photo', $reader->featuredPlant('2026-12-08')?->name);
        $this->assertSame('Has Photo', $reader->featuredPlant('2026-12-09')?->name);
    }

    // ---- The page, by who is looking

    public function testAVisitorSeesTheSearchTheTotalsAndTheWayIn(): void
    {
        $this->photo($this->plant('Big Red', Stage::Select));
        $private = $this->plant('Shy Violet');
        $this->photo($private, ['is_public' => 0]);

        $page = $this->send('GET', '/')->body();

        $this->assertFalse(str_contains($page, 'Under construction'));
        $this->assertTrue(str_contains($page, 'role="search"') && str_contains($page, 'name="q"'), 'A search box.');
        $this->assertTrue(str_contains($page, 'href="/register"') && str_contains($page, 'href="/sign-in"'));
        $this->assertTrue(str_contains($page, '/plants?stage=select'), 'Each stage links to the plant list.');
        $this->assertTrue(str_contains($page, 'Featured plant') && str_contains($page, 'Big Red'));
        $this->assertTrue(str_contains($page, 'GO-000001'), 'The newest Growout.');
        $this->assertFalse(str_contains($page, 'Shy Violet'), 'A plant with only a private photo is not shown.');
        $this->assertFalse(str_contains($page, 'Your registry'));
    }

    public function testAGrowerSeesTheirOwnNumbersAndNoReviewCount(): void
    {
        $plant = $this->plant('Big Red');
        $this->copyOf($plant, $this->otherGrower->id);
        $ended = $this->plant('Lost One');
        $this->copyOf($ended, $this->otherGrower->id, ['ended_date' => '2026-01']);

        $page = $this->send('GET', '/', $this->otherGrower)->body();

        $this->assertTrue(str_contains($page, 'Your registry'));
        $this->assertSame(1, $this->app()->homeReader()->memberSummary($this->otherGrower)['growing'], 'An ended copy is not counted.');
        $this->assertTrue(str_contains($page, 'href="/my/collection"') && str_contains($page, 'href="/my/requests"'));
        $this->assertFalse(str_contains($page, 'waiting for review'));
        $this->assertFalse(str_contains($page, 'href="/register"'), 'A member is not asked to register.');
    }

    public function testAModeratorAlsoSeesTheRequestsWaiting(): void
    {
        $page = $this->send('GET', '/', $this->moderator)->body();

        $this->assertTrue(str_contains($page, 'waiting for review') && str_contains($page, 'href="/reviews"'));
    }

    // ---- Helpers

    /** A plant picked out of GO-1 by $grower, then placed at $stage. */
    private function plant(string $name, Stage $stage = Stage::Individual): Plant
    {
        $plant = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => $name], []);
        if ($stage !== Stage::Individual) {
            $this->db->run('UPDATE plants SET stage = ? WHERE id = ?', [$stage->value, $plant->id]);
        }

        return $plant;
    }

    /** Removes a plant the way the site does (D27). */
    private function remove(Plant $plant): void
    {
        $this->app()->plantRepository()->markRemoved($plant->id, $this->grower->id, 'Entered twice.');
    }

    /**
     * A photo on $grower's copy of the plant (picking a plant out gives its
     * picker a copy); public unless $overrides says otherwise.
     *
     * @param array<string, mixed> $overrides
     */
    private function photo(Plant $plant, array $overrides = []): void
    {
        $copyId = (int) $this->db->fetchValue('SELECT id FROM grower_copies WHERE plant_id = ? ORDER BY id LIMIT 1', [$plant->id]);
        $this->db->insert('photos', $overrides + [
            'entity_type' => 'grower_copy', 'entity_id' => $copyId, 'file_name' => md5($plant->code() . count($overrides)),
            'width' => 800, 'height' => 600, 'is_public' => 1, 'uploaded_by' => $this->grower->id,
            'created_at' => '2020-01-01 00:00:00',
        ]);
    }

    /**
     * A member's copy of a plant.
     *
     * @param array<string, mixed> $overrides
     */
    private function copyOf(Plant $plant, int $userId, array $overrides = []): void
    {
        $this->db->insert('grower_copies', $overrides + [
            'plant_id' => $plant->id, 'user_id' => $userId, 'show_holder' => 1, 'created_at' => Clock::now(),
        ]);
    }
}
