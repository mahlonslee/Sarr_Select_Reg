<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Corrections;

use SarrSelectReg\Users\User;

/**
 * The pages of suggested corrections (DECISIONS D162; build step 2 of
 * docs/SUGGEST_CORRECTION_PLAN.md): who sees the link and the open
 * suggestions on the four record pages, the form, and one suggestion's page.
 * The POST actions, the review queue and the menu counts are in
 * CorrectionActionPageTest.
 *
 * SARR-000001, DC-000001, SC-000001 and GO-000001 were all added by $grower,
 * their creator; $otherGrower and $thirdGrower cannot edit them.
 */
final class CorrectionPageTest extends CorrectionTestCase
{
    private const RECORD_PAGES = ['/plants/SARR-000001', '/crosses/DC-000001', '/seed-crosses/SC-000001', '/growouts/GO-000001'];

    public function testTheLinkIsShownOnlyToASignedInMemberWhoCannotEditTheRecord(): void
    {
        foreach (self::RECORD_PAGES as $path) {
            $this->assertTrue($this->showsSuggestLink($path, $this->otherGrower), "$path: a member who cannot edit it");
            $this->assertFalse($this->showsSuggestLink($path, null), "$path: a visitor");
            $this->assertFalse($this->showsSuggestLink($path, $this->grower), "$path: its creator edits it");
            $this->assertFalse($this->showsSuggestLink($path, $this->moderator), "$path: a Moderator edits it");
        }
        // Each link names its record.
        $page = $this->send('GET', '/growouts/GO-000001', $this->otherGrower)->body();
        $this->assertTrue(str_contains($page, '/corrections/new?kind=growout&amp;id=' . $this->growout->id));
    }

    public function testTheOpenSuggestionsAreListedForTheCreatorModeratorsAndTheSuggesterOnly(): void
    {
        $made = $this->suggestName();
        $link = '/corrections/' . $made->id;

        $creator = $this->send('GET', '/plants/SARR-000001', $this->grower)->body();
        $this->assertTrue(str_contains($creator, '1 suggested correction waits for a decision'));
        $this->assertTrue(str_contains($creator, $link));
        $this->assertTrue(str_contains($this->send('GET', '/plants/SARR-000001', $this->admin)->body(), $link));
        $this->assertTrue(str_contains($this->send('GET', '/plants/SARR-000001', $this->moderator)->body(), $link));

        $suggester = $this->send('GET', '/plants/SARR-000001', $this->otherGrower)->body();
        $this->assertTrue(str_contains($suggester, 'Your open suggestion about this record') && str_contains($suggester, $link));

        // Nobody else learns that a suggestion exists (D162 (4a)), though they may make their own.
        $third = $this->send('GET', '/plants/SARR-000001', $this->thirdGrower)->body();
        $this->assertFalse(str_contains($third, $link));
        $this->assertTrue($this->showsSuggestLink('/plants/SARR-000001', $this->thirdGrower));
        $this->assertFalse(str_contains($this->send('GET', '/plants/SARR-000001')->body(), $link));

        // Once decided it is no longer listed on the record.
        $this->corrections->acceptAlreadyDone($this->grower, $made->id);
        $this->assertFalse(str_contains($this->send('GET', '/plants/SARR-000001', $this->grower)->body(), $link));
    }

    public function testTheFormOffersTheRecordsFieldsWithTheirValuesNow(): void
    {
        $page = $this->send('GET', '/corrections/new', $this->otherGrower, [], ['kind' => 'plant', 'id' => (string) $this->plant->id]);

        $this->assertSame(200, $page->status());
        $body = $page->body();
        $this->assertTrue(str_contains($body, 'Suggest a correction: Plant SARR-000001 · Big Red'));
        $this->assertTrue(str_contains($body, 'value="name"') && str_contains($body, '(now: Big Red)'));
        $this->assertTrue(str_contains($body, 'value="other"') && str_contains($body, 'Something else'));
        $this->assertTrue(str_contains($body, 'name="kind" value="plant"'));
        $this->assertTrue(str_contains($body, 'noindex'), 'No page of suggestions is indexed.');

        // ?field= chooses the field.
        $chosen = $this->send('GET', '/corrections/new', $this->otherGrower, [], ['kind' => 'directional-cross', 'id' => (string) $this->cross->id, 'field' => 'pod_parent']);
        $this->assertTrue(str_contains($chosen->body(), 'value="pod_parent" selected'));
    }

    public function testTheFormSaysWhyWhenTheMemberMayNotSuggest(): void
    {
        $query = ['kind' => 'plant', 'id' => (string) $this->plant->id];

        $creator = $this->send('GET', '/corrections/new', $this->grower, [], $query);
        $this->assertSame(403, $creator->status());
        $this->assertTrue(str_contains($creator->body(), 'You can edit this record yourself'));
        $this->assertFalse(str_contains($creator->body(), 'name="field_key"'), 'No form.');
        $this->assertTrue(str_contains($creator->body(), '/plants/SARR-000001/edit'));

        $this->assertRedirect($this->send('GET', '/corrections/new', null, [], $query), '/sign-in?' . http_build_query(['next' => '/corrections/new?' . http_build_query($query)]));
        $this->assertSame(404, $this->send('GET', '/corrections/new', $this->otherGrower, [], ['kind' => 'photo', 'id' => '1'])->status());
        $this->assertSame(404, $this->send('GET', '/corrections/new', $this->otherGrower, [], ['kind' => 'plant', 'id' => '999'])->status());
        $this->assertSame(404, $this->send('GET', '/corrections/new', $this->otherGrower, [], ['kind' => 'plant', 'id' => 'x'])->status());
    }

    public function testSendingTheFormMakesTheSuggestionAndShowsIt(): void
    {
        $response = $this->send('POST', '/corrections/new', $this->otherGrower, [
            'kind' => 'seed-cross', 'id' => (string) $this->seedCross->id, 'field_key' => 'seed_count',
            'suggested_value' => '120', 'reason' => 'I counted the packet I was sent.',
        ]);

        $made = $this->reader->mine($this->otherGrower)[0];
        $this->assertRedirect($response, '/corrections/' . $made->id);
        $this->assertSame('seed_count', $made->fieldKey);
        $this->assertSame('120', $made->suggestedValue);
        $this->assertSame(['create'], $this->loggedActions());
    }

    public function testTheListsOfSuggestionsAreMarkedUpForAPhonesBlocks(): void
    {
        $this->send('POST', '/corrections/new', $this->otherGrower, [
            'kind' => 'seed-cross', 'id' => (string) $this->seedCross->id, 'field_key' => 'seed_count',
            'suggested_value' => '120', 'reason' => 'I counted the packet I was sent.',
        ]);

        foreach (['/my/suggestions' => $this->otherGrower, '/reviews' => $this->moderator] as $path => $user) {
            $page = $this->send('GET', $path, $user)->body();
            $this->assertTrue(str_contains($page, '<table class="table list-blocks suggestion-list">'), $path);
            $this->assertTrue(str_contains($page, '<td data-label="Suggested">120</td>'), "$path: a cell names its column.");
        }
        // Only beside a note does a tablet's table leave the date out (D226): Reviews has no note.
        $this->assertTrue(str_contains($this->send('GET', '/my/suggestions', $this->otherGrower)->body(), 'suggestion-list__made'));
        $this->assertFalse(str_contains($this->send('GET', '/reviews', $this->moderator)->body(), 'suggestion-list__made'));
    }

    public function testARefusedSuggestionKeepsWhatWasTyped(): void
    {
        $response = $this->send('POST', '/corrections/new', $this->otherGrower, [
            'kind' => 'plant', 'id' => (string) $this->plant->id, 'field_key' => 'name',
            'suggested_value' => 'Big Red Sunset', 'reason' => 'Short',
        ]);

        $this->assertSame(422, $response->status());
        $this->assertTrue(str_contains($response->body(), 'Say why, in 10 to 1000 characters.'));
        $this->assertTrue(str_contains($response->body(), 'Big Red Sunset'));
        $this->assertTrue(str_contains($response->body(), 'value="name" selected'));
        $this->assertSame([], $this->reader->mine($this->otherGrower));

        // A second open suggestion about the same field is refused with the number of the first.
        $first = $this->suggestName();
        $again = $this->send('POST', '/corrections/new', $this->otherGrower, [
            'kind' => 'plant', 'id' => (string) $this->plant->id, 'field_key' => 'name',
            'suggested_value' => 'Big Red Dawn', 'reason' => 'The label on the pot says so.',
        ]);
        $this->assertSame(422, $again->status());
        $this->assertTrue(str_contains($again->body(), "(suggestion {$first->id})"));

        // The creator cannot send it either (no form is shown to them, and the service refuses).
        $creator = $this->send('POST', '/corrections/new', $this->grower, [
            'kind' => 'plant', 'id' => (string) $this->plant->id, 'field_key' => 'name',
            'suggested_value' => 'Other', 'reason' => 'The label on the pot says so.',
        ]);
        $this->assertSame(403, $creator->status());
    }

    public function testASuggestionsPageIsSeenOnlyByTheSuggesterTheCreatorAndModerators(): void
    {
        $made = $this->suggestName();
        $path = $made->path();

        foreach ([$this->otherGrower, $this->grower, $this->moderator, $this->admin] as $user) {
            $page = $this->send('GET', $path, $user);
            $this->assertSame(200, $page->status(), $user->displayName);
            $this->assertTrue(str_contains($page->body(), 'Big Red Sunset') && str_contains($page->body(), 'The label on the pot says so.'));
            $this->assertTrue(str_contains($page->body(), 'noindex'));
        }
        $this->assertSame(404, $this->send('GET', $path, $this->thirdGrower)->status(), 'Its address tells nobody else it exists.');
        $this->assertSame(404, $this->send('GET', '/corrections/999', $this->otherGrower)->status());
        $this->assertRedirect($this->send('GET', $path), '/sign-in?next=%2Fcorrections%2F' . $made->id);
    }

    public function testTheSuggestionsPageShowsWhatEachPersonMayDo(): void
    {
        $made = $this->suggestName();

        $suggester = $this->send('GET', $made->path(), $this->otherGrower)->body();
        $this->assertTrue(str_contains($suggester, 'Withdraw my suggestion'));
        $this->assertFalse(str_contains($suggester, '<h2>Decide</h2>'));

        $creator = $this->send('GET', $made->path(), $this->grower)->body();
        $this->assertTrue(str_contains($creator, '<h2>Decide</h2>') && !str_contains($creator, 'Withdraw my suggestion'));
        $this->assertTrue(str_contains($creator, '/plants/SARR-000001/edit?suggestion=' . $made->id), 'Make this change: the record\'s own form.');
        $this->assertTrue(str_contains($creator, 'Accept: already corrected') && str_contains($creator, '>Decline</button>'));
        $this->assertFalse(str_contains($creator, 'Close as not a correction'), 'Only a Moderator closes one.');

        $moderator = $this->send('GET', $made->path(), $this->moderator)->body();
        $this->assertTrue(str_contains($moderator, 'Close as not a correction') && str_contains($moderator, 'your decision is final'));
    }

    public function testTheSuggestionsPageShowsTheValueThenNowAndWhoChangedItSince(): void
    {
        $made = $this->suggestName();
        $before = $this->send('GET', $made->path(), $this->grower)->body();
        $this->assertFalse(str_contains($before, 'was changed since'));

        // The creator renames the plant after the suggestion was made, a second later.
        $this->db->run("UPDATE correction_suggestions SET created_at = datetime(created_at, '-1 minute') WHERE id = ?", [$made->id]);
        $this->app()->plantService()->update($this->grower, $this->plant->id, ['name' => 'Big Red II'], []);

        $after = $this->send('GET', $made->path(), $this->moderator)->body();
        $this->assertTrue(str_contains($after, '<dt>Was (when suggested)</dt>') && str_contains($after, 'Big Red</dd>'));
        $this->assertTrue(str_contains($after, 'Big Red II'), 'The value now.');
        $this->assertTrue(str_contains($after, 'The record was changed since this was suggested, by ' . $this->grower->displayName));
    }

    public function testACreatorsDeclineIsShownWithTheModeratorsDays(): void
    {
        $made = $this->suggestName();
        $this->corrections->declineAsCreator($this->grower, $made->id, 'The pot label was wrong, not the record.');

        $moderator = $this->send('GET', $made->path(), $this->moderator)->body();
        $this->assertTrue(str_contains($moderator, "The record's creator declined it"));
        $this->assertTrue(str_contains($moderator, 'The pot label was wrong, not the record.'));
        $this->assertTrue(str_contains($moderator, 'A Moderator may still make the change until'));
        $this->assertTrue(str_contains($moderator, '<h2>Decide</h2>'));

        $creator = $this->send('GET', $made->path(), $this->grower)->body();
        $this->assertFalse(str_contains($creator, '<h2>Decide</h2>'), 'A creator has one say.');
    }

    private function showsSuggestLink(string $path, ?User $user): bool
    {
        return str_contains($this->send('GET', $path, $user)->body(), '>Suggest a correction</a>');
    }
}
