<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Audit;

use SarrSelectReg\Audit\ChangeLogEntry;
use SarrSelectReg\Audit\ChangeLogFilter;
use SarrSelectReg\Audit\ChangeLogReader;
use SarrSelectReg\Audit\ChangeLogRepository;
use SarrSelectReg\Audit\FieldWords;
use SarrSelectReg\Audit\LoggedKind;
use SarrSelectReg\Core\LocalTime;
use SarrSelectReg\Fields\RecordType;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * The change-log pages (D141): the whole log for Admins, the history of one
 * record for Moderators and Admins, the filters, the paging and the links.
 *
 * The set-up leaves three entries, all by $grower: the Directional Cross, the
 * Seed Cross and the Growout being added. Further entries are written
 * straight into the table so each test chooses their time and author.
 */
final class ChangeLogPagesTest extends ControllerTestCase
{
    private ChangeLogReader $reader;

    public function setUp(): void
    {
        parent::setUp();
        $this->reader = new ChangeLogReader(new ChangeLogRepository($this->db));
    }

    public function testOnlyAdminsOpenTheWholeLog(): void
    {
        $this->assertRedirect(
            $this->send('GET', '/admin/change-log'),
            '/sign-in?' . http_build_query(['next' => '/admin/change-log'])
        );
        $this->assertSame(403, $this->send('GET', '/admin/change-log', $this->grower)->status());
        $this->assertSame(403, $this->send('GET', '/admin/change-log', $this->moderator)->status());

        $page = $this->send('GET', '/admin/change-log', $this->admin);
        $this->assertSame(200, $page->status());
        $this->assertTrue(str_contains($page->body(), '3 entries.'));
    }

    public function testTheHistoryOfARecordIsForModeratorsAndAdmins(): void
    {
        $path = LoggedKind::DirectionalCross->historyPathOf($this->cross->id);
        $this->assertSame('/history/directional-cross/' . $this->cross->id, $path);

        $this->assertRedirect($this->send('GET', $path), '/sign-in?' . http_build_query(['next' => $path]));
        $this->assertSame(403, $this->send('GET', $path, $this->grower)->status(), 'Not for the record\'s own member either.');

        foreach ([$this->moderator, $this->admin] as $viewer) {
            $page = $this->send('GET', $path, $viewer);
            $this->assertSame(200, $page->status(), $viewer->role->value);
            $this->assertTrue(str_contains($page->body(), 'History of ' . $this->cross->code()));
            $this->assertTrue(str_contains($page->body(), 'Gus Grower'));
            // Only an Admin is offered the way back to the whole log.
            $this->assertSame($viewer->isAdmin(), str_contains($page->body(), 'href="/admin/change-log"'));
        }
    }

    public function testTheHistoryOfAnAccountOrASettingIsForAdminsOnly(): void
    {
        $field = $this->makeField(RecordType::Plant, 'Pitcher colour', 'short_text');
        $paths = [
            LoggedKind::User->historyPathOf($this->grower->id),
            LoggedKind::FieldDefinition->historyPathOf($field->id),
            LoggedKind::OptionList->historyPathOf(1),
            LoggedKind::OptionItem->historyPathOf(1),
        ];

        foreach ($paths as $path) {
            $this->assertSame(403, $this->send('GET', $path, $this->moderator)->status(), "$path as a Moderator");
            $this->assertSame(403, $this->send('GET', $path, $this->grower)->status(), "$path as a Grower");
            $this->assertSame(200, $this->send('GET', $path, $this->admin)->status(), "$path as an Admin");
        }
    }

    public function testAnUnknownKindOrNumberIsNotFound(): void
    {
        $this->assertSame(404, $this->send('GET', '/history/teapot/1', $this->admin)->status());
        $this->assertSame(404, $this->send('GET', '/history/plant/abc', $this->admin)->status());
        $this->assertSame(404, $this->send('GET', '/history/plant/0', $this->admin)->status());
        // A number followed by a line break is not a number.
        $this->assertSame(404, $this->send('GET', "/history/plant/999\n", $this->admin)->status());

        // A record nothing was logged about has an empty history, not an error.
        $page = $this->send('GET', '/history/plant/999', $this->admin);
        $this->assertSame(200, $page->status());
        $this->assertTrue(str_contains($page->body(), 'No change to this record has been logged.'));
    }

    public function testEachFilterNarrowsTheList(): void
    {
        $this->log(['user_id' => $this->moderator->id, 'action' => 'moderator_edit', 'entity_type' => 'plant', 'entity_id' => 7]);
        $this->log(['user_id' => null, 'action' => 'create', 'entity_type' => 'user', 'entity_id' => $this->admin->id]);
        $this->log(['user_id' => $this->moderator->id, 'action' => 'edit', 'entity_type' => 'photo', 'entity_id' => 4]);

        $this->assertSame(6, $this->countFor([]));
        $this->assertSame(3, $this->countFor(['member' => (string) $this->grower->id]));
        $this->assertSame(2, $this->countFor(['member' => (string) $this->moderator->id]));
        $this->assertSame(1, $this->countFor(['member' => ChangeLogFilter::TOOL]));
        $this->assertSame(1, $this->countFor(['kind' => 'plant']));
        $this->assertSame(1, $this->countFor(['kind' => 'growout']));
        $this->assertSame(4, $this->countFor(['action' => 'create']));
        $this->assertSame(1, $this->countFor(['action' => 'moderator_edit']));
        $this->assertSame(1, $this->countFor(['member' => (string) $this->moderator->id, 'kind' => 'photo', 'action' => 'edit']));
        $this->assertSame(0, $this->countFor(['member' => (string) $this->grower->id, 'kind' => 'photo']));

        // Something that makes no sense does not narrow the list.
        $this->assertSame(6, $this->countFor(['member' => 'x', 'kind' => 'teapot', 'action' => 'DROP TABLE', 'from' => '2026-02-31']));

        // The same through the page, which also keeps what was chosen in the form.
        $page = $this->send('GET', '/admin/change-log', $this->admin, [], ['kind' => 'plant'])->body();
        $this->assertTrue(str_contains($page, '1 entry matches.'));
        $this->assertTrue(str_contains($page, '<option value="plant" selected>'));
        $this->assertTrue(str_contains($page, 'moderator edit'));
        $this->assertFalse(str_contains($page, $this->cross->code()));
    }

    public function testTheDatesAreDaysInTheViewersTimeZone(): void
    {
        $this->db->run('DELETE FROM change_log');
        // In Los Angeles (UTC-8 in December) the three are late on the 4th,
        // just after midnight on the 5th, and late on the 5th.
        $this->log(['created_at' => '2026-12-05 07:59:59', 'note' => 'late on the 4th']);
        $this->log(['created_at' => '2026-12-05 08:00:00', 'note' => 'first thing on the 5th']);
        $this->log(['created_at' => '2026-12-06 07:59:59', 'note' => 'last thing on the 5th']);

        $this->assertSame(2, $this->countFor(['from' => '2026-12-05']));
        $this->assertSame(1, $this->countFor(['to' => '2026-12-04']));
        $this->assertSame(2, $this->countFor(['from' => '2026-12-05', 'to' => '2026-12-05']));
        $this->assertSame(0, $this->countFor(['from' => '2026-12-06']));

        // In UTC the same day holds other entries.
        $utc = ChangeLogFilter::fromQuery(['from' => '2026-12-05', 'to' => '2026-12-05'], new LocalTime('UTC'));
        $this->assertSame(2, $this->reader->page($utc, 1)['pagination']->total);
        $this->assertSame(
            ['first thing on the 5th', 'late on the 4th'],
            array_map(static fn (ChangeLogEntry $entry): ?string => $entry->note, $this->reader->page($utc, 1)['entries'])
        );

        // The page shows the time in the Admin's zone (the site default here).
        $page = $this->send('GET', '/admin/change-log', $this->admin, [], ['from' => '2026-12-05', 'to' => '2026-12-05'])->body();
        $this->assertTrue(str_contains($page, '2026-12-05 00:00 PST'));
        $this->assertTrue(str_contains($page, '2026-12-05 23:59 PST'));
        $this->assertFalse(str_contains($page, 'late on the 4th'));
        $this->assertTrue(str_contains($page, 'name="from" id="log-from" value="2026-12-05"'));
    }

    public function testTheListIsNewestFirstAPageAtATime(): void
    {
        for ($number = 1; $number <= 120; $number++) {
            $this->log(['entity_type' => 'photo', 'entity_id' => $number, 'note' => 'photo number ' . $number]);
        }
        $filter = ChangeLogFilter::fromQuery(['kind' => 'photo'], new LocalTime('UTC'));

        $first = $this->reader->page($filter, 1);
        $this->assertSame(120, $first['pagination']->total);
        $this->assertSame(3, $first['pagination']->pageCount);
        $this->assertSame(ChangeLogReader::PER_PAGE, count($first['entries']));
        $this->assertSame('photo number 120', $first['entries'][0]->note);
        $this->assertSame('photo number 71', $first['entries'][49]->note);

        $last = $this->reader->page($filter, 3);
        $this->assertSame(20, count($last['entries']));
        $this->assertSame('photo number 1', $last['entries'][19]->note);

        // The links to the other pages keep the filter.
        $page = $this->send('GET', '/admin/change-log', $this->admin, [], ['kind' => 'photo', 'page' => '2'])->body();
        $this->assertTrue(str_contains($page, 'Page 2 of 3'));
        $this->assertTrue(str_contains($page, 'href="/admin/change-log?kind=photo"'), 'Previous: page 1 has no page number.');
        $this->assertTrue(str_contains($page, 'href="/admin/change-log?kind=photo&amp;page=3"'));
        $this->assertTrue(str_contains($page, 'photo number 70'));
        $this->assertFalse(str_contains($page, 'photo number 71<'));

        // A record's history is paged the same way.
        for ($number = 1; $number <= 60; $number++) {
            $this->log(['entity_type' => 'plant', 'entity_id' => 5, 'note' => 'plant change ' . $number]);
        }
        $history = $this->send('GET', '/history/plant/5', $this->moderator, [], ['page' => '2'])->body();
        $this->assertTrue(str_contains($history, 'Page 2 of 2'));
        $this->assertTrue(str_contains($history, 'plant change 10<'));
        $this->assertTrue(str_contains($history, 'href="/history/plant/5"'));
    }

    public function testEachRowSaysWhoAndLinksToTheRecord(): void
    {
        $field = $this->makeField(RecordType::Plant, 'Pitcher colour', 'short_text');
        $gone = $this->makeField(RecordType::Plant, 'Mistake', 'short_text');
        $this->fields->delete($this->admin, $gone->id);
        $this->log(['user_id' => null, 'action' => 'create', 'entity_type' => 'user', 'entity_id' => $this->moderator->id]);
        $this->log(['entity_type' => 'plant', 'entity_id' => 17, 'field' => 'name', 'old_value' => 'Old <b>name</b>', 'new_value' => 'New name']);
        $this->log(['entity_type' => 'grower_copy', 'entity_id' => 3]);
        $this->log(['entity_type' => 'photo', 'entity_id' => 4]);
        $this->log(['entity_type' => 'stage_request', 'entity_id' => 5]);
        $this->log(['entity_type' => 'report', 'entity_id' => 6]);
        $this->log(['entity_type' => 'something_new', 'entity_id' => 8]);

        $page = $this->send('GET', '/admin/change-log', $this->admin)->body();

        // Every kind of record with a page of its own is linked to it.
        $links = [
            '/crosses/DC-000001' => 'DC-000001', '/seed-crosses/SC-000001' => 'SC-000001', '/growouts/GO-000001' => 'GO-000001',
            '/plants/SARR-000017' => 'SARR-000017', '/copies/3' => 'Collection record 3', '/photos/4/view' => 'Photo 4',
            '/requests/5' => 'Request 5', '/admin/field/' . $field->id => 'Pitcher colour',
        ];
        foreach ($links as $path => $name) {
            $this->assertTrue(str_contains($page, '<a href="' . $path . '">' . $name . '</a>'), "$name links to $path");
        }

        // A kind with no page is named without a link; so is a field that was deleted.
        $this->assertTrue(str_contains($page, 'Grow report or note 6'));
        $this->assertFalse(str_contains($page, 'href="/reports/6'));
        $this->assertFalse(str_contains($page, 'href="/admin/field/' . $gone->id . '"'));
        $this->assertTrue(str_contains($page, 'Custom field ' . $gone->id));
        // A kind this code does not know is still listed.
        $this->assertTrue(str_contains($page, 'something_new 8'));

        // An account is named, and every known record has its history one click away.
        $this->assertTrue(str_contains($page, 'Mo Moderator'));
        $this->assertTrue(str_contains($page, 'href="/history/user/' . $this->moderator->id . '"'));
        $this->assertTrue(str_contains($page, 'href="/history/plant/17"'));

        // Nobody signed in made the first of them.
        $this->assertTrue(str_contains($page, '<em>command-line tool</em>'));
        // Values are shown as text, never as HTML.
        $this->assertTrue(str_contains($page, 'Old &lt;b&gt;name&lt;/b&gt;'));
        $this->assertTrue(str_contains($page, 'New name'));
    }

    public function testRecordPagesOfferTheHistoryToThoseWhoMayReadIt(): void
    {
        $crossPage = $this->cross->path();
        $link = 'href="/history/directional-cross/' . $this->cross->id . '"';

        $this->assertFalse(str_contains($this->send('GET', $crossPage)->body(), $link), 'a visitor');
        $this->assertFalse(str_contains($this->send('GET', $crossPage, $this->grower)->body(), $link), 'its own member');
        $this->assertTrue(str_contains($this->send('GET', $crossPage, $this->moderator)->body(), $link), 'a Moderator');
        $this->assertTrue(str_contains($this->send('GET', $crossPage, $this->admin)->body(), $link), 'an Admin');

        $this->assertTrue(str_contains(
            $this->send('GET', $this->seedCross->path(), $this->moderator)->body(),
            'href="/history/seed-cross/' . $this->seedCross->id . '"'
        ));
        $this->assertTrue(str_contains(
            $this->send('GET', $this->growout->path(), $this->moderator)->body(),
            'href="/history/growout/' . $this->growout->id . '"'
        ));
        $this->assertTrue(str_contains(
            $this->send('GET', '/admin/users', $this->admin)->body(),
            'href="/history/user/' . $this->grower->id . '"'
        ));
    }

    public function testTheAdminHomeAndMenuLeadToTheLog(): void
    {
        $home = $this->send('GET', '/admin', $this->admin)->body();
        $this->assertTrue(str_contains($home, '<h2><a href="/admin/change-log">Change log</a></h2>'));
        $this->assertTrue(str_contains($home, '3 entries'));

        $log = $this->send('GET', '/admin/change-log', $this->admin)->body();
        $this->assertTrue(str_contains($log, 'class="sub-nav__link is-current"'));
        $this->assertTrue(str_contains($log, 'aria-current="page">Change log</a>'));
    }

    public function testTheHistoryNamesEachFieldInPlainWords(): void
    {
        // Old rows keep the column names they were written with; the page puts them into words.
        foreach (['species_share:Flava', 'trait:Lidless', 'species_or_hybrid', 'receipt 4: received_as', 'hybrid_class', 'custom:wild_locale'] as $field) {
            $this->log(['entity_type' => 'plant', 'entity_id' => 21, 'field' => $field, 'new_value' => 'x']);
        }

        $history = $this->send('GET', '/history/plant/21', $this->moderator)->body();
        foreach (['<td>Flava share</td>', '<td>Trait: Lidless</td>', '<td>Species or hybrid</td>', '<td>Receipt 4: received as</td>', '<td>Hybrid class</td>', '<td>Custom field: wild locale</td>'] as $words) {
            $this->assertTrue(str_contains($history, $words), $words);
        }
        $this->assertFalse(str_contains($history, 'species_share:'), 'No column name is shown.');
    }

    public function testFieldWordsMakesPlainWordsOfEveryKindOfName(): void
    {
        $this->assertSame('Flava share', FieldWords::of('species_share:Flava'));
        $this->assertSame('Rubra Alabamensis share', FieldWords::of('species_share:Rubra Alabamensis'));
        $this->assertSame('Trait: Lidless', FieldWords::of('trait:Lidless'));
        $this->assertSame('Species or hybrid', FieldWords::of('species_or_hybrid'));
        $this->assertSame('Receipt 4', FieldWords::of('receipt 4'));
        $this->assertSame('Receipt 4: received as', FieldWords::of('receipt 4: received_as'));
        $this->assertSame('Receipt 12: from user', FieldWords::of('receipt 12: from_user_id'));
        $this->assertSame('From user', FieldWords::of('from_user_id'));
        $this->assertSame('Received', FieldWords::of('acquired_date'));
        $this->assertSame('Name', FieldWords::of('name'));
    }

    /**
     * How many entries the filter in an address finds, for a viewer in Los Angeles.
     *
     * @param array<string, string> $query
     */
    private function countFor(array $query): int
    {
        $filter = ChangeLogFilter::fromQuery($query, new LocalTime('America/Los_Angeles'));

        return $this->reader->page($filter, 1)['pagination']->total;
    }

    /**
     * Write one entry straight into the table; by default an edit of plant 1 by $grower.
     *
     * @param array<string, mixed> $columns
     */
    private function log(array $columns): void
    {
        $this->db->insert('change_log', $columns + [
            'user_id'     => $this->grower->id,
            'action'      => 'edit',
            'entity_type' => 'plant',
            'entity_id'   => 1,
            'created_at'  => '2026-12-01 12:00:00',
        ]);
    }
}
