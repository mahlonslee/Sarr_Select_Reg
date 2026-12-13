<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Growers;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Growers\GrowerListing;
use SarrSelectReg\Growers\GrowerReader;

/**
 * The Growers list (D149 choices 4, 5 and 7; D151): who is listed, what a row
 * shows, the search, the paging, the menu item and the switch on My account.
 *
 * GrowersTestCase says what each test starts with, and holds the helpers
 * that add members, plants, copies, reports and photos.
 */
final class GrowersListTest extends GrowersTestCase
{
    // ---- Who is listed

    public function testAMemberWithNothingPublicIsNotListed(): void
    {
        $this->assertSame(['Gus Grower'], $this->listedNames(), 'Only the member who added records.');
    }

    public function testEachKindOfPublicThingListsAMember(): void
    {
        $plant = $this->plant('Big Red');
        $holder = $this->member('Holly Holder');
        $this->copyOf($plant, $holder);
        $writer = $this->member('Rita Reporter');
        $this->report($writer);
        $snapper = $this->member('Pete Photo');
        $this->photo($snapper, 'growout', $this->growout->id);

        $this->assertSame(['Gus Grower', 'Holly Holder', 'Pete Photo', 'Rita Reporter'], $this->listedNames());
    }

    public function testBlockedWaitingAndDeclinedAccountsAreNeverListed(): void
    {
        $plant = $this->plant('Big Red');
        foreach (['Blocked Bill' => 'is_blocked = 1', 'Waiting Wendy' => "approval = 'waiting'", 'Declined Dan' => "approval = 'declined'"] as $name => $state) {
            $member = $this->member($name);
            $this->copyOf($plant, $member);
            $this->db->run("UPDATE users SET $state WHERE id = ?", [$member->id]);
        }

        $this->assertSame(['Gus Grower'], $this->listedNames());
    }

    public function testAMemberWhoSwitchedTheListingOffIsNotListed(): void
    {
        $this->db->run('UPDATE users SET list_on_growers = 0 WHERE id = ?', [$this->grower->id]);

        $this->assertSame([], $this->listedNames());
        $this->assertTrue(str_contains($this->send('GET', '/growers')->body(), 'No growers are listed yet.'));
    }

    public function testAHoldingThatHidesItsNameOrHasEndedOrIsOfARemovedPlantDoesNotCount(): void
    {
        $hidden = $this->member('Hidden Hal');
        $this->copyOf($this->plant('One'), $hidden, ['show_holder' => 0]);
        $ended = $this->member('Ended Ed');
        $this->copyOf($this->plant('Two'), $ended, ['ended_date' => '2026-01']);
        $removed = $this->member('Removed Rae');
        $gone = $this->plant('Three');
        $this->copyOf($gone, $removed);
        $this->app()->plantRepository()->markRemoved($gone->id, $this->grower->id, 'Entered twice.');

        $this->assertSame(['Gus Grower'], $this->listedNames());
    }

    public function testAPrivateDraftOrStruckReportDoesNotCount(): void
    {
        $this->report($this->member('Private Pru'), ['is_public' => 0]);
        $this->report($this->member('Draft Dee'), ['is_public' => 0, 'is_draft' => 1]);
        $this->report($this->member('Struck Stu'), [
            'struck_at' => Clock::now(), 'struck_by' => $this->moderator->id, 'struck_reason' => 'Wrong plant.',
        ]);

        $this->assertSame(['Gus Grower'], $this->listedNames());
    }

    public function testAPrivateOrRemovedPhotoOrOneOnAPrivateReportDoesNotCount(): void
    {
        $this->photo($this->member('Private Pat'), 'growout', $this->growout->id, ['is_public' => 0]);
        $this->photo($this->member('Taken Down Tom'), 'growout', $this->growout->id, [
            'removed_at' => Clock::now(), 'removed_by' => $this->moderator->id,
        ]);
        $author = $this->member('Quiet Quinn');
        $this->photo($author, 'report', $this->report($author, ['is_public' => 0]));

        $this->assertSame(['Gus Grower'], $this->listedNames());
    }

    /** Such a report or photo is shown as by "a member", so it is not under the member's name. */
    public function testAPublicReportOrPhotoOnAHoldingThatHidesItsNameDoesNotCount(): void
    {
        $member = $this->member('Hidden Hal');
        $copyId = $this->copyOf($this->plant('One'), $member, ['show_holder' => 0]);
        $reportId = $this->report($member, ['growout_id' => null, 'grower_copy_id' => $copyId]);
        $this->photo($member, 'grower_copy', $copyId);
        $this->photo($member, 'report', $reportId);

        $this->assertSame(['Gus Grower'], $this->listedNames());

        // The same things on a holding that shows its name do count.
        $this->db->run('UPDATE grower_copies SET show_holder = 1 WHERE id = ?', [$copyId]);
        $row = $this->row('Hidden Hal');
        $this->assertSame([0, 1, 1, 2], [$row->records, $row->holdings, $row->reports, $row->photos]);
    }

    // ---- What a row shows

    public function testARowCountsThePublicThingsUnderTheMembersName(): void
    {
        $kept = $this->plant('Kept');
        $gone = $this->plant('Gone');
        $this->app()->plantRepository()->markRemoved($gone->id, $this->grower->id, 'Entered twice.');
        $this->report($this->grower);
        $this->report($this->grower, ['is_public' => 0]);
        $this->photo($this->grower, 'growout', $this->growout->id);

        $row = $this->row('Gus Grower');

        // The cross, the Seed Cross, the Growout and the plant that was not removed.
        $this->assertSame(4, $row->records);
        // Picking a plant out gives its picker a copy; the removed plant's copy is not counted.
        $this->assertSame(1, $row->holdings);
        $this->assertSame(1, $row->reports);
        $this->assertSame(1, $row->photos);
        $this->assertSame($kept->id, (int) $this->db->fetchValue('SELECT plant_id FROM grower_copies WHERE user_id = ? ORDER BY id LIMIT 1', [$this->grower->id]));
    }

    public function testAHiddenLocationAndItsZoneAreNotShown(): void
    {
        $this->db->run(
            "UPDATE users SET location = 'North Georgia, USA', growing_zone = 'USDA 8a', show_location = 0, created_at = '2025-03-09 10:00:00' WHERE id = ?",
            [$this->grower->id]
        );

        $row = $this->row('Gus Grower');
        $page = $this->send('GET', '/growers')->body();

        $this->assertSame(null, $row->location);
        $this->assertSame(null, $row->growingZone, 'My account says the zone is shown together with the location.');
        $this->assertFalse(str_contains($page, 'North Georgia') || str_contains($page, 'USDA 8a'));
        $this->assertTrue(str_contains($page, 'March 2025'), 'The month the member joined.');
        $this->assertFalse(str_contains($page, 'gus@example.org'), 'Never the email address.');

        $this->db->run('UPDATE users SET show_location = 1 WHERE id = ?', [$this->grower->id]);
        $page = $this->send('GET', '/growers')->body();

        $this->assertTrue(str_contains($page, 'North Georgia, USA') && str_contains($page, 'USDA 8a'));
    }

    // ---- The page: search, paging, who may open it

    public function testAVisitorAndAMemberMayOpenThePage(): void
    {
        foreach ([null, $this->otherGrower] as $viewer) {
            $response = $this->send('GET', '/growers', $viewer);

            $this->assertSame(200, $response->status());
            $this->assertTrue(str_contains($response->body(), 'Gus Grower'));
            $this->assertTrue(str_contains($response->body(), 'href="/growers/' . $this->grower->id . '">Gus Grower</a>'), 'A row links to the page of the grower it names.');
        }
    }

    public function testTheSearchFindsPartOfANameAndTakesItsSignsAsText(): void
    {
        $this->copyOf($this->plant('One'), $this->member('Augusta Vine'));
        $this->copyOf($this->plant('Two'), $this->member('100% Pitcher'));

        $this->assertSame(['Augusta Vine', 'Gus Grower'], $this->listedNames('GUS'), 'Any part of the name, capitals or not.');
        $this->assertSame(['100% Pitcher'], $this->listedNames('0%'), 'A % is a letter like any other.');
        $this->assertSame([], $this->listedNames('olive'), 'A member with nothing public is not found either.');

        $page = $this->send('GET', '/growers', null, [], ['q' => 'zzz'])->body();
        $this->assertTrue(str_contains($page, 'No listed grower has a name matching'));
    }

    public function testTheListIsPagedInNameOrder(): void
    {
        $plant = $this->plant('Shared');
        foreach (range(1, GrowerReader::PER_PAGE + 1) as $number) {
            $this->copyOf($plant, $this->member(sprintf('Member %03d', $number)));
        }
        $reader = $this->app()->growerReader();

        $first = $reader->listed('', 1);
        $second = $reader->listed('', 2);

        $this->assertSame(GrowerReader::PER_PAGE + 2, $first['pagination']->total);
        $this->assertSame(GrowerReader::PER_PAGE, count($first['rows']));
        $this->assertSame('Gus Grower', $first['rows'][0]->displayName);
        $this->assertSame([sprintf('Member %03d', GrowerReader::PER_PAGE), sprintf('Member %03d', GrowerReader::PER_PAGE + 1)], array_map(
            static fn (GrowerListing $row): string => $row->displayName,
            $second['rows']
        ));
        $this->assertTrue(str_contains($this->send('GET', '/growers', null, [], ['q' => 'member'])->body(), 'q=member&amp;page=2'), 'The search is kept in the page links.');
    }

    // ---- The menu

    public function testGrowersIsInTheMenuAfterPlantsForAVisitorAndAMember(): void
    {
        foreach ([null, $this->otherGrower] as $viewer) {
            $page = $this->send('GET', '/', $viewer)->body();
            $plants = strpos($page, '>Plants</a>');
            $growers = strpos($page, '>Growers</a>');

            $this->assertTrue($plants !== false && $growers !== false && $growers > $plants);
            $this->assertTrue(str_contains(substr($page, $plants, $growers - $plants), 'href="/growers"'), 'Straight after Plants.');
        }
    }

    // ---- The switch on My account

    public function testTheSwitchOnMyAccountStartsOnAndTakesTheMemberOffTheList(): void
    {
        $form = $this->send('GET', '/account', $this->grower)->body();
        $this->assertTrue(str_contains($form, 'List me on the Growers page'));
        $this->assertTrue(preg_match('/name="list_on_growers"[^>]*checked/', $form) === 1, 'On unless turned off.');

        $this->assertRedirect($this->send('POST', '/account/growers-listing', $this->grower), '/account');

        $this->assertSame([], $this->listedNames());
        $this->assertTrue(preg_match('/name="list_on_growers"[^>]*checked/', $this->send('GET', '/account', $this->reloaded($this->grower))->body()) === 0);
        $this->assertSame(
            [['user_id' => $this->grower->id, 'old_value' => '1', 'new_value' => '0']],
            $this->db->fetchAll("SELECT user_id, old_value, new_value FROM change_log WHERE entity_type = 'user' AND entity_id = ? AND field = 'list_on_growers'", [$this->grower->id])
        );

        // Ticked again: back on the list, with a second entry; saving it unchanged adds none.
        $this->send('POST', '/account/growers-listing', $this->reloaded($this->grower), ['list_on_growers' => '1']);
        $this->send('POST', '/account/growers-listing', $this->reloaded($this->grower), ['list_on_growers' => '1']);

        $this->assertSame(['Gus Grower'], $this->listedNames());
        $this->assertSame(2, (int) $this->db->fetchValue("SELECT COUNT(*) FROM change_log WHERE field = 'list_on_growers'"));
    }

    public function testMyAccountLinksToTheMembersOwnGrowersPage(): void
    {
        // D161 point 3. On the list: a link to their own page.
        $link = 'href="/growers/' . $this->grower->id . '">My Growers page</a>';
        $this->assertTrue(str_contains($this->send('GET', '/account', $this->grower)->body(), $link));

        // Off the list: no link, and a line saying why there is no page.
        $this->send('POST', '/account/growers-listing', $this->grower);
        $page = $this->send('GET', '/account', $this->reloaded($this->grower))->body();
        $this->assertFalse(str_contains($page, 'My Growers page'));
        $this->assertTrue(str_contains($page, 'You have no Growers page now'));
    }

    public function testTheSwitchNeedsASignedInMember(): void
    {
        $response = $this->send('POST', '/account/growers-listing');

        $this->assertSame(303, $response->status());
        $this->assertTrue(str_starts_with((string) $response->header('Location'), '/sign-in'));
        $this->assertSame(['Gus Grower'], $this->listedNames());
    }

    public function testEachRowIsMarkedUpForItsPhoneBlock(): void
    {
        // D181, W3-10: on a phone each member is a block (.list-blocks in site.css; see tests/Crosses/CrossListBlocksTest.php).
        $this->db->run("UPDATE users SET growing_zone = 'USDA 7b', location = NULL, show_location = 1 WHERE id = ?", [$this->grower->id]);
        $body = $this->send('GET', '/growers')->body();

        $this->assertTrue(str_contains($body, '<table class="table table--sort-select list-blocks">'));
        $this->assertTrue((bool) preg_match('#<td class="list-blocks__title"><a href="/growers/\d+">Gus Grower</a></td>#', $body));
        $this->assertTrue(str_contains($body, '<td data-label="Growing zone">USDA 7b</td>'));
        // No location: the dash keeps the column in line, and the block leaves the line out.
        $this->assertTrue(str_contains($body, '<td class="list-blocks__empty" data-label="Where they grow"><span class="muted">—</span></td>'));
        foreach (['Records added', 'Plants held', 'Reports', 'Photos'] as $label) {
            $this->assertTrue(str_contains($body, '<td class="list-blocks__count" data-label="' . $label . '">'), $label);
        }
    }

    // ---- Helpers

    /**
     * The names on the Growers list, in the order listed (first page).
     *
     * @return list<string>
     */
    private function listedNames(string $search = ''): array
    {
        return array_map(
            static fn (GrowerListing $row): string => $row->displayName,
            $this->app()->growerReader()->listed($search, 1)['rows']
        );
    }

    /** One member's row on the list; fails when they are not listed. */
    private function row(string $name): GrowerListing
    {
        foreach ($this->app()->growerReader()->listed($name, 1)['rows'] as $row) {
            if ($row->displayName === $name) {
                return $row;
            }
        }

        throw new \LogicException("$name is not listed.");
    }
}
