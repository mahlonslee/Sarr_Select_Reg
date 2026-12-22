<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Stages;

use SarrSelectReg\Core\Csrf;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\Stage;
use SarrSelectReg\Stages\RequestStatus;
use SarrSelectReg\Stages\StageRequest;
use SarrSelectReg\Stages\StageRequestReader;
use SarrSelectReg\Stages\StageRequestService;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;
use SarrSelectReg\Users\User;
use SarrSelectReg\Users\UserAdminService;

/**
 * Deciding a request for Cultivar, the review queue, "My requests", and the
 * automatic closing of requests that can no longer be decided (DECISIONS
 * D83, D93, D94, D105, D106, D107, D109, D113). The rules in
 * StageRequestService, then the pages through App::handle().
 *
 * SARR-1 "Big Red" is picked out of GO-1 by $grower (Gus Grower) and made a
 * Select; $otherGrower (Olive Other) asks for Cultivar, so $moderator and
 * $admin are both free to decide.
 */
final class StageDecisionTest extends ControllerTestCase
{
    private StageRequestService $requests;
    private StageRequestReader $reader;
    private Plant $plant;
    private StageRequest $made;

    public function setUp(): void
    {
        parent::setUp();
        $this->requests = $this->app()->stageRequestService();
        $this->reader = $this->app()->stageRequestReader();
        $picked = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Big Red', 'clone_name' => 'Big Red'], []);
        $this->plant = $this->moveTo($picked, Stage::Select);
        $this->made = $this->requests->ask($this->otherGrower, $this->plant->id, 'Grown by four of us.', '');
    }

    // ---- Deciding (D83, D105, D107)

    public function testApprovingMovesThePlantAndKeepsTheRequestInItsHistory(): void
    {
        $decided = $this->requests->decide($this->moderator, $this->made->id, 'approve', "  Well documented.\r\nHeld widely.  ");

        $this->assertSame(RequestStatus::Approved, $decided->status);
        $this->assertSame(['Mo Moderator', "Well documented.\nHeld widely."], [$decided->decidedByName, $decided->decisionNote]);
        $this->assertSame(1, $decided->evidenceDecided['collections'], 'The numbers as the reviewer saw them (D107).');
        $this->assertSame(Stage::Cultivar, $this->reread($this->plant)->stage);

        $history = $this->app()->plantStageService()->history($this->plant);
        $this->assertSame([Stage::Select, Stage::Cultivar, $decided->id], [$history[0]->from, $history[0]->to, $history[0]->requestId]);
        $this->assertSame(null, $history[1]->requestId, 'Changes made by hand name no request.');
        $this->assertSame(
            [['entity_type' => 'stage_request', 'action' => 'approve', 'new_value' => 'approved'], ['entity_type' => 'plant', 'action' => 'stage', 'new_value' => 'cultivar']],
            array_reverse($this->db->fetchAll("SELECT entity_type, action, new_value FROM change_log WHERE entity_type <> 'cultivar' ORDER BY id DESC LIMIT 2"))
        );

        // Sent twice (a double click): nothing more happens.
        $this->requests->decide($this->moderator, $this->made->id, 'approve', 'Well documented.');
        $this->assertSame(2, count($this->app()->plantStageService()->history($this->plant)));
    }

    public function testDecliningLeavesThePlantWhereItIs(): void
    {
        $decided = $this->requests->decide($this->admin, $this->made->id, 'decline', 'Held in one collection only.');

        $this->assertSame(RequestStatus::Declined, $decided->status);
        $this->assertTrue($decided->evidenceDecided !== null, 'Kept for a decline too (D107).');
        $this->assertSame(Stage::Select, $this->reread($this->plant)->stage);
        $this->assertSame(1, count($this->app()->plantStageService()->history($this->plant)));
        // The next request must answer this decline (D108).
        $this->assertSame($decided->id, $this->reader->declineToAnswer($this->plant)->id);
    }

    public function testADecisionNeedsAChoiceAndANote(): void
    {
        $cases = [
            ['', 'A note.', ['decision']],
            ['open', 'A note.', ['decision']],
            ['approve', "  \n ", ['note']],
            ['decline', str_repeat('x', StageRequestService::REASON_MAX + 1), ['note']],
            ['', '', ['note', 'decision']],
        ];
        foreach ($cases as [$decision, $note, $fields]) {
            try {
                $this->requests->decide($this->moderator, $this->made->id, $decision, $note);
                $this->fail("Decision '$decision' was accepted.");
            } catch (ValidationException $error) {
                $this->assertSame($fields, array_keys($error->errors()));
            }
        }
        $this->assertTrue($this->reader->find($this->made->id)->isOpen(), 'Nothing is decided without a choice and a note.');
    }

    public function testOnlyAModeratorOrAdminWhoNeitherAskedNorAddedThePlantDecides(): void
    {
        // A member who is not a Moderator, the requester included.
        $this->assertFalse($this->reader->canDecide($this->grower, $this->made) || $this->reader->canDecide(null, $this->made));
        $this->assertThrows(HttpException::class, fn () => $this->requests->decide($this->otherGrower, $this->made->id, 'approve', 'Mine.'));
        $this->assertSame(null, $this->reader->whyNotDeciding($this->grower, $this->made), 'Said only to a Moderator or Admin.');
        $this->requests->withdraw($this->otherGrower, $this->made->id);

        // The Moderator asked: an Admin decides instead.
        $byModerator = $this->requests->ask($this->moderator, $this->plant->id, 'I have seen it.', '');
        $this->assertFalse($this->reader->canDecide($this->moderator, $byModerator));
        $this->assertTrue(str_contains((string) $this->reader->whyNotDeciding($this->moderator, $byModerator), 'You made this request'));
        $this->assertThrows(HttpException::class, fn () => $this->requests->decide($this->moderator, $byModerator->id, 'approve', 'Mine.'));
        $this->assertTrue($this->reader->canDecide($this->admin, $byModerator));
        $this->requests->withdraw($this->moderator, $byModerator->id);

        // The Admin added the plant: the Admin is kept out, the Moderator decides.
        $adminsPlant = $this->moveTo($this->app()->plantService()->createDirect($this->admin, ['name' => 'Pale One', 'clone_name' => 'Pale One', 'no_cross' => '1'], []), Stage::Select);
        $forAdminsPlant = $this->requests->ask($this->otherGrower, $adminsPlant->id, 'Worth it.', '');
        $this->assertTrue(str_contains((string) $this->reader->whyNotDeciding($this->admin, $forAdminsPlant), 'You added this plant'));
        $this->assertThrows(HttpException::class, fn () => $this->requests->decide($this->admin, $forAdminsPlant->id, 'approve', 'Mine.'));
        $this->assertSame(Stage::Select, $this->reread($adminsPlant)->stage);
        $this->assertSame(RequestStatus::Approved, $this->requests->decide($this->moderator, $forAdminsPlant->id, 'approve', 'Agreed.')->status);
    }

    public function testOnlyAnOpenRequestIsDecided(): void
    {
        $this->requests->decide($this->moderator, $this->made->id, 'decline', 'Not yet.');
        // A second reviewer a moment later, or the first changing their mind: the decision stands.
        $this->assertThrows(ValidationException::class, fn () => $this->requests->decide($this->admin, $this->made->id, 'approve', 'Yes.'));
        $this->assertThrows(ValidationException::class, fn () => $this->requests->decide($this->moderator, $this->made->id, 'approve', 'Yes after all.'));
        $this->assertSame(Stage::Select, $this->reread($this->plant)->stage);

        $withdrawn = $this->requests->ask($this->otherGrower, $this->plant->id, 'Again.', 'More growers.');
        $this->requests->withdraw($this->otherGrower, $withdrawn->id);
        $this->assertFalse($this->reader->canDecide($this->moderator, $this->reader->find($withdrawn->id)));
        $this->assertThrows(ValidationException::class, fn () => $this->requests->decide($this->moderator, $withdrawn->id, 'approve', 'Yes.'));
    }

    public function testApprovingChecksTheNameAgain(): void
    {
        // Since the request was made, another plant with the same name became a Cultivar (D105).
        $twin = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'big  RED', 'clone_name' => 'big  RED'], []);
        $this->moveTo($twin, Stage::Cultivar);

        try {
            $this->requests->decide($this->moderator, $this->made->id, 'approve', 'Agreed.');
            $this->fail('A second Cultivar of the same name was approved.');
        } catch (ValidationException $error) {
            $this->assertTrue(str_contains($error->errors()['form'], $twin->code()));
        }
        $this->assertTrue($this->reader->find($this->made->id)->isOpen());
        $this->assertSame(Stage::Select, $this->reread($this->plant)->stage);

        // Declining is not held up by the name.
        $this->assertSame(RequestStatus::Declined, $this->requests->decide($this->moderator, $this->made->id, 'decline', 'The name is taken.')->status);
    }

    // ---- Automatic closing (D94, D106, D109)

    public function testMovingThePlantByHandClosesItsRequest(): void
    {
        $this->moveTo($this->plant, Stage::Cultivar);

        $closed = $this->reader->find($this->made->id);
        $this->assertSame([RequestStatus::Closed, 'Placed directly by Ada Admin'], [$closed->status, $closed->decisionNoteShown()]);
        $this->assertSame(null, $closed->evidenceDecided, 'Nobody decided it.');
        $this->assertSame(
            [['action' => 'close', 'new_value' => 'closed', 'note' => 'Placed directly']],
            $this->db->fetchAll("SELECT action, new_value, note FROM change_log WHERE entity_type = 'stage_request' AND action = 'close'")
        );
        $this->assertThrows(ValidationException::class, fn () => $this->requests->decide($this->moderator, $this->made->id, 'approve', 'Yes.'));
    }

    public function testTheNoteFollowsTheNameOfWhoeverMovedThePlant(): void
    {
        $this->app()->plantStageService()->change($this->grower, $this->plant->id, 'candidate', 'Lost its colour');
        $page = fn (): string => $this->send('GET', $this->made->path(), $this->moderator)->body();
        $this->assertTrue(str_contains($page(), 'Placed directly by Gus Grower'));

        $this->app()->userAdminService()->close($this->admin, $this->grower->id);

        $this->assertTrue(str_contains($page(), 'Placed directly by ' . UserAdminService::CLOSED_NAME));
        $this->assertFalse(str_contains($page(), 'Gus Grower'));
        foreach (['stage_requests' => 'decision_note', 'change_log' => 'note'] as $table => $column) {
            $this->assertSame(0, (int) $this->db->fetchValue("SELECT COUNT(*) FROM $table WHERE $column LIKE '%Gus Grower%'"), $table);
        }
    }

    public function testTheMigrationTakesTheNamesOutOfOlderNotes(): void
    {
        $this->app()->plantStageService()->change($this->grower, $this->plant->id, 'candidate', 'Lost its colour');
        $note = function (string $stored): string {
            $this->db->updateById('stage_requests', $this->made->id, ['decision_note' => $stored]);
            $this->db->executeScript((string) file_get_contents(dirname(__DIR__, 2) . '/database/migrations/0053_request_notes_without_names.sql'));

            return (string) $this->reader->find($this->made->id)->decisionNote;
        };

        $this->assertSame('Placed directly', $note('Placed directly by Old Name'));
        $this->assertSame('The ICPS designation was set', $note('The ICPS designation was set by Old Name'));
        $this->assertSame('The ICPS designation was cleared', $note('The ICPS designation was cleared by Old Name'));
        $this->assertSame('The plant record was removed', $note('The plant record was removed'));
    }

    public function testTheGrowerSettingThePlantBackClosesItsRequestToo(): void
    {
        $this->app()->plantStageService()->change($this->grower, $this->plant->id, 'candidate', 'Lost its colour');

        $closed = $this->reader->find($this->made->id);
        $this->assertSame([RequestStatus::Closed, 'Placed directly by Gus Grower'], [$closed->status, $closed->decisionNoteShown()]);
        // A closed request is no decline: once it is a Select again, the next request need not say what changed.
        $this->moveTo($this->reread($this->plant), Stage::Select);
        $this->assertTrue($this->requests->ask($this->otherGrower, $this->plant->id, 'Again.', '')->isOpen());
    }

    public function testBlockingTheRequesterClosesTheirOpenRequests(): void
    {
        $other = $this->moveTo($this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Pale One', 'clone_name' => 'Pale One'], []), Stage::Select);
        $second = $this->requests->ask($this->otherGrower, $other->id, 'This one too.', '');
        $third = $this->moveTo($this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Tall One', 'clone_name' => 'Tall One'], []), Stage::Select);
        $byModerator = $this->requests->ask($this->moderator, $third->id, 'Not hers.', '');

        $this->app()->userAdminService()->block($this->admin, $this->otherGrower->id, 'Spam');

        foreach ([$this->made, $second] as $theirs) {
            $closed = $this->reader->find($theirs->id);
            $this->assertSame([RequestStatus::Closed, UserAdminService::REQUEST_CLOSED_NOTE], [$closed->status, $closed->decisionNote]);
        }
        $this->assertTrue($this->reader->find($byModerator->id)->isOpen(), 'Other members\' requests are untouched.');
        // Anyone else may ask again (D109).
        $this->assertTrue($this->requests->ask($this->moderator, $this->plant->id, 'It still deserves it.', '')->isOpen());
    }

    public function testRemovingThePlantRecordClosesItsRequest(): void
    {
        $this->app()->plantRemovalService()->remove($this->moderator, $this->plant->id, 'Entered twice');

        $closed = $this->reader->find($this->made->id);
        $this->assertSame([RequestStatus::Closed, 'The plant record was removed'], [$closed->status, $closed->decisionNote]);
        // It stays on record and can still be read (D94).
        $page = $this->send('GET', $this->made->path());
        $this->assertSame(200, $page->status());
        $this->assertTrue(str_contains($page->body(), 'The plant record was removed') && str_contains($page->body(), 'this record has been removed'));

        // Restoring the record does not reopen it, and it is no decline: anyone may simply ask again.
        $this->app()->plantRemovalService()->restore($this->moderator, $this->plant->id);
        $this->assertSame(RequestStatus::Closed, $this->reader->find($this->made->id)->status);
        $this->assertTrue($this->requests->ask($this->otherGrower, $this->plant->id, 'Again.', '')->isOpen());
    }

    public function testMergingThePlantRecordAwayClosesItsRequestAndNotTheKeptRecords(): void
    {
        $kept = $this->moveTo($this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Pale One', 'clone_name' => 'Pale One'], []), Stage::Select);
        $keptRequest = $this->requests->ask($this->otherGrower, $kept->id, 'This one too.', '');

        $this->app()->plantRemovalService()->merge($this->moderator, $this->plant->id, $kept->code(), 'Same plant');

        $closed = $this->reader->find($this->made->id);
        $this->assertSame([RequestStatus::Closed, "The plant record was merged into {$kept->code()}"], [$closed->status, $closed->decisionNote]);
        $this->assertTrue($this->reader->find($keptRequest->id)->isOpen());
        $this->assertSame(1, (int) $this->db->fetchValue("SELECT COUNT(*) FROM change_log WHERE entity_type = 'stage_request' AND action = 'close'"));
    }

    // ---- The pages

    public function testTheRequestPageOffersTheDecisionOnlyToAReviewerWhoMayDecide(): void
    {
        $path = $this->made->path();
        $decide = $path . '/decide';

        $this->assertTrue(str_contains($this->send('GET', $path, $this->moderator)->body(), $decide));
        foreach ([null, $this->grower, $this->otherGrower] as $viewer) {
            $this->assertFalse(str_contains($this->send('GET', $path, $viewer)->body(), $decide));
        }

        $this->assertSame(303, $this->send('POST', $decide, null, ['decision' => 'approve', 'note' => 'Yes.'])->status(), 'A visitor is sent to sign in.');
        $this->assertSame(403, $this->send('POST', $decide, $this->grower, ['decision' => 'approve', 'note' => 'Yes.'])->status());
        $this->assertSame(400, $this->send('POST', $decide, $this->moderator, ['decision' => 'approve', 'note' => 'Yes.'], [], false)->status(), 'No CSRF token.');
        $this->assertSame(405, $this->send('GET', $decide, $this->moderator)->status());
        $this->assertSame(404, $this->send('POST', '/requests/99/decide', $this->moderator, ['decision' => 'approve', 'note' => 'Yes.'])->status());
        $this->assertTrue($this->reader->find($this->made->id)->isOpen());

        // Opening the request, or sending the form without a choice, decides nothing; what was typed is kept.
        $refused = $this->send('POST', $decide, $this->moderator, ['note' => 'Held <b>widely</b>.']);
        $this->assertSame(422, $refused->status());
        $this->assertTrue(str_contains($refused->body(), 'Choose whether to approve or decline') && str_contains($refused->body(), 'Held &lt;b&gt;widely&lt;/b&gt;.'));
        $this->assertTrue($this->reader->find($this->made->id)->isOpen());

        $this->assertRedirect($this->send('POST', $decide, $this->moderator, ['decision' => 'approve', 'note' => 'Held <b>widely</b>.']), $path);
        $after = $this->send('GET', $path)->body();
        $this->assertTrue(str_contains($after, 'Approved') && str_contains($after, 'Mo Moderator') && str_contains($after, 'Held &lt;b&gt;widely&lt;/b&gt;.'));
        $this->assertTrue(str_contains($after, 'Evidence when it was decided') && !str_contains($after, 'Evidence today'));
        $this->assertFalse(str_contains($this->send('GET', $path, $this->admin)->body(), $decide), 'Not offered once decided.');
    }

    public function testAReviewerKeptOutOfTheDecisionIsToldWhy(): void
    {
        $this->requests->withdraw($this->otherGrower, $this->made->id);
        $own = $this->requests->ask($this->moderator, $this->plant->id, 'I have seen it.', '');

        $page = $this->send('GET', $own->path(), $this->moderator)->body();
        $this->assertTrue(str_contains($page, 'You made this request') && !str_contains($page, $own->path() . '/decide'));
        $this->assertSame(403, $this->send('POST', $own->path() . '/decide', $this->moderator, ['decision' => 'approve', 'note' => 'Yes.'])->status());
        $this->assertTrue(str_contains($this->send('GET', '/reviews', $this->moderator)->body(), 'You made this request'));
    }

    public function testThePlantPageShowsTheRequestAStageCameFromOrThatItWasPlacedDirectly(): void
    {
        $this->requests->decide($this->moderator, $this->made->id, 'approve', 'Agreed.');
        $page = $this->send('GET', $this->plant->path())->body();
        $this->assertTrue(str_contains($page, 'Request 1</a> approved'));
        $this->assertFalse(str_contains($page, 'without a request'));

        // Placed by hand: said in one line, with who and when (D113).
        $direct = $this->moveTo($this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Old Clone', 'clone_name' => 'Old Clone'], []), Stage::Cultivar);
        $page = $this->send('GET', $direct->path())->body();
        $this->assertTrue(str_contains($page, 'Placed at Cultivar directly by Ada Admin') && str_contains($page, 'without a request'));

        // Below Cultivar every stage is set by hand, so nothing is said.
        $select = $this->moveTo($this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Young One', 'clone_name' => 'Young One'], []), Stage::Select);
        $this->assertFalse(str_contains($this->send('GET', $select->path())->body(), 'without a request'));
    }

    public function testTheReviewQueueIsForModeratorsAndAdminsOldestFirst(): void
    {
        $this->assertSame(303, $this->send('GET', '/reviews')->status(), 'A visitor is sent to sign in.');
        $this->assertSame(403, $this->send('GET', '/reviews', $this->grower)->status());
        $this->assertThrows(HttpException::class, fn () => $this->reader->queue($this->otherGrower));

        $other = $this->moveTo($this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Pale One', 'clone_name' => 'Pale One'], []), Stage::Select);
        $second = $this->requests->ask($this->grower, $other->id, 'This one too.', '');
        $this->assertSame([$this->made->id, $second->id], array_map(static fn (StageRequest $row): int => $row->id, $this->reader->queue($this->moderator)['rows']));

        $queue = $this->send('GET', '/reviews', $this->moderator)->body();
        $this->assertTrue(str_contains($queue, $this->made->path() . '"') && str_contains($queue, $this->plant->code()) && str_contains($queue, 'Big Red'));
        $this->assertTrue(strpos($queue, $this->made->path() . '"') < strpos($queue, $second->path() . '"'));

        // A decided request leaves the queue.
        $this->requests->decide($this->moderator, $this->made->id, 'decline', 'Not yet.');
        $this->requests->decide($this->admin, $second->id, 'approve', 'Agreed.');
        $this->assertTrue(str_contains($this->send('GET', '/reviews', $this->admin)->body(), 'No request is waiting'));
    }

    public function testTheMenuCountsOpenRequestsForThoseWhoReviewThem(): void
    {
        $menu = fn (?User $user): string => $this->send('GET', '/about', $user)->body();

        $this->assertTrue(str_contains($menu($this->moderator), '>Reviews (1)</a>') && str_contains($menu($this->admin), '>Reviews (1)</a>'));
        $this->assertFalse(str_contains($menu($this->grower), 'Reviews') || str_contains($menu(null), 'Reviews'));
        $this->assertTrue(str_contains($menu($this->grower), '>My requests</a>') && !str_contains($menu(null), 'My requests'));

        $this->requests->decide($this->moderator, $this->made->id, 'decline', 'Not yet.');
        $this->assertTrue(str_contains($menu($this->moderator), '>Reviews</a>'), 'No number when nothing waits.');
    }

    public function testMyRequestsShowsAMembersOwnRequestsAndTheirDecisions(): void
    {
        $this->assertSame(303, $this->send('GET', '/my/requests')->status(), 'A visitor is sent to sign in.');
        $this->assertTrue(str_contains($this->send('GET', '/my/requests', $this->grower)->body(), 'You have not made a request yet.'));

        $this->requests->decide($this->moderator, $this->made->id, 'decline', 'Held in one collection only.');
        $again = $this->requests->ask($this->otherGrower, $this->plant->id, 'Again.', 'Three more growers.');

        $mine = $this->send('GET', '/my/requests', $this->otherGrower)->body();
        $this->assertTrue(str_contains($mine, 'Held in one collection only.') && str_contains($mine, 'Mo Moderator') && str_contains($mine, 'Big Red'));
        $this->assertTrue(strpos($mine, $again->path() . '"') < strpos($mine, $this->made->path() . '"'), 'Newest first.');
        $this->assertFalse(str_contains($this->send('GET', '/my/requests', $this->grower)->body(), $this->made->path()), 'Only your own.');
    }

    // ---- Refusals and repeats found in the review after Phase 7 step 4

    public function testTheSameDecisionSentTwiceIsRecordedOnce(): void
    {
        $this->requests->decide($this->moderator, $this->made->id, 'decline', 'Not yet.');
        $again = $this->requests->decide($this->moderator, $this->made->id, 'decline', 'Not yet, sent again.');

        $this->assertSame('Not yet.', $again->decisionNote, 'The first note stands.');
        $this->assertSame(1, (int) $this->db->fetchValue("SELECT COUNT(*) FROM change_log WHERE entity_type = 'stage_request' AND action = 'decline'"));
    }

    public function testAPlantNoLongerAtTheStageTheRequestStartedFromIsNotMoved(): void
    {
        // RequestCloser closes the request whenever the stage changes; this is the guard behind it (D104),
        // reached here by changing the row directly.
        $this->db->run("UPDATE plants SET stage = 'candidate' WHERE id = ?", [$this->plant->id]);
        $historyBefore = count($this->app()->plantStageService()->history($this->plant));

        $error = $this->assertThrows(ValidationException::class, fn () => $this->requests->decide($this->moderator, $this->made->id, 'approve', 'Agreed.'));
        $this->assertTrue(str_contains($error->errors()['form'], 'is no longer a Select'));
        $this->assertTrue($this->reader->find($this->made->id)->isOpen());
        $this->assertSame(Stage::Candidate, $this->reread($this->plant)->stage);
        $this->assertSame($historyBefore, count($this->app()->plantStageService()->history($this->plant)));
    }

    public function testADecisionRefusedBecauseTheRequestWasDecidedMeanwhileSaysSo(): void
    {
        $this->requests->decide($this->moderator, $this->made->id, 'decline', 'Not yet.');

        // The Admin still had the form open. It is gone from the page that comes back, so the message stands on its own.
        $refused = $this->send('POST', $this->made->path() . '/decide', $this->admin, ['decision' => 'approve', 'note' => 'Yes.']);
        $this->assertSame(422, $refused->status());
        $this->assertTrue(str_contains($refused->body(), 'This request is no longer open, so it cannot be decided.'));
        $this->assertFalse(str_contains($refused->body(), $this->made->path() . '/decide'));
    }

    public function testTakingBackAnApprovalThatWasNeverGivenAnnouncesNothing(): void
    {
        // Any signed-in member can send the address; nothing changes, so nothing is said.
        $app = $this->app($this->grower);
        $response = $app->handle(new Request('POST', $this->made->path() . '/take-back', [], [Csrf::FIELD_NAME => $app->csrf()->token()]));

        $this->assertRedirect($response, $this->made->path());
        $this->assertSame([], $app->flash()->takeAll());
        $this->assertTrue($this->reader->find($this->made->id)->isOpen());
    }

    public function testARequestStillOpensWhenItsKeptEvidenceLacksANumber(): void
    {
        // As a request made before a number was added to the evidence summary would be (D107).
        $this->db->run("UPDATE stage_requests SET evidence_asked = '{\"collections\":1}' WHERE id = ?", [$this->made->id]);
        $this->requests->decide($this->moderator, $this->made->id, 'decline', 'Not yet.');

        $page = $this->send('GET', $this->made->path());
        $this->assertSame(200, $page->status());
        $this->assertTrue(str_contains($page->body(), 'not recorded') && str_contains($page->body(), 'Evidence when it was asked'));
    }

    /** Move a plant to a stage as the site's Admin would. */
    private function moveTo(Plant $plant, Stage $stage): Plant
    {
        return $this->app()->plantStageService()->change($this->admin, $plant->id, $stage->value, 'Set up for the test');
    }

    private function reread(Plant $plant): Plant
    {
        return $this->app()->plantRepository()->find($plant->id);
    }
}
