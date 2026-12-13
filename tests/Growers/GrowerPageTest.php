<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Growers;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Growers\GrowerLinks;
use SarrSelectReg\Growers\GrowerListing;
use SarrSelectReg\Growers\GrowerReader;
use SarrSelectReg\Growers\GrowerRepository;
use SarrSelectReg\Photos\PhotoSectionReader;
use SarrSelectReg\Reports\ReportReader;
use SarrSelectReg\Users\User;

/**
 * A grower's own page, /growers/<number> (D149 choice 6, D153): who has one,
 * what it shows, what it never shows, its "Show more" sections, and the
 * names elsewhere on the site that link to it.
 *
 * GrowersTestCase says what each test starts with: "Gus Grower" is listed
 * with three records (a cross, a Seed Cross and Growout GO-1).
 */
final class GrowerPageTest extends GrowersTestCase
{
    // ---- Who has a page

    public function testAListedGrowersPageIsOpenToAVisitorAndAMember(): void
    {
        $this->db->run("UPDATE users SET created_at = '2025-03-09 10:00:00' WHERE id = ?", [$this->grower->id]);

        foreach ([null, $this->otherGrower, $this->grower] as $viewer) {
            $response = $this->page($this->grower, $viewer);

            $this->assertSame(200, $response->status());
            $this->assertTrue(str_contains($response->body(), '<h1>Gus Grower</h1>'));
            $this->assertTrue(str_contains($response->body(), 'March 2025'), 'The month the member joined.');
            $this->assertFalse(str_contains($response->body(), 'gus@example.org'), 'Never the email address.');
        }
    }

    public function testTheLineAboutPrivateThingsIsTrueForEachViewer(): void
    {
        // P9 review, finding 1; small fixes 1d: inside public reports the grower and a Moderator
        // (or Admin) also see private photos and details, marked "private", and are told so.
        $private = 'Private photos and details inside these reports are shown only to';
        $cases = [
            'a visitor'      => [null, null],
            'another member' => [$this->otherGrower, null],
            'the grower'     => [$this->grower, 'you'],
            'a Moderator'    => [$this->moderator, 'this member'],
        ];
        foreach ($cases as $who => [$viewer, $shownTo]) {
            $body = preg_replace('/\s+/', ' ', $this->page($this->grower, $viewer)->body());
            if ($shownTo === null) {
                $this->assertTrue(str_contains($body, 'Nothing private is shown.'), "The line for $who.");
                $this->assertFalse(str_contains($body, $private), "No private line for $who.");
            } else {
                $this->assertTrue(str_contains($body, "$private $shownTo, Moderators and Admins, marked \"private\"."), "The line for $who.");
                $this->assertFalse(str_contains($body, 'Nothing private is shown.'), "Not the visitor's line for $who.");
            }
        }
    }

    public function testThereIsNoPageForAMemberWhoIsNotListed(): void
    {
        $plant = $this->plant('Big Red');
        $notListed = ['nothing public' => $this->otherGrower];
        foreach (['blocked' => 'is_blocked = 1', 'waiting' => "approval = 'waiting'", 'declined' => "approval = 'declined'", 'switched off' => 'list_on_growers = 0'] as $why => $state) {
            $member = $this->member('Member ' . $why);
            $this->copyOf($plant, $member);
            $this->db->run("UPDATE users SET $state WHERE id = ?", [$member->id]);
            $notListed[$why] = $member;
        }

        foreach ($notListed as $why => $member) {
            // Not for a visitor, a Moderator, or the member themself.
            foreach ([null, $this->moderator, $member] as $viewer) {
                $response = $this->page($member, $viewer);

                $this->assertSame(404, $response->status(), "A member who is $why has no page.");
                // (The member's own name is in the page header when they are the one signed in.)
                $this->assertFalse($viewer !== $member && str_contains($response->body(), $member->displayName), 'The answer does not name the member.');
            }
        }
    }

    public function testAnAddressThatIsNotAListedMembersNumberIsNotFound(): void
    {
        $id = $this->grower->id;

        foreach (['999999', '0', '-' . $id, '00' . $id, $id . 'x', 'gus', '99999999999999999999'] as $number) {
            $this->assertSame(404, $this->send('GET', '/growers/' . $number)->status(), "/growers/$number");
        }
    }

    // ---- What the page shows of the member

    public function testAHiddenLocationAndItsZoneAreNotShown(): void
    {
        $this->db->run(
            "UPDATE users SET location = 'North Georgia, USA', growing_zone = 'USDA 8a', show_location = 0 WHERE id = ?",
            [$this->grower->id]
        );

        $hidden = $this->page($this->grower)->body();
        $this->db->run('UPDATE users SET show_location = 1 WHERE id = ?', [$this->grower->id]);
        $shown = $this->page($this->grower)->body();

        $this->assertFalse(str_contains($hidden, 'North Georgia') || str_contains($hidden, 'USDA 8a'));
        $this->assertFalse(str_contains($hidden, 'Where they grow') || str_contains($hidden, 'Growing zone'), 'The empty lines are left out.');
        $this->assertTrue(str_contains($shown, 'North Georgia, USA') && str_contains($shown, 'USDA 8a'));
    }

    // ---- Records added

    public function testRecordsAddedListsEachKindWithItsIdAndLeavesOutARemovedPlant(): void
    {
        $kept = $this->plant('Kept Plant');
        $gone = $this->plant('Gone Plant');
        $this->app()->plantRepository()->markRemoved($gone->id, $this->grower->id, 'Entered twice.');

        $page = $this->page($this->grower)->body();

        foreach ([$this->cross->path(), $this->seedCross->path(), $this->growout->path(), $kept->path()] as $path) {
            $this->assertTrue(str_contains($page, 'href="' . $path . '"'), "A link to $path.");
        }
        $this->assertTrue(str_contains($page, 'Kept Plant'));
        $this->assertTrue(str_contains($page, htmlspecialchars($this->cross->title())), 'A cross is told by its parents.');
        $this->assertFalse(str_contains($page, 'Gone Plant') || str_contains($page, $gone->code()));
        $this->assertSame(4, $this->listing($this->grower)->records, 'The number is the length of the list.');
    }

    public function testARecordSomeoneElseAddedIsNotListedForTheMemberNamedOnIt(): void
    {
        // Olive is named as the grower of a Growout that Gus entered (D151 point 4).
        $this->db->run('UPDATE growouts SET grower_user_id = ? WHERE id = ?', [$this->otherGrower->id, $this->growout->id]);
        $this->copyOf($this->plant('Big Red'), $this->otherGrower);

        $page = $this->page($this->otherGrower)->body();

        $this->assertFalse(str_contains($page, 'Records added</h2>'), 'Olive added nothing, so the section is left out.');
        $this->assertFalse(str_contains($page, $this->growout->code()));
    }

    // ---- Plants held

    public function testAHoldingThatHidesItsNameIsNeverShown(): void
    {
        $shown = $this->plant('Shown Plant');
        $hidden = $this->plant('Hidden Plant');
        $ended = $this->plant('Ended Plant');
        $member = $this->member('Holly Holder');
        $shownCopy = $this->copyOf($shown, $member);
        $hiddenCopy = $this->copyOf($hidden, $member, ['show_holder' => 0]);
        $this->copyOf($ended, $member, ['ended_date' => '2026-01']);

        // The same page for a visitor, a Moderator and the member themself.
        foreach ([null, $this->moderator, $member] as $viewer) {
            $page = $this->page($member, $viewer)->body();

            $this->assertTrue(str_contains($page, 'Shown Plant') && str_contains($page, 'href="/copies/' . $shownCopy . '"'));
            $this->assertFalse(str_contains($page, 'Hidden Plant') || str_contains($page, $hidden->code()), 'The hidden holding is not given away.');
            $this->assertFalse(str_contains($page, '/copies/' . $hiddenCopy . '"'));
            $this->assertFalse(str_contains($page, 'Ended Plant'), 'A plant no longer held is not listed.');
        }
        $this->assertSame(1, $this->listing($member)->holdings);
    }

    public function testAHeldPlantWhoseRecordWasRemovedIsNotShown(): void
    {
        $member = $this->member('Holly Holder');
        $this->copyOf($this->plant('Kept Plant'), $member);
        $gone = $this->plant('Gone Plant');
        $this->copyOf($gone, $member);
        $this->app()->plantRepository()->markRemoved($gone->id, $this->grower->id, 'Entered twice.');

        $page = $this->page($member)->body();

        $this->assertTrue(str_contains($page, 'Kept Plant'));
        $this->assertFalse(str_contains($page, 'Gone Plant'));
    }

    // ---- Reports

    public function testOnlyPublicReportsUnderTheMembersNameAreShown(): void
    {
        $member = $this->member('Rita Reporter');
        $shownCopy = $this->copyOf($this->plant('Shown Plant'), $member);
        $hiddenCopy = $this->copyOf($this->plant('Hidden Plant'), $member, ['show_holder' => 0]);
        $onCopy = ['growout_id' => null];

        $this->report($member, ['body' => 'Public on the Growout.']);
        $this->report($member, $onCopy + ['grower_copy_id' => $shownCopy, 'body' => 'Public on a shown holding.']);
        $this->report($member, $onCopy + ['grower_copy_id' => $hiddenCopy, 'body' => 'Public on a hidden holding.']);
        $this->report($member, ['body' => 'A private note.', 'is_public' => 0]);
        $this->report($member, ['body' => 'A draft.', 'is_public' => 0, 'is_draft' => 1]);
        $this->report($member, ['body' => 'A struck note.', 'struck_at' => Clock::now(), 'struck_by' => $this->moderator->id, 'struck_reason' => 'Wrong plant.']);

        // The member and a Moderator may read the others elsewhere; this page never lists them.
        foreach ([null, $this->moderator, $member] as $viewer) {
            $page = $this->page($member, $viewer)->body();

            $this->assertTrue(str_contains($page, 'Public on the Growout.') && str_contains($page, 'Public on a shown holding.'));
            foreach (['Public on a hidden holding.', 'A private note.', 'A draft.', 'A struck note.'] as $body) {
                $this->assertFalse(str_contains($page, $body), "Not shown: $body");
            }
            $this->assertFalse(str_contains($page, '/copies/' . $hiddenCopy . '"'), 'No link gives the hidden holding away.');
        }
        $this->assertSame(2, $this->listing($member)->reports);
        $this->assertTrue(str_contains($this->page($member)->body(), 'about <a href="' . $this->growout->path() . '">' . $this->growout->code() . '</a>'), 'Each report says what it is about.');
    }

    public function testAReportAboutARemovedPlantIsNotShown(): void
    {
        $member = $this->member('Rita Reporter');
        $gone = $this->plant('Gone Plant');
        $this->report($member, ['growout_id' => null, 'grower_copy_id' => $this->copyOf($gone, $member), 'body' => 'About the removed plant.']);
        $this->report($member, ['body' => 'About the Growout.']);
        $this->app()->plantRepository()->markRemoved($gone->id, $this->grower->id, 'Entered twice.');

        $page = $this->page($member, $this->moderator)->body();

        $this->assertTrue(str_contains($page, 'About the Growout.'));
        $this->assertFalse(str_contains($page, 'About the removed plant.'));
    }

    // ---- Photos

    public function testOnlyPublicPhotosUnderTheMembersNameAreShown(): void
    {
        $member = $this->member('Pete Photo');
        $shownCopy = $this->copyOf($this->plant('Shown Plant'), $member);
        $hiddenCopy = $this->copyOf($this->plant('Hidden Plant'), $member, ['show_holder' => 0]);
        $privateReport = $this->report($member, ['is_public' => 0]);
        $hiddenReport = $this->report($member, ['growout_id' => null, 'grower_copy_id' => $hiddenCopy]);

        $shown = [
            $this->photo($member, 'growout', $this->growout->id),
            $this->photo($member, 'grower_copy', $shownCopy),
        ];
        $notShown = [
            'on a hidden holding'             => $this->photo($member, 'grower_copy', $hiddenCopy),
            'on a report of a hidden holding' => $this->photo($member, 'report', $hiddenReport),
            'private'                         => $this->photo($member, 'growout', $this->growout->id, ['is_public' => 0]),
            'on a private report'             => $this->photo($member, 'report', $privateReport),
            'taken down'                      => $this->photo($member, 'growout', $this->growout->id, ['removed_at' => Clock::now(), 'removed_by' => $this->moderator->id]),
        ];

        foreach ([null, $this->moderator, $member] as $viewer) {
            $page = $this->page($member, $viewer)->body();

            foreach ($shown as $id) {
                $this->assertTrue(str_contains($page, 'id="photo-' . $id . '"'));
            }
            foreach ($notShown as $why => $id) {
                $this->assertFalse(str_contains($page, 'id="photo-' . $id . '"') || str_contains($page, '/photos/' . $id . '/'), "Not shown: a photo $why.");
            }
        }
        $this->assertSame(2, $this->listing($member)->photos);
    }

    // ---- The numbers and the lists agree

    public function testEachSectionListsAsManyAsTheMembersNumberSays(): void
    {
        $member = $this->member('Busy Bea');
        $copy = $this->copyOf($this->plant('One'), $member);
        $hidden = $this->copyOf($this->plant('Two'), $member, ['show_holder' => 0]);
        foreach ([$copy, $hidden] as $copyId) {
            $reportId = $this->report($member, ['growout_id' => null, 'grower_copy_id' => $copyId]);
            $this->photo($member, 'grower_copy', $copyId);
            $this->photo($member, 'report', $reportId);
        }
        $this->report($member, ['is_public' => 0]);

        $listing = $this->listing($member);
        $app = $this->app();

        $this->assertSame([0, 1, 1, 2], [$listing->records, $listing->holdings, $listing->reports, $listing->photos]);
        $this->assertSame($listing->holdings, count($app->growerReader()->plantsHeld($listing)['items']));
        // The lists are read by their own SQL and the numbers by GrowerRepository's: the two must agree,
        // because the page gives each list the member's number as its total and does not count again.
        $this->assertSame($listing->reports, count($app->reportReader()->latestUnderNameOf(null, $member->id, $listing->reports)['items']));
        $this->assertSame($listing->photos, count($app->photoSectionReader()->topUnderNameOf(null, $member->id, $listing->photos)['items']));
    }

    public function testReportsAndPhotosOfAnEndedHoldingAreListedButNotCounted(): void
    {
        // D161 point 8.
        $member = $this->member('Past Pat');
        $held = $this->copyOf($this->plant('One'), $member);
        $ended = $this->copyOf($this->plant('Two'), $member, ['ended_date' => '2026-03']);
        foreach (['Still held report.' => $held, 'Ended holding report.' => $ended] as $body => $copyId) {
            $reportId = $this->report($member, ['growout_id' => null, 'grower_copy_id' => $copyId, 'body' => $body]);
            $this->photo($member, 'grower_copy', $copyId);
            $this->photo($member, 'report', $reportId);
        }

        $listing = $this->listing($member);
        $this->assertSame([1, 1, 2], [$listing->holdings, $listing->reports, $listing->photos], 'Not counted.');
        $this->assertSame([2, 4], [$listing->reportsListed, $listing->photosListed]);

        $app = $this->app();
        $this->assertSame(2, count($app->reportReader()->latestUnderNameOf(null, $member->id, $listing->reportsListed)['items']));
        $this->assertSame(4, count($app->photoSectionReader()->topUnderNameOf(null, $member->id, $listing->photosListed)['items']));
        $page = $this->page($member)->body();
        $this->assertTrue(str_contains($page, 'Still held report.') && str_contains($page, 'Ended holding report.'), 'Still listed.');
        $this->assertTrue(preg_match('~<dt>Reports</dt>\s*<dd>1</dd>~', $page) === 1);
        $this->assertTrue(preg_match('~<dt>Photos</dt>\s*<dd>2</dd>~', $page) === 1);
    }

    public function testALongListOfPhotosSaysHowManyTheMembersNumberCounts(): void
    {
        $member = $this->member('Snappy Sue');
        $shown = $this->copyOf($this->plant('One'), $member);
        $hidden = $this->copyOf($this->plant('Two'), $member, ['show_holder' => 0]);
        foreach (range(1, PhotoSectionReader::TOP + 2) as $number) {
            $this->photo($member, 'grower_copy', $shown);
        }
        // Not under her name, so neither counted nor listed.
        $this->photo($member, 'grower_copy', $hidden);

        $page = $this->page($member)->body();

        $this->assertSame(PhotoSectionReader::TOP + 2, $this->listing($member)->photos);
        $this->assertSame(PhotoSectionReader::TOP, preg_match_all('/id="photo-[0-9]+"/', $page));
        $this->assertTrue(str_contains($page, 'Show 2 more') && str_contains($page, 'Showing ' . PhotoSectionReader::TOP . ' of ' . (PhotoSectionReader::TOP + 2) . '.'));
    }

    // ---- "Show more"

    public function testALongSectionShowsItsFirstRowsAndMoreWhenAsked(): void
    {
        // Gus has three records; these make it RECORDS_SHOWN + 2.
        foreach (range(1, GrowerReader::RECORDS_SHOWN - 1) as $number) {
            $this->plant('Plant ' . $number);
        }
        foreach (range(1, ReportReader::LATEST + 1) as $number) {
            $this->report($this->grower, ['body' => 'Note number ' . $number . '.', 'report_date' => sprintf('2026-%02d', $number)]);
        }
        $path = GrowerListing::pathOf($this->grower->id);

        $first = $this->send('GET', $path)->body();
        $more = $this->send('GET', $path, null, [], ['records' => '2'])->body();

        $this->assertSame(GrowerReader::RECORDS_SHOWN, self::recordRows($first), 'The first ten of the twelve.');
        $this->assertSame(GrowerReader::RECORDS_SHOWN + 2, self::recordRows($more));
        $this->assertTrue(str_contains($first, 'Show 2 more') && str_contains($first, 'Showing 10 of 12.'));
        $this->assertTrue(str_contains($first, $path . '?records=2#records'));
        $this->assertTrue(str_contains($first, 'Show 1 more') && str_contains($first, 'Showing 10 of 11.'), 'The reports are cut short too.');
        $this->assertFalse(str_contains($first, 'Note number 1.'), 'The oldest note waits for "Show more".');

        $this->assertFalse(str_contains($more, 'Showing 10 of 12.'), 'Nothing more to show.');
        $this->assertTrue(str_contains($more, $path . '?reports=2&amp;records=2#reports'), 'A link to more reports keeps the records as they are.');
        $this->assertTrue(str_contains($this->send('GET', $path, null, [], ['reports' => '2'])->body(), 'Note number 1.'));
    }

    // ---- Names that link to the page

    public function testAListedGrowersNameLinksToTheirPageOnRecordPages(): void
    {
        $plant = $this->plant('Big Red');
        $copyId = (int) $this->db->fetchValue('SELECT id FROM grower_copies WHERE plant_id = ?', [$plant->id]);
        $this->report($this->grower);
        $link = 'href="/growers/' . $this->grower->id . '">Gus Grower</a>';

        // Not /plants: its "Added by" column was left out so the table fits a desktop page (D180).
        foreach (['/', '/crosses', $this->cross->path(), $this->seedCross->path(), $this->growout->path(), $plant->path(), '/copies/' . $copyId] as $path) {
            $this->assertTrue(str_contains($this->send('GET', $path)->body(), $link), "Gus's name is a link on $path.");
        }
    }

    public function testTheNameOfAMemberWhoIsNotListedIsNotALink(): void
    {
        $plant = $this->plant('Big Red');
        $this->db->run('UPDATE users SET list_on_growers = 0 WHERE id = ?', [$this->grower->id]);

        foreach (['/crosses', $this->cross->path(), $this->growout->path(), $plant->path()] as $path) {
            $page = $this->send('GET', $path)->body();

            $this->assertTrue(str_contains($page, 'Gus Grower'), 'The name stays on the record.');
            $this->assertFalse(str_contains($page, 'href="/growers/'), "No link on $path.");
        }
    }

    /** Its holder and Moderators see the name there; a link would tie the holding to the grower's page. */
    public function testANameOnAHoldingThatHidesItIsNeverALink(): void
    {
        $member = $this->member('Hidden Hal');
        $this->copyOf($this->plant('Listed For This'), $member);
        $copyId = $this->copyOf($this->plant('Hidden Plant'), $member, ['show_holder' => 0]);
        $this->photo($member, 'grower_copy', $copyId);
        $this->report($member, ['growout_id' => null, 'grower_copy_id' => $copyId]);
        $link = 'href="/growers/' . $member->id . '"';

        foreach ([$this->moderator, $member] as $viewer) {
            $page = $this->send('GET', '/copies/' . $copyId, $viewer)->body();

            $this->assertTrue(str_contains($page, 'Hidden Hal'), 'They do see the name.');
            $this->assertFalse(str_contains($page, $link));
        }
        $this->assertFalse(str_contains($this->send('GET', '/copies/' . $copyId)->body(), 'Hidden Hal'), 'A visitor does not.');
    }

    public function testATypedNameIsNotALink(): void
    {
        $this->db->run("UPDATE growouts SET grower_user_id = NULL, grower_name = 'Typed Tom' WHERE id = ?", [$this->growout->id]);

        $page = $this->send('GET', $this->growout->path())->body();

        $this->assertTrue(str_contains($page, '<dd>Typed Tom</dd>'));
    }

    public function testWhetherAMembersNameLinksIsAskedOnceInARequest(): void
    {
        $links = new GrowerLinks(new GrowerRepository($this->db));

        $this->assertSame('/growers/' . $this->grower->id, $links->pathFor($this->grower->id));
        $this->assertSame(null, $links->pathFor($this->otherGrower->id));

        // Listed after the first question: the answer for this request stays as it was, with no second read.
        $this->copyOf($this->plant('Big Red'), $this->otherGrower);
        $this->assertSame(null, $links->pathFor($this->otherGrower->id));
        $this->assertSame('/growers/' . $this->otherGrower->id, (new GrowerLinks(new GrowerRepository($this->db)))->pathFor($this->otherGrower->id));
    }

    // ---- Helpers

    /** The member's own page, as $viewer (nobody: a visitor) is given it. */
    private function page(User $member, ?User $viewer = null): \SarrSelectReg\Core\Response
    {
        return $this->send('GET', GrowerListing::pathOf($member->id), $viewer);
    }

    /** How many rows the "Records added" table of a page has. */
    private static function recordRows(string $page): int
    {
        return (int) preg_match_all('#<td class="nowrap">(Directional Cross|Seed Cross|Growout|Plant)</td>#', $page);
    }

    /** The member as the Growers pages show them; fails when they are not listed. */
    private function listing(User $member): GrowerListing
    {
        return $this->app()->growerReader()->find($member->id) ?? throw new \LogicException($member->displayName . ' is not listed.');
    }

    // ---- On a phone (R2-7), wave 5 batch X2, D188

    public function testTheTablesAreMarkedUpForTheirPhoneBlocks(): void
    {
        $plant = $this->plant('Shown Plant');
        $member = $this->member('Holly Holder');
        $copy = $this->copyOf($plant, $member);

        $page = $this->page($this->grower)->body();
        $this->assertTrue(str_contains($page, '<table class="table list-blocks">'), 'Records added.');
        $this->assertTrue(str_contains($page, '<td class="nowrap list-blocks__title"><a href="' . $this->growout->path() . '">'), 'The ID names the block, though Kind comes first.');
        $this->assertTrue(str_contains($page, '<td class="nowrap" data-label="Added">'));

        $held = $this->page($member)->body();
        $this->assertTrue(str_contains($held, '<td class="nowrap list-blocks__title"><a href="' . $plant->path() . '">'));
        $this->assertTrue(str_contains($held, '<td class="nowrap list-blocks__main"><a href="/copies/' . $copy . '"'), '"Their record" shares the ID\'s line.');
    }
}
