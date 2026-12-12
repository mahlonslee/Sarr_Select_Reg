<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Stages;

use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\Stage;
use SarrSelectReg\Stages\RequestStatus;
use SarrSelectReg\Stages\StageRequest;
use SarrSelectReg\Stages\StageRequestReader;
use SarrSelectReg\Stages\StageRequestService;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;
use SarrSelectReg\Users\Role;
use SarrSelectReg\Users\User;
use SarrSelectReg\Users\UserAdminService;
use SarrSelectReg\Users\UserRepository;

/**
 * What becomes of a Moderator's open business when they stop being a
 * reviewer: made a Grower again, or blocked (DECISIONS D123). Their
 * suggestions about an ICPS designation are closed, and a first approval
 * they gave on a request that still waits for its second lapses.
 *
 * SARR-1 "Big Red" was added by $grower (Gus Grower) and is a Cultivar.
 * $otherGrower (Olive Other) has asked for Registered Cultivar, and
 * $moderator (Mo Moderator) has given the first of the two approvals.
 */
final class FormerReviewerTest extends ControllerTestCase
{
    private StageRequestService $requests;
    private StageRequestReader $reader;
    private UserAdminService $accounts;
    private Plant $plant;
    private StageRequest $waiting;

    public function setUp(): void
    {
        parent::setUp();
        $this->requests = $this->app()->stageRequestService();
        $this->reader = $this->app()->stageRequestReader();
        $this->accounts = $this->app()->userAdminService();

        $picked = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Big Red', 'clone_name' => 'Big Red'], []);
        $this->plant = $this->moveTo($picked, Stage::Cultivar);
        $asked = $this->requests->ask($this->otherGrower, $this->plant->id, 'In thirty collections.', '');
        $this->waiting = $this->requests->decide($this->moderator, $asked->id, 'approve', 'Seen in three climates.');
    }

    public function testAModeratorMadeAGrowerLosesTheirFirstApproval(): void
    {
        $this->assertTrue($this->waiting->awaitsSecondApproval());

        $this->accounts->changeRole($this->admin, $this->moderator->id, Role::Grower);

        $this->assertNoApprovalIsLeft(UserAdminService::APPROVAL_LAPSED_ROLE_NOTE);
    }

    public function testABlockedModeratorLosesTheirFirstApprovalAndTheirSuggestion(): void
    {
        $suggestion = $this->suggest();

        $this->accounts->block($this->admin, $this->moderator->id, 'Spam');

        $this->assertNoApprovalIsLeft(UserAdminService::APPROVAL_LAPSED_BLOCK_NOTE);
        $closed = $this->reader->find($suggestion->id);
        $this->assertSame([RequestStatus::Closed, UserAdminService::REQUEST_CLOSED_NOTE], [$closed->status, $closed->decisionNote]);
    }

    public function testAModeratorMadeAGrowerHasTheirSuggestionClosedButKeepsTheirStageRequest(): void
    {
        $suggestion = $this->suggest();
        $select = $this->moveTo($this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Young One', 'clone_name' => 'Young One'], []), Stage::Select);
        $forAStage = $this->requests->ask($this->moderator, $select->id, 'I have seen it.', '');

        $this->accounts->changeRole($this->admin, $this->moderator->id, Role::Grower);

        $closed = $this->reader->find($suggestion->id);
        $this->assertSame(
            [RequestStatus::Closed, UserAdminService::SUGGESTION_CLOSED_NOTE, $this->admin->id],
            [$closed->status, $closed->decisionNote, $closed->decidedBy]
        );
        $this->assertTrue($this->reader->find($forAStage->id)->isOpen(), 'Any member may ask for a stage.');
        $this->assertSame(Stage::Cultivar, $this->reread()->stage, 'Nothing was done to the plant.');
    }

    public function testAModeratorMadeAnAdminKeepsBoth(): void
    {
        $suggestion = $this->suggest();

        $this->accounts->changeRole($this->admin, $this->moderator->id, Role::Admin);

        $this->assertTrue($this->reader->find($suggestion->id)->isOpen());
        $kept = $this->reader->find($this->waiting->id);
        $this->assertTrue($kept->isOpen() && $kept->firstApprovedBy === $this->moderator->id);
        $this->assertSame(0, (int) $this->db->fetchValue("SELECT COUNT(*) FROM change_log WHERE action IN ('lapse_approval', 'close')"));
    }

    /** The request for Registered Cultivar is open with no approval, the lapse is logged, and a first approval can be given again. */
    private function assertNoApprovalIsLeft(string $note): void
    {
        $request = $this->reader->find($this->waiting->id);
        $this->assertTrue($request->isOpen(), 'The request is not closed.');
        $this->assertSame([null, null, false], [$request->firstApprovedBy, $request->firstNote, $request->awaitsSecondApproval()]);
        $this->assertSame(Stage::Cultivar, $this->reread()->stage);
        $this->assertSame(
            ['user_id' => $this->admin->id, 'entity_id' => $request->id, 'old_value' => (string) $this->moderator->id, 'new_value' => null, 'note' => $note],
            $this->db->fetchOne("SELECT user_id, entity_id, old_value, new_value, note FROM change_log WHERE action = 'lapse_approval'")
        );

        // The request starts again: another Moderator's approval is the first of two.
        $users = new UserRepository($this->db);
        $second = $users->findById($users->create('May Moderator', 'may@example.org', self::unusedPasswordHash(), Role::Moderator));
        $again = $this->requests->decide($second, $request->id, 'approve', 'Agreed.');
        $this->assertTrue($again->isOpen() && $again->firstApprovedBy === $second->id);
    }

    /** $moderator suggests the ICPS designation for the test's plant. */
    private function suggest(): StageRequest
    {
        return $this->app()->icpsSuggestionService()->suggest($this->moderator, $this->plant->id, 'set', 'Scarlet Belle', '', 'It is in the ICPS list.');
    }

    /** Move a plant up to a stage as the site's Admin would. */
    private function moveTo(Plant $plant, Stage $stage): Plant
    {
        return $this->app()->plantStageService()->change($this->admin, $plant->id, $stage->value, 'Set up for the test');
    }

    /** The test's plant as it is in the database now. */
    private function reread(): Plant
    {
        return $this->app()->plantRepository()->find($this->plant->id);
    }
}
