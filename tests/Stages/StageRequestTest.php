<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Stages;

use PDOException;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\Stage;
use SarrSelectReg\Stages\RequestStatus;
use SarrSelectReg\Stages\StageRequestReader;
use SarrSelectReg\Stages\StageRequestService;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;
use SarrSelectReg\Users\UserRepository;

/**
 * Requests for a higher stage: asking and withdrawing (DECISIONS D82, D90,
 * D92, D104, D105, D107, D108). The rules in StageRequestService, then the
 * pages through App::handle(). SARR-1 "Big Red" is picked out of GO-1 by
 * $grower and made a Select.
 */
final class StageRequestTest extends ControllerTestCase
{
    private StageRequestService $requests;
    private StageRequestReader $reader;
    private Plant $plant;

    public function setUp(): void
    {
        parent::setUp();
        $this->requests = $this->app()->stageRequestService();
        $this->reader = $this->app()->stageRequestReader();
        $picked = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Big Red', 'clone_name' => 'Big Red'], []);
        $this->plant = $this->moveTo($picked, Stage::Select);
    }

    public function testAnyMemberAsksForCultivarAndTheEvidenceIsKept(): void
    {
        $made = $this->requests->ask($this->otherGrower, $this->plant->id, "  Grown by four of us.\r\nDarkest veins.  ", 'ignored');

        $this->assertTrue($made->isOpen());
        $this->assertSame([Stage::Select, Stage::Cultivar], [$made->from, $made->to]);
        $this->assertSame("Grown by four of us.\nDarkest veins.", $made->reason);
        $this->assertSame(null, $made->changedSince, 'Only kept after a decline.');
        $this->assertSame('Olive Other', $made->requestedByName);
        $this->assertSame(1, $made->evidenceAsked['collections'], 'The numbers as they stood when asked (D107).');
        $this->assertSame(3, count($made->evidenceAsked['guidelines']));
        $this->assertSame($made->id, $this->reader->open($this->plant)->id);
        // Asking does not move the plant.
        $this->assertSame(Stage::Select, $this->app()->plantRepository()->find($this->plant->id)->stage);
        $this->assertSame(
            [['action' => 'create', 'old_value' => 'select', 'new_value' => 'cultivar']],
            $this->db->fetchAll("SELECT action, old_value, new_value FROM change_log WHERE entity_type = 'stage_request'")
        );
    }

    public function testThePersonWhoAddedThePlantMayAskToo(): void
    {
        $this->assertTrue($this->requests->ask($this->grower, $this->plant->id, 'It has earned it.', '')->isOpen());
    }

    public function testCultivarIsAskedForOnlyFromSelect(): void
    {
        $candidate = $this->moveTo($this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Pale One', 'clone_name' => 'Pale One'], []), Stage::Candidate);
        $this->assertSame(null, $this->reader->target($candidate));
        $this->assertAskRefused($candidate, 'form');

        // A Registered Cultivar has no stage above it (asking from Cultivar: RegisteredCultivarRequestTest).
        $top = $this->moveTo($this->plant, Stage::RegisteredCultivar);
        $this->assertSame(null, $this->reader->target($top));
        $this->assertAskRefused($top, 'form');
        $this->assertSame(0, (int) $this->db->fetchValue('SELECT COUNT(*) FROM stage_requests'));
    }

    public function testAPlantHasOneOpenRequestAtATime(): void
    {
        $this->requests->ask($this->otherGrower, $this->plant->id, 'First.', '');

        $this->assertAskRefused($this->plant, 'form');
        // The database holds the same rule, whatever the code does.
        $this->assertThrows(PDOException::class, fn () => $this->db->insert('stage_requests', [
            'plant_id' => $this->plant->id, 'from_stage' => 'select', 'to_stage' => 'cultivar', 'reason' => 'Second.',
            'evidence_asked' => '{}', 'requested_by' => $this->moderator->id, 'created_at' => '2026-01-01 00:00:00',
        ]));
    }

    public function testThePlantNeedsANameThatNoCultivarHas(): void
    {
        $plants = $this->app()->plantService();
        $unnamed = $this->moveTo($plants->pickOut($this->grower, $this->growout->id, [], []), Stage::Select);
        $this->assertAskRefused($unnamed, 'form');

        // The same name on a plant below Cultivar is no obstacle (D20); on a Cultivar it is, however it is typed.
        $twin = $this->moveTo($plants->pickOut($this->grower, $this->growout->id, ['name' => 'big  RED', 'clone_name' => 'big  RED'], []), Stage::Select);
        $this->assertSame([], $this->reader->blockers($this->plant));
        $this->moveTo($twin, Stage::Cultivar);
        $this->assertAskRefused($this->plant, 'form');
        $this->assertTrue(str_contains($this->reader->blockers($this->plant)[0], $twin->code()));
    }

    public function testAfterADeclineTheNewRequestSaysWhatHasChanged(): void
    {
        $first = $this->requests->ask($this->otherGrower, $this->plant->id, 'First.', '');
        $this->decline($first->id, 'Held in one collection only.');
        $this->assertSame($first->id, $this->reader->declineToAnswer($this->plant)->id);

        try {
            $this->requests->ask($this->grower, $this->plant->id, 'Again.', '   ');
            $this->fail('A repeat request with nothing changed was accepted.');
        } catch (ValidationException $error) {
            $this->assertSame(['changed_since'], array_keys($error->errors()));
        }

        $second = $this->requests->ask($this->grower, $this->plant->id, 'Again.', 'Three more growers hold it now.');
        $this->assertSame('Three more growers hold it now.', $second->changedSince);
        $this->assertSame(RequestStatus::Declined, $this->reader->find($first->id)->status, 'The earlier one stays on record (D92).');
    }

    public function testAnApprovalSinceTheDeclineLeavesNothingToAnswer(): void
    {
        // Declined, asked again saying what has changed, approved: the plant is a Cultivar.
        $first = $this->requests->ask($this->otherGrower, $this->plant->id, 'First.', '');
        $this->decline($first->id, 'Held in one collection only.');
        $second = $this->requests->ask($this->otherGrower, $this->plant->id, 'Again.', 'Three more growers hold it now.');
        $this->requests->decide($this->moderator, $second->id, 'approve', 'Widely held now.');

        // An Admin moves it back to Select by hand. The old decline was answered (D122).
        $select = $this->moveTo($this->plant, Stage::Select);
        $this->assertSame(null, $this->reader->declineToAnswer($select));
        $form = $this->send('GET', $select->path() . '/requests/new', $this->otherGrower)->body();
        $this->assertFalse(str_contains($form, 'name="changed_since"'), 'The form does not ask what has changed.');

        $third = $this->requests->ask($this->otherGrower, $select->id, 'Once more.', '');
        $this->assertSame([RequestStatus::Open, null], [$third->status, $third->changedSince]);

        // A withdrawal is not a decision; a new decline is one to answer again.
        $this->requests->withdraw($this->otherGrower, $third->id);
        $this->assertSame(null, $this->reader->declineToAnswer($select));
        $fourth = $this->requests->ask($this->otherGrower, $select->id, 'Once more.', '');
        $this->decline($fourth->id, 'Still too few reports.');
        $this->assertSame($fourth->id, $this->reader->declineToAnswer($select)->id);
    }

    public function testAReasonIsRequiredAndHasALimit(): void
    {
        foreach (['', "  \n ", str_repeat('x', StageRequestService::REASON_MAX + 1)] as $reason) {
            try {
                $this->requests->ask($this->otherGrower, $this->plant->id, $reason, '');
                $this->fail('A request without a usable reason was accepted.');
            } catch (ValidationException $error) {
                $this->assertSame(['reason'], array_keys($error->errors()));
            }
        }
    }

    public function testOnlyTheRequesterWithdrawsAndOnlyWhileOpen(): void
    {
        $made = $this->requests->ask($this->otherGrower, $this->plant->id, 'Please.', '');
        $this->assertTrue($this->reader->canWithdraw($this->otherGrower, $made));
        $this->assertFalse($this->reader->canWithdraw($this->grower, $made) || $this->reader->canWithdraw(null, $made));
        $this->assertThrows(HttpException::class, fn () => $this->requests->withdraw($this->admin, $made->id));

        $withdrawn = $this->requests->withdraw($this->otherGrower, $made->id);
        $this->assertSame(RequestStatus::Withdrawn, $withdrawn->status);
        $this->assertSame('Olive Other', $withdrawn->decidedByName);
        // Sent twice (a double click): nothing more happens.
        $this->requests->withdraw($this->otherGrower, $made->id);
        $this->assertSame(1, (int) $this->db->fetchValue("SELECT COUNT(*) FROM change_log WHERE entity_type = 'stage_request' AND action = 'withdraw'"));
        $this->assertFalse($this->reader->canWithdraw($this->otherGrower, $withdrawn));

        // A withdrawn request is no decline: the next one needs no "what has changed".
        $next = $this->requests->ask($this->otherGrower, $this->plant->id, 'Now with reports.', '');
        $this->decline($next->id, 'Not yet.');
        $this->assertThrows(ValidationException::class, fn () => $this->requests->withdraw($this->otherGrower, $next->id));
    }

    public function testABlockedMemberAndARemovedPlantGetNoRequest(): void
    {
        $this->db->updateById('users', $this->otherGrower->id, ['is_blocked' => true]);
        $blocked = (new UserRepository($this->db))->findById($this->otherGrower->id);
        $this->assertThrows(HttpException::class, fn () => $this->requests->ask($blocked, $this->plant->id, 'Please.', ''));

        $this->app()->plantRemovalService()->remove($this->moderator, $this->plant->id, 'Entered twice');
        $this->assertAskRefused($this->app()->plantRepository()->find($this->plant->id), 'form');
    }

    public function testThePlantPageOffersTheRequestAndThenShowsIt(): void
    {
        $path = $this->plant->path();
        $ask = $path . '/requests/new';

        $this->assertTrue(str_contains($this->send('GET', $path)->body(), 'Sign in to ask for it.'));
        $this->assertFalse(str_contains($this->send('GET', $path)->body(), $ask));
        $this->assertTrue(str_contains($this->send('GET', $path, $this->otherGrower)->body(), $ask));

        $form = $this->send('GET', $ask, $this->otherGrower)->body();
        $this->assertTrue(str_contains($form, 'name="reason"') && str_contains($form, 'Guidelines for a Cultivar'));
        $this->assertFalse(str_contains($form, 'name="changed_since"'));

        $this->assertRedirect($this->send('POST', $ask, $this->otherGrower, ['reason' => 'Four growers <b>agree</b>.']), '/requests/1');

        $page = $this->send('GET', $path)->body();
        $this->assertTrue(str_contains($page, 'Request in progress') && str_contains($page, '/requests/1'));
        $this->assertFalse(str_contains($this->send('GET', $path, $this->moderator)->body(), $ask), 'Not offered while one is open.');
        $blockedForm = $this->send('GET', $ask, $this->moderator)->body();
        $this->assertTrue(str_contains($blockedForm, 'already has an open request') && !str_contains($blockedForm, 'name="reason"'));
    }

    public function testTheRequestPageIsOpenToEveryoneAndOnlyTheRequesterWithdraws(): void
    {
        $made = $this->requests->ask($this->otherGrower, $this->plant->id, 'Four growers <b>agree</b>.', '');
        $withdraw = $made->path() . '/withdraw';

        $visitor = $this->send('GET', $made->path());
        $this->assertSame(200, $visitor->status());
        $this->assertTrue(str_contains($visitor->body(), 'Four growers &lt;b&gt;agree&lt;/b&gt;.') && str_contains($visitor->body(), 'Olive Other'));
        // Nothing has changed since it was asked, so the evidence is shown once (W3-30).
        $this->assertTrue(str_contains($visitor->body(), 'Evidence today') && str_contains($visitor->body(), 'Unchanged since it was asked'));
        $this->assertFalse(str_contains($visitor->body(), 'Evidence when it was asked'));
        $this->assertFalse(str_contains($visitor->body(), $withdraw));
        $this->assertFalse(str_contains($this->send('GET', $made->path(), $this->admin)->body(), $withdraw));
        $this->assertTrue(str_contains($this->send('GET', $made->path(), $this->otherGrower)->body(), $withdraw));

        $this->assertSame(403, $this->send('POST', $withdraw, $this->grower)->status());
        $this->assertRedirect($this->send('POST', $withdraw, $this->otherGrower), $made->path());

        $after = $this->send('GET', $made->path())->body();
        $this->assertTrue(str_contains($after, 'Withdrawn') && !str_contains($after, 'Evidence today'));
        $plantPage = $this->send('GET', $this->plant->path(), $this->otherGrower)->body();
        $this->assertTrue(str_contains($plantPage, 'Earlier requests') && str_contains($plantPage, $this->plant->path() . '/requests/new'));
    }

    public function testARepeatRequestShowsTheDeclineAndAsksWhatChanged(): void
    {
        $first = $this->requests->ask($this->otherGrower, $this->plant->id, 'First.', '');
        $this->decline($first->id, 'Held in one collection only.');
        $ask = $this->plant->path() . '/requests/new';

        $form = $this->send('GET', $ask, $this->grower)->body();
        $this->assertTrue(str_contains($form, 'Held in one collection only.') && str_contains($form, 'name="changed_since"'));

        $refused = $this->send('POST', $ask, $this->grower, ['reason' => 'Again, with more.']);
        $this->assertSame(422, $refused->status());
        $this->assertTrue(str_contains($refused->body(), 'Again, with more.'), 'What was typed is kept.');

        $this->assertRedirect($this->send('POST', $ask, $this->grower, ['reason' => 'Again.', 'changed_since' => 'Two more growers.']), '/requests/2');
        $second = $this->send('GET', '/requests/2')->body();
        $this->assertTrue(str_contains($second, 'Two more growers.') && str_contains($second, 'Other requests for this plant'));
        $this->assertTrue(str_contains($second, 'Held in one collection only.'), 'The earlier decision is shown beside it (D108).');
    }

    public function testTheAddressesRefuseThoseWhoMayNotUseThem(): void
    {
        $ask = $this->plant->path() . '/requests/new';

        $this->assertSame(303, $this->send('GET', $ask)->status(), 'A visitor is sent to sign in.');
        $this->assertSame(303, $this->send('POST', $ask, null, ['reason' => 'Please.'])->status());
        $this->assertSame(400, $this->send('POST', $ask, $this->otherGrower, ['reason' => 'Please.'], [], false)->status(), 'No CSRF token.');
        $this->assertSame(422, $this->send('POST', $ask, $this->otherGrower, ['reason' => ''])->status());
        $this->assertSame(404, $this->send('GET', '/plants/SARR-000099/requests/new', $this->otherGrower)->status());
        $this->assertSame(0, (int) $this->db->fetchValue('SELECT COUNT(*) FROM stage_requests'));

        $this->assertSame(404, $this->send('GET', '/requests/1')->status());
        $this->assertSame(404, $this->send('GET', '/requests/abc')->status());
        $this->assertSame(404, $this->send('POST', '/requests/1/withdraw', $this->otherGrower)->status());
        $this->assertSame(405, $this->send('GET', '/requests/1/withdraw', $this->otherGrower)->status());
    }

    /** Move a plant up to a stage as the site's Admin would, one note for every step. */
    private function moveTo(Plant $plant, Stage $stage): Plant
    {
        return $this->app()->plantStageService()->change($this->admin, $plant->id, $stage->value, 'Set up for the test');
    }

    /** Mark a request declined, as a reviewer's decision will. */
    private function decline(int $requestId, string $note): void
    {
        $this->db->updateById('stage_requests', $requestId, [
            'status' => 'declined', 'decided_by' => $this->moderator->id, 'decided_at' => '2026-06-01 12:00:00', 'decision_note' => $note,
        ]);
    }

    /** Asking for this plant is refused with a message under $field, and nothing is saved. */
    private function assertAskRefused(Plant $plant, string $field): void
    {
        $before = (int) $this->db->fetchValue('SELECT COUNT(*) FROM stage_requests');
        try {
            $this->requests->ask($this->moderator, $plant->id, 'Please.', '');
            $this->fail("A request for {$plant->code()} was accepted.");
        } catch (ValidationException $error) {
            $this->assertSame([$field], array_keys($error->errors()));
        }
        $this->assertSame($before, (int) $this->db->fetchValue('SELECT COUNT(*) FROM stage_requests'));
    }
}
