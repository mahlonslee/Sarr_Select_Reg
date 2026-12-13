<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Corrections;

use SarrSelectReg\Corrections\CorrectionTarget;
use SarrSelectReg\Stages\RequestStatus;
use SarrSelectReg\Users\Role;
use SarrSelectReg\Users\User;
use SarrSelectReg\Users\UserRepository;

/**
 * The POST actions on a suggestion's page, the review queue's section of
 * suggested corrections, "My suggestions" and the menu counts (DECISIONS
 * D162 (5a), (6a), (7a), (8); build step 2 of
 * docs/SUGGEST_CORRECTION_PLAN.md). The rules themselves are tested in
 * CorrectionServiceTest and CorrectionDecisionTest; these check that each
 * page reaches them, and refuses the wrong person and a missing form token.
 */
final class CorrectionActionPageTest extends CorrectionTestCase
{
    public function testEveryActionNeedsTheFormToken(): void
    {
        $made = $this->suggestName();
        foreach (['withdraw' => $this->otherGrower, 'accept' => $this->grower, 'decline' => $this->grower, 'close' => $this->moderator] as $action => $user) {
            $response = $this->send('POST', $made->path() . '/' . $action, $user, ['note' => 'A note long enough.'], [], false);
            $this->assertSame(400, $response->status(), $action);
        }
        $this->assertSame(400, $this->send('POST', '/corrections/new', $this->otherGrower, [
            'kind' => 'plant', 'id' => (string) $this->plant->id, 'field_key' => 'name',
            'suggested_value' => 'Big Red Dawn', 'reason' => 'The label on the pot says so.',
        ], [], false)->status());

        $this->assertSame(RequestStatus::Open, $this->reader->find($made->id)->status, 'Nothing changed.');
        $this->assertSame(['create'], $this->loggedActions());
    }

    public function testTheWrongPersonIsRefused(): void
    {
        $made = $this->suggestName();
        $note = ['note' => 'A note long enough.'];

        // A member who may not even see it: "not found", as for a suggestion that does not exist.
        foreach (['withdraw', 'accept', 'decline', 'close'] as $action) {
            $this->assertSame(404, $this->send('POST', $made->path() . '/' . $action, $this->thirdGrower, $note)->status(), $action);
        }
        // Those who may see it, but not do this.
        $this->assertSame(403, $this->send('POST', $made->path() . '/accept', $this->otherGrower, $note)->status(), 'The suggester does not accept their own.');
        $this->assertSame(403, $this->send('POST', $made->path() . '/decline', $this->otherGrower, $note)->status());
        $this->assertSame(403, $this->send('POST', $made->path() . '/close', $this->grower, $note)->status(), 'Only a Moderator closes one.');
        $this->send('POST', $made->path() . '/withdraw', $this->grower);
        $this->assertSame(RequestStatus::Open, $this->reader->find($made->id)->status, 'Only the suggester withdraws it.');

        // A visitor is sent to sign in.
        $this->assertRedirect($this->send('POST', $made->path() . '/accept', null, $note), '/sign-in?next=%2F');
        $this->assertSame(['create'], $this->loggedActions());
    }

    public function testTheSuggesterWithdrawsIt(): void
    {
        $made = $this->suggestName();

        $this->assertRedirect($this->send('POST', $made->path() . '/withdraw', $this->otherGrower), $made->path());
        $this->assertSame(RequestStatus::Withdrawn, $this->reader->find($made->id)->status);
        $this->assertFalse(str_contains($this->send('GET', $made->path(), $this->otherGrower)->body(), 'Withdraw my suggestion'));
    }

    public function testTheCreatorAcceptsItAsAlreadyCorrected(): void
    {
        $made = $this->suggestName();

        $this->assertRedirect($this->send('POST', $made->path() . '/accept', $this->grower, ['note' => '']), $made->path());
        $accepted = $this->reader->find($made->id);
        $this->assertSame(RequestStatus::Approved, $accepted->status);
        $this->assertSame($this->grower->id, $accepted->decidedBy);
        $this->assertTrue(str_contains($this->send('GET', $made->path(), $this->otherGrower)->body(), '<strong>Accepted</strong>'));
    }

    public function testADeclineNeedsANoteAndKeepsItOnTheRightForm(): void
    {
        $made = $this->suggestName();

        $refused = $this->send('POST', $made->path() . '/decline', $this->grower, ['note' => '']);
        $this->assertSame(422, $refused->status());
        $this->assertSame(1, substr_count($refused->body(), 'form-field__error'), 'The error is shown on the decline form only.');
        $this->assertSame(RequestStatus::Open, $this->reader->find($made->id)->status);

        $tooLong = str_repeat('x', 501);
        $kept = $this->send('POST', $made->path() . '/decline', $this->grower, ['note' => $tooLong])->body();
        $this->assertTrue(str_contains($kept, 'id="field-decline-note"') && str_contains($kept, $tooLong));
    }

    public function testTheCreatorsDeclineLeavesItToTheModeratorsAndTheirDeclineIsFinal(): void
    {
        $made = $this->suggestName();

        $this->send('POST', $made->path() . '/decline', $this->grower, ['note' => 'The record is right.']);
        $afterCreator = $this->reader->find($made->id);
        $this->assertSame(RequestStatus::Open, $afterCreator->status, 'Moderators may still act (D162 (6a)).');
        $this->assertTrue($afterCreator->isCreatorDeclined());
        $this->assertTrue(str_contains($this->send('GET', '/reviews', $this->moderator)->body(), $made->path()), 'Still in the queue.');

        $this->send('POST', $made->path() . '/decline', $this->moderator, ['note' => 'Agreed with the creator.']);
        $final = $this->reader->find($made->id);
        $this->assertSame(RequestStatus::Declined, $final->status);
        $this->assertSame($this->moderator->id, $final->decidedBy);
        $this->assertSame(['create', 'creator_decline', 'decline'], $this->loggedActions());
    }

    public function testAModeratorClosesOneAsNotACorrection(): void
    {
        $made = $this->suggestName();

        $this->assertSame(422, $this->send('POST', $made->path() . '/close', $this->moderator, ['note' => ''])->status());
        $this->assertRedirect($this->send('POST', $made->path() . '/close', $this->moderator, ['note' => 'Spam.']), $made->path());
        $this->assertSame(RequestStatus::Closed, $this->reader->find($made->id)->status);
        $this->assertTrue(str_contains($this->send('GET', $made->path(), $this->otherGrower)->body(), 'Why it was closed'));
    }

    public function testTheReviewQueueHasASectionOfOpenSuggestionsOldestFirst(): void
    {
        $older = $this->suggestName();
        $newer = $this->corrections->suggest($this->thirdGrower, CorrectionTarget::Growout, $this->growout->id, 'germinated', '12', 'I saw the tray myself last week.');

        $queue = $this->send('GET', '/reviews', $this->moderator)->body();
        $this->assertTrue(str_contains($queue, '<h2>Suggested corrections</h2>'));
        $this->assertTrue(strpos($queue, $older->path() . '"') < strpos($queue, $newer->path() . '"'), 'Oldest first.');
        $this->assertTrue(str_contains($queue, 'GO-000001') && str_contains($queue, 'Tess Third'));

        $this->corrections->acceptAlreadyDone($this->moderator, $older->id);
        $this->assertFalse(str_contains($this->send('GET', '/reviews', $this->moderator)->body(), $older->path() . '"'), 'A decided one leaves the queue.');
        $this->assertSame(403, $this->send('GET', '/reviews', $this->grower)->status(), 'The queue is for Moderators and Admins.');
    }

    public function testTheReviewQueueSectionIsShownTwentyAPage(): void
    {
        // 21 suggestions by members with nothing to do with the plant, one each (the 10-a-day limit is per member).
        foreach (range(1, 21) as $n) {
            $member = $this->member("Member $n");
            $this->suggestName("Name $n", $member);
        }

        $first = $this->send('GET', '/reviews', $this->moderator)->body();
        $this->assertSame(20, substr_count($first, '>Suggestion '));
        $this->assertTrue(str_contains($first, '/reviews?cpage=2'));
        $this->assertSame(1, substr_count($this->send('GET', '/reviews', $this->moderator, [], ['cpage' => '2'])->body(), '>Suggestion '));
    }

    public function testTheMenuCountsSuggestionsForThoseTheyWaitFor(): void
    {
        $menu = fn (?User $user): string => $this->send('GET', '/about', $user)->body();
        $made = $this->suggestName();

        $this->assertTrue(str_contains($menu($this->moderator), '>Reviews (1)</a>'), 'The queue counts open suggestions.');
        // "Suggestions", with what each number is (D190): one waits for the creator to decide it.
        $this->assertTrue(str_contains($menu($this->grower), '>Suggestions (1 to decide)</a>'), 'One open about a record the creator added.');
        $this->assertTrue(str_contains($menu($this->otherGrower), '>Suggestions</a>'), 'Nothing decided yet.');
        $this->assertFalse(str_contains($menu(null), '/my/suggestions'));

        $this->corrections->acceptAlreadyDone($this->grower, $made->id);
        $this->assertTrue(str_contains($menu($this->grower), '>Suggestions</a>'));
        $this->assertTrue(str_contains($menu($this->moderator), '>Reviews</a>'));
        $this->assertTrue(str_contains($menu($this->otherGrower), '>Suggestions (1 decided)</a>'), 'Decided since they last looked.');

        // Opening "Suggestions" starts the count again.
        $page = $this->send('GET', '/my/suggestions', $this->otherGrower)->body();
        $this->assertTrue(str_contains($page, '1 suggestion was decided since you last looked.'));
        $this->assertTrue(str_contains($menu($this->otherGrower), '>Suggestions</a>'));
    }

    public function testMySuggestionsListsTheMembersOwnAndThoseAboutTheirRecords(): void
    {
        $made = $this->suggestName();

        $suggester = $this->send('GET', '/my/suggestions', $this->otherGrower);
        $this->assertSame(200, $suggester->status());
        $this->assertTrue(str_contains($suggester->body(), $made->path() . '"') && str_contains($suggester->body(), 'Big Red Sunset'));
        $this->assertTrue(str_contains($suggester->body(), 'Nobody has suggested a correction to a record you added.'));

        $creator = $this->send('GET', '/my/suggestions', $this->grower)->body();
        $this->assertTrue(str_contains($creator, 'You have not suggested a correction yet.'));
        $this->assertTrue(str_contains($creator, '1 suggestion waits for your decision.') && str_contains($creator, $made->path() . '"'));
        $this->assertTrue(str_contains($creator, 'Olive Other'), 'Who suggested it.');

        $this->assertRedirect($this->send('GET', '/my/suggestions'), '/sign-in?next=%2Fmy%2Fsuggestions');
    }

    private function member(string $name): User
    {
        $users = new UserRepository($this->db);

        return $users->findById($users->create($name, strtolower(str_replace(' ', '', $name)) . '@example.org', self::unusedPasswordHash(), Role::Grower));
    }
}
