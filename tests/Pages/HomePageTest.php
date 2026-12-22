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
 * The Home page (D149, choices 1 to 3, changed by D172): "Your registry" for
 * a signed-in member, "Newest and featured" plants with a public photo, the
 * newest Growouts, and the registry card (stages, then totals), in that order.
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

    // ---- Newest and featured: the newest plants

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

        $this->assertSame(['Public Pat' => 'new'], $this->listed());
    }

    public function testEmptySelectionDoesNotClaimThereAreNoPublicPhotos(): void
    {
        // D150 looks at the newest 200. The pictured plant has no votes or second holder.
        $this->db->run('UPDATE growouts SET seeds_sown = 201, germinated = 201 WHERE id = ?', [$this->growout->id]);
        $this->photo($this->plant('Pictured'));
        for ($i = 1; $i <= 199; $i++) {
            $this->plant("Newer $i");
        }
        $this->assertSame(['Pictured' => 'new'], $this->listed());
        $this->assertFalse(str_contains($this->send('GET', '/')->body(), 'No photos to feature right now.'));

        $this->plant('Newer 200');
        $this->assertSame([], $this->listed());
        $page = $this->send('GET', '/')->body();
        $this->assertTrue(str_contains($page, 'No photos to feature right now.'));
        $this->assertTrue(str_contains($page, 'All plants'));
        $this->assertFalse(str_contains($page, 'No plant with a public photo yet.'));
    }

    public function testNewestPlantsAreTheSixNewestNewestFirst(): void
    {
        foreach (range(1, 8) as $number) {
            $this->photo($this->plant("Plant $number"));
        }

        $this->assertSame(
            ['Plant 8' => 'new', 'Plant 7' => 'new', 'Plant 6' => 'new', 'Plant 5' => 'new', 'Plant 4' => 'new', 'Plant 3' => 'new'],
            $this->listed(),
            'Nothing has votes or a second collection, so nothing is featured.'
        );
    }

    // ---- Newest and featured: the featured plants

    public function testPlantsWithVotesOrInSeveralCollectionsAreFeaturedAfterTheNewest(): void
    {
        $voted = $this->plant('Voted Vera');
        $this->photo($voted, ['vote_count' => 3]);
        $held = $this->plant('Held Hal');
        $this->photo($held);
        $this->copyOf($held, $this->otherGrower->id);
        $this->photo($this->plant('Plain Pam'));
        foreach (range(1, 6) as $number) {
            $this->photo($this->plant("New $number"));
        }

        $listed = $this->listed();

        $this->assertSame(['New 6', 'New 5', 'New 4', 'New 3', 'New 2', 'New 1', 'Voted Vera', 'Held Hal'], array_keys($listed));
        $this->assertSame('featured', $listed['Voted Vera']);
        $this->assertSame('featured', $listed['Held Hal']);
        $this->assertFalse(isset($listed['Plain Pam']), 'One collection and no votes is neither new enough nor featured.');
    }

    public function testFeaturedPlantsAreRankedByVotesAndCollectionsTogether(): void
    {
        $twoVotes = $this->plant('Two Votes');
        $this->photo($twoVotes, ['vote_count' => 2]);
        $manyHolders = $this->plant('Many Holders');
        $this->photo($manyHolders, ['vote_count' => 1]);
        $this->copyOf($manyHolders, $this->otherGrower->id);
        $this->copyOf($manyHolders, $this->moderator->id);
        $endedHolders = $this->plant('Ended Holders');
        $this->photo($endedHolders);
        $this->copyOf($endedHolders, $this->otherGrower->id, ['ended_date' => '2026-01']);
        foreach (range(1, 6) as $number) {
            $this->photo($this->plant("New $number"));
        }

        $featured = array_keys(array_filter($this->listed(), static fn (string $mark): bool => $mark === 'featured'));

        // Many Holders: 1 vote + 3 collections; Two Votes: 2 votes + 1 collection.
        $this->assertSame(['Many Holders', 'Two Votes'], $featured, 'An ended collection does not count.');
    }

    public function testOnlyVotesOnPhotosEveryoneMaySeeCount(): void
    {
        $private = $this->plant('Private Votes');
        $this->photo($private);
        $this->photo($private, ['is_public' => 0, 'vote_count' => 9]);
        $taken = $this->plant('Taken Votes');
        $this->photo($taken);
        $this->photo($taken, ['removed_at' => Clock::now(), 'removed_by' => $this->grower->id, 'vote_count' => 9]);
        foreach (range(1, 6) as $number) {
            $this->photo($this->plant("New $number"));
        }

        $this->assertSame([], array_filter($this->listed(), static fn (string $mark): bool => $mark === 'featured'));
    }

    public function testAFeaturedPlantNeedsAPhotoEveryoneMaySeeAndIsNeverListedTwice(): void
    {
        $noPhoto = $this->plant('Held No Photo');
        $this->copyOf($noPhoto, $this->otherGrower->id);
        $removed = $this->plant('Removed Favourite');
        $this->photo($removed, ['vote_count' => 5]);
        $this->remove($removed);
        $newAndVoted = $this->plant('New And Voted');
        $this->photo($newAndVoted, ['vote_count' => 5]);

        $this->assertSame(['New And Voted' => 'new'], $this->listed(), 'A new plant that would be featured is listed once, as new.');
    }

    public function testAtMostSixPlantsAreFeatured(): void
    {
        // GO-1 has room for 10 plants; this test needs 14.
        $this->db->run('UPDATE growouts SET seeds_sown = 20, germinated = 20 WHERE id = ?', [$this->growout->id]);
        foreach (range(1, 8) as $number) {
            $this->photo($this->plant("Voted $number"), ['vote_count' => $number]);
        }
        foreach (range(1, 6) as $number) {
            $this->photo($this->plant("New $number"));
        }

        $featured = array_keys(array_filter($this->listed(), static fn (string $mark): bool => $mark === 'featured'));

        $this->assertSame(['Voted 8', 'Voted 7', 'Voted 6', 'Voted 5', 'Voted 4', 'Voted 3'], $featured);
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
        $this->assertTrue(str_contains($page, 'Newest and featured') && str_contains($page, 'Big Red'));
        $this->assertTrue(str_contains($page, 'data-suggest="records"'), 'The search box offers suggestions (B1 search-suggest.js).');
        $this->assertTrue(str_contains($page, 'GO-000001'), 'The newest Growout.');
        $this->assertFalse(str_contains($page, 'Shy Violet'), 'A plant with only a private photo is not shown.');
        $this->assertFalse(str_contains($page, 'Your registry'));
    }

    public function testTheCardsComeInTheirOrderWithStagesBeforeTotals(): void
    {
        $page = $this->send('GET', '/', $this->otherGrower)->body();

        $order = ['card--hero', 'Your registry', 'Newest and featured', 'Newest growouts', 'The registry so far', 'Plants at each stage', 'home-totals"'];
        $positions = [];
        foreach ($order as $text) {
            $positions[] = strrpos($page, $text);
        }
        $sorted = $positions;
        sort($sorted);

        $this->assertFalse(in_array(false, $positions, true), 'Every card is on the page.');
        $this->assertSame($sorted, $positions, 'Hero, Your registry, Newest and featured, Newest growouts, then stages and totals.');
        $this->assertFalse(str_contains($page, 'Featured plant'), 'The daily featured card is gone (D172).');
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

    // ---- Counts, links and a phone's view (D180)

    public function testEveryTotalIsALinkToItsList(): void
    {
        $page = $this->send('GET', '/')->body();
        $records = $this->between($page, '<h3>Records</h3>', '</ul>');

        foreach (['/plants' => 'plant', '/crosses' => 'cross', '/growers' => 'grower'] as $path => $word) {
            $this->assertTrue((bool) preg_match('#<a href="' . $path . '"><strong>\d+</strong>\s*' . $word . 's?</a>#', $records), $word);
        }
        // Growouts have no list of their own: they are found under their crosses.
        $this->assertTrue((bool) preg_match('#<a href="/crosses"><strong>1</strong>\s*growout</a>#', $records), 'growout');
        $this->assertSame(4, substr_count($records, '<a href='), 'All four totals are links.');
    }

    public function testCountsAreWrittenWithAThousandsSeparator(): void
    {
        // Text::number() is the one place a count is written (tests/Core/TextTest.php); the page uses it.
        $template = (string) file_get_contents(dirname(__DIR__, 2) . '/templates/pages/home.php');
        $this->assertFalse(str_contains($template, '(string) $'), 'No count is written as a bare number.');
        $this->assertSame(6, substr_count($template, 'Text::number('), 'Your registry (3), the stages and the totals.');
    }

    public function testTheSearchBoxHasAShortExampleAndTheFullHintUnderIt(): void
    {
        $page = $this->send('GET', '/')->body();

        $this->assertTrue(str_contains($page, 'placeholder="Name or ID" aria-describedby="home-search-hint"'), 'Short enough for a phone.');
        $this->assertTrue(str_contains($page, '<p class="muted small home-search__hint" id="home-search-hint">A plant\'s name or ID, for example SARR-000017.</p>'));
    }

    public function testAPhoneShowsSixOfNewestAndFeaturedThenShowMore(): void
    {
        // Six new plants, then two featured by their votes: eight rows.
        foreach (range(1, 8) as $number) {
            $this->photo($this->plant("Plant $number"), $number <= 2 ? ['vote_count' => 3 - $number] : []);
        }

        $page = $this->send('GET', '/')->body();
        $section = $this->between($page, '<section class="card" id="newest">', '</section>');

        // Every row is drawn, so a wide screen shows them all; past the sixth, a phone hides them.
        $rows = array_slice(explode('<li', $section), 1);
        $this->assertSame(8, count($rows));
        foreach ($rows as $index => $row) {
            $this->assertSame($index >= 6, str_starts_with($row, ' class="home-plants__more">'), 'Row ' . ($index + 1));
        }
        $this->assertTrue(str_contains($rows[5], 'Plant 3') && str_contains($rows[6], 'Plant 1'), 'In the order of before.');
        $this->assertTrue(str_contains($section, 'href="/?newest=2#newest">Show 2 more</a>'));
        $this->assertTrue(str_contains($section, 'aria-label="Show 2 more newest and featured plants"'));
        $this->assertTrue(str_contains($section, 'Showing 6 of 8.'));

        // After "Show more" nothing is hidden and the link is gone.
        $more = $this->between($this->send('GET', '/', null, [], ['newest' => '2'])->body(), 'id="newest">', '</section>');
        $this->assertFalse(str_contains($more, 'home-plants__more"'));
        $this->assertFalse(str_contains($more, 'Show 2 more'));

        // The link and the hiding are for a phone only (site.css).
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/css/site.css');
        $phone = explode('@media (max-width: 767px)', explode('@media (max-width: 700px)', $css, 2)[1], 2)[0];
        $this->assertTrue((bool) preg_match('#\n\.home-plants__show-more \{\s*display: none;#', $css));
        $this->assertTrue((bool) preg_match('#\.home-plants \.home-plants__more \{\s*display: none;#', $phone));
        $this->assertTrue((bool) preg_match('#\.home-plants__show-more \{\s*display: block;#', $phone));
    }

    public function testSixOrFewerPlantsNeedNoShowMore(): void
    {
        foreach (range(1, 6) as $number) {
            $this->photo($this->plant("Plant $number"));
        }

        $section = $this->between($this->send('GET', '/')->body(), 'id="newest">', '</section>');

        $this->assertFalse(str_contains($section, 'home-plants__more"'));
        $this->assertFalse(str_contains($section, 'class="show-more"'));
    }

    public function testNewestGrowoutsIsOneBlockPerGrowoutOnAPhone(): void
    {
        // D187: the lists' phone layout (.list-blocks, D181), with the photo on the left.
        $section = $this->between($this->send('GET', '/')->body(), '<h2>Newest growouts</h2>', '</section>');

        $this->assertTrue(str_contains($section, '<table class="table list-blocks list-blocks--thumb home-growouts">'), 'One table, desktop and phone alike.');
        $this->assertTrue(str_contains($section, '<td class="nowrap list-blocks__title"><a href="/growouts/GO-000001">GO-000001</a></td>'));
        // The headings are hidden on a phone, so each cell names its column.
        foreach (['Grower', 'Sown', 'Added'] as $label) {
            $this->assertTrue(str_contains($section, 'data-label="' . $label . '"'), $label);
        }

        // None of its headings sorts, so on a phone none stands above the blocks.
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/css/site.css');
        $this->assertTrue((bool) preg_match('#@media \(max-width: 767px\) \{[^@]*\.table\.home-growouts thead \{\s*position: absolute;#', $css));
    }

    // ---- Helpers

    /** The part of $page from $start to the first $end after it. */
    private function between(string $page, string $start, string $end): string
    {
        $from = strpos($page, $start);
        $this->assertTrue($from !== false, "The page has $start");
        $rest = substr($page, (int) $from);

        return substr($rest, 0, (int) strpos($rest, $end));
    }

    /**
     * What "Newest and featured" lists, in order.
     *
     * @return array<string, string> plant name => 'new' or 'featured'
     */
    private function listed(): array
    {
        $listed = [];
        foreach ($this->app()->homeReader()->newestAndFeatured() as $entry) {
            $listed[(string) $entry['plant']->name] = $entry['featured'] ? 'featured' : 'new';
        }

        return $listed;
    }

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
            'entity_type' => 'grower_copy', 'entity_id' => $copyId, 'file_name' => md5($plant->code() . serialize($overrides)),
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
