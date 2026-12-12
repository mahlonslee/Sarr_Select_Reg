<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Stages;

use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Plants\CultivarNameRule;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\Stage;
use SarrSelectReg\Stages\ApprovalRule;
use SarrSelectReg\Stages\RequestStatus;
use SarrSelectReg\Stages\StageRequest;
use SarrSelectReg\Stages\StageRequestRepository;
use SarrSelectReg\Stages\StageRequestReader;
use SarrSelectReg\Stages\StageRequestService;
use SarrSelectReg\Stages\StageRules;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;
use SarrSelectReg\Users\Role;
use SarrSelectReg\Users\User;
use SarrSelectReg\Users\UserRepository;

/**
 * Requests for Registered Cultivar: asked for from Cultivar only, approved
 * by an Admin alone or by two different Moderators, with the numbers read
 * from the settings (DECISIONS D86, D99, D104, D110). The rules in
 * StageRules and StageRequestService, then the pages through App::handle().
 *
 * SARR-1 "Big Red" was added by $grower (Gus Grower) and is a Cultivar;
 * $otherGrower (Olive Other) asks for Registered Cultivar, so $moderator
 * (Mo Moderator), $secondModerator (May Moderator) and $admin are all free
 * to decide. The tests run on the default settings: two Moderators, or an
 * Admin alone.
 */
final class RegisteredCultivarRequestTest extends ControllerTestCase
{
    private StageRequestService $requests;
    private StageRequestReader $reader;
    private User $secondModerator;
    private Plant $plant;
    private StageRequest $made;

    public function setUp(): void
    {
        parent::setUp();
        $users = new UserRepository($this->db);
        $this->secondModerator = $users->findById($users->create('May Moderator', 'may@example.org', self::unusedPasswordHash(), Role::Moderator));

        $this->requests = $this->app()->stageRequestService();
        $this->reader = $this->app()->stageRequestReader();
        $picked = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Big Red', 'clone_name' => 'Big Red'], []);
        $this->plant = $this->moveTo($picked, Stage::Cultivar);
        $this->made = $this->requests->ask($this->otherGrower, $this->plant->id, 'In thirty collections.', '');
    }

    // ---- Asking (D104)

    public function testRegisteredCultivarIsAskedForFromCultivarOnly(): void
    {
        $this->assertSame([Stage::Cultivar, Stage::RegisteredCultivar], [$this->made->from, $this->made->to]);

        $select = $this->moveTo($this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Young One', 'clone_name' => 'Young One'], []), Stage::Select);
        $this->assertSame(Stage::Cultivar, StageRules::requestTarget($select), 'A Select cannot skip Cultivar.');

        $top = $this->moveTo($select, Stage::RegisteredCultivar);
        $this->assertSame(null, StageRules::requestTarget($top));
        $this->assertTrue(str_contains($this->reader->blockers($top)[0], 'the highest stage'));
        $this->assertThrows(ValidationException::class, fn () => $this->requests->ask($this->otherGrower, $top->id, 'More.', ''));
    }

    // ---- Approving (D86)

    public function testAnAdminApprovesAlone(): void
    {
        $this->assertTrue($this->reader->approvalSettles($this->admin, $this->made));
        $decided = $this->requests->decide($this->admin, $this->made->id, 'approve', 'Everywhere, and well documented.');

        $this->assertSame([RequestStatus::Approved, 'Ada Admin', null], [$decided->status, $decided->decidedByName, $decided->firstApprovedBy]);
        $this->assertSame(Stage::RegisteredCultivar, $this->reread()->stage);
        $this->assertSame($decided->id, $this->app()->plantStageService()->history($this->plant)[0]->requestId);
    }

    public function testTheFirstModeratorsApprovalLeavesTheRequestOpenForASecond(): void
    {
        $this->assertFalse($this->reader->approvalSettles($this->moderator, $this->made));
        $first = $this->requests->decide($this->moderator, $this->made->id, 'approve', "  Seen in three climates.  ");

        $this->assertTrue($first->isOpen() && $first->awaitsSecondApproval());
        $this->assertSame(['Mo Moderator', 'Seen in three climates.'], [$first->firstApprovedByName, $first->firstNote]);
        $this->assertSame([null, null, null], [$first->decidedBy, $first->decisionNote, $first->evidenceDecided], 'Nothing is decided yet.');
        $this->assertSame(Stage::Cultivar, $this->reread()->stage);
        $this->assertSame(
            ['action' => 'approve_first', 'new_value' => (string) $this->moderator->id],
            $this->db->fetchOne("SELECT action, new_value FROM change_log WHERE entity_type = 'stage_request' ORDER BY id DESC LIMIT 1")
        );

        // Sent twice (a double click): still one approval, by the same person.
        $again = $this->requests->decide($this->moderator, $this->made->id, 'approve', 'Seen in three climates.');
        $this->assertTrue($again->isOpen() && $again->firstApprovedBy === $this->moderator->id);
        $this->assertSame(Stage::Cultivar, $this->reread()->stage);

        // The first approver takes no further part (the second must be someone else).
        $this->assertFalse($this->reader->canDecide($this->moderator, $again));
        $this->assertTrue(str_contains((string) $this->reader->whyNotDeciding($this->moderator, $again), 'You gave the first approval'));
        $this->assertThrows(HttpException::class, fn () => $this->requests->decide($this->moderator, $this->made->id, 'decline', 'On second thoughts.'));
        $this->assertTrue($this->reader->find($this->made->id)->isOpen());
    }

    public function testASecondModeratorConfirmsAndThePlantMoves(): void
    {
        $first = $this->requests->decide($this->moderator, $this->made->id, 'approve', 'Seen in three climates.');
        $this->assertTrue($this->reader->canDecide($this->secondModerator, $first) && $this->reader->approvalSettles($this->secondModerator, $first));

        $decided = $this->requests->decide($this->secondModerator, $this->made->id, 'approve', 'I agree.');

        $this->assertSame(RequestStatus::Approved, $decided->status);
        $this->assertSame(['Mo Moderator', 'May Moderator', 'I agree.'], [$decided->firstApprovedByName, $decided->decidedByName, $decided->decisionNote]);
        $this->assertTrue($decided->evidenceDecided !== null && !$decided->awaitsSecondApproval());
        $this->assertSame(Stage::RegisteredCultivar, $this->reread()->stage);
    }

    public function testAnAdminCanGiveTheSecondApprovalToo(): void
    {
        $this->requests->decide($this->moderator, $this->made->id, 'approve', 'Seen in three climates.');

        $this->assertSame(RequestStatus::Approved, $this->requests->decide($this->admin, $this->made->id, 'approve', 'Agreed.')->status);
    }

    public function testOneReviewerDeclinesAlsoAfterAFirstApproval(): void
    {
        $this->requests->decide($this->moderator, $this->made->id, 'approve', 'Seen in three climates.');
        $decided = $this->requests->decide($this->secondModerator, $this->made->id, 'decline', 'Few grow reports yet.');

        $this->assertSame([RequestStatus::Declined, 'May Moderator'], [$decided->status, $decided->decidedByName]);
        $this->assertSame($this->moderator->id, $decided->firstApprovedBy, 'The first approval stays on record.');
        $this->assertSame(Stage::Cultivar, $this->reread()->stage);
    }

    public function testTheRequesterAndWhoeverAddedThePlantAreKeptOutOfBothApprovals(): void
    {
        $this->requests->withdraw($this->otherGrower, $this->made->id);
        $byModerator = $this->requests->ask($this->moderator, $this->plant->id, 'I have grown it.', '');

        $this->assertThrows(HttpException::class, fn () => $this->requests->decide($this->moderator, $byModerator->id, 'approve', 'Mine.'));
        $first = $this->requests->decide($this->secondModerator, $byModerator->id, 'approve', 'Agreed.');
        // Still not the requester's to confirm.
        $this->assertFalse($this->reader->canDecide($this->moderator, $first));
        $this->assertThrows(HttpException::class, fn () => $this->requests->decide($this->moderator, $byModerator->id, 'approve', 'Mine.'));
        $this->assertSame(Stage::Cultivar, $this->reread()->stage);

        // A plant the Admin added: the Admin's approval is refused, alone or as the second.
        $adminsPlant = $this->moveTo($this->app()->plantService()->createDirect($this->admin, ['name' => 'Pale One', 'clone_name' => 'Pale One', 'no_cross' => '1'], []), Stage::Cultivar);
        $forAdminsPlant = $this->requests->ask($this->otherGrower, $adminsPlant->id, 'Worth it.', '');
        $this->assertThrows(HttpException::class, fn () => $this->requests->decide($this->admin, $forAdminsPlant->id, 'approve', 'Mine.'));
        $this->requests->decide($this->moderator, $forAdminsPlant->id, 'approve', 'One.');
        $this->assertThrows(HttpException::class, fn () => $this->requests->decide($this->admin, $forAdminsPlant->id, 'approve', 'Mine.'));
        $this->assertSame(RequestStatus::Approved, $this->requests->decide($this->secondModerator, $forAdminsPlant->id, 'approve', 'Two.')->status);
    }

    // ---- Between the two approvals (D110)

    public function testTheFirstApproverCanTakeTheApprovalBack(): void
    {
        $this->assertFalse($this->reader->canTakeBackApproval($this->moderator, $this->made), 'Nothing to take back yet.');
        $first = $this->requests->decide($this->moderator, $this->made->id, 'approve', 'Seen in three climates.');

        $this->assertTrue($this->reader->canTakeBackApproval($this->moderator, $first));
        $this->assertFalse($this->reader->canTakeBackApproval($this->secondModerator, $first) || $this->reader->canTakeBackApproval(null, $first));
        $this->assertThrows(HttpException::class, fn () => $this->requests->takeBackApproval($this->admin, $this->made->id));

        $back = $this->requests->takeBackApproval($this->moderator, $this->made->id);
        $this->assertTrue($back->isOpen());
        $this->assertSame([null, null, null, null], [$back->firstApprovedBy, $back->firstApprovedByName, $back->firstApprovedAt, $back->firstNote]);
        $this->assertSame(
            ['action' => 'take_back_approval', 'new_value' => null],
            $this->db->fetchOne("SELECT action, new_value FROM change_log WHERE entity_type = 'stage_request' ORDER BY id DESC LIMIT 1")
        );
        // Sent twice: nothing more happens.
        $this->assertTrue($this->requests->takeBackApproval($this->moderator, $this->made->id)->isOpen());

        // The request is as it was when made: the same Moderator may approve first again, or decline.
        $this->assertTrue($this->reader->canDecide($this->moderator, $back));
        $this->assertSame(RequestStatus::Declined, $this->requests->decide($this->moderator, $this->made->id, 'decline', 'Not yet after all.')->status);
    }

    public function testAnApprovalCannotBeTakenBackOnceTheSecondIsGiven(): void
    {
        $this->requests->decide($this->moderator, $this->made->id, 'approve', 'One.');
        $decided = $this->requests->decide($this->secondModerator, $this->made->id, 'approve', 'Two.');

        $this->assertFalse($this->reader->canTakeBackApproval($this->moderator, $decided));
        $this->assertThrows(ValidationException::class, fn () => $this->requests->takeBackApproval($this->moderator, $this->made->id));
        $this->assertSame(Stage::RegisteredCultivar, $this->reread()->stage);
    }

    public function testTheFirstApprovalLapsesWhenThePlantIsMovedByHand(): void
    {
        $this->requests->decide($this->moderator, $this->made->id, 'approve', 'One.');
        $this->moveTo($this->plant, Stage::Select);

        $closed = $this->reader->find($this->made->id);
        $this->assertSame(RequestStatus::Closed, $closed->status);
        $this->assertFalse($closed->awaitsSecondApproval());
        $this->assertThrows(ValidationException::class, fn () => $this->requests->decide($this->secondModerator, $this->made->id, 'approve', 'Two.'));
        $this->assertSame(Stage::Select, $this->reread()->stage, 'A lapsed approval moves nothing.');

        // Back at Cultivar, a new request starts with no approval.
        $this->moveTo($this->plant, Stage::Cultivar);
        $new = $this->requests->ask($this->otherGrower, $this->plant->id, 'Again.', '');
        $this->assertSame(null, $new->firstApprovedBy);
        $this->assertFalse($this->reader->approvalSettles($this->secondModerator, $new));
    }

    public function testTheFirstApprovalLapsesWhenThePlantRecordIsRemoved(): void
    {
        $this->requests->decide($this->moderator, $this->made->id, 'approve', 'One.');
        $this->app()->plantRemovalService()->remove($this->admin, $this->plant->id, 'Entered twice');

        $this->assertSame(RequestStatus::Closed, $this->reader->find($this->made->id)->status);
        $this->assertThrows(ValidationException::class, fn () => $this->requests->decide($this->secondModerator, $this->made->id, 'approve', 'Two.'));
    }

    // ---- The rule as a setting (D99)

    public function testTheSettingsDecideHowManyApprovalsAreNeeded(): void
    {
        $this->assertSame([2, true], [ApprovalRule::fromSettings([])->moderatorApprovals, ApprovalRule::fromSettings([])->adminAlone]);
        $this->assertSame(2, ApprovalRule::fromSettings(['moderator_approvals' => 5])->moderatorApprovals, 'One first approval is kept, so two is the most.');
        $this->assertSame(1, ApprovalRule::fromSettings(['moderator_approvals' => 0])->moderatorApprovals);
        $this->assertFalse(ApprovalRule::fromSettings(['admin_alone' => false])->adminAlone);

        // One Moderator is enough when the settings say so.
        $this->assertTrue(StageRules::approvalSettles($this->moderator, $this->made, new ApprovalRule(1, true)));
        // An Admin who may not approve alone counts as a Moderator.
        $this->assertFalse(StageRules::approvalSettles($this->admin, $this->made, new ApprovalRule(2, false)));
        $this->assertTrue(StageRules::approvalSettles($this->admin, $this->made, new ApprovalRule(1, false)));
    }

    public function testWithoutAdminAloneAnAdminsApprovalIsTheFirstOfTwo(): void
    {
        $app = $this->app();
        $strict = new StageRequestService(
            $this->db,
            $app->plantRepository(),
            new StageRequestRepository($this->db),
            $app->evidenceService(),
            new CultivarNameRule($app->plantRepository()),
            $app->plantStageService(),
            $app->changeLog(),
            new StageRequestReader(new StageRequestRepository($this->db), new CultivarNameRule($app->plantRepository()), new ApprovalRule(2, false)),
            $app->icpsService()
        );

        $first = $strict->decide($this->admin, $this->made->id, 'approve', 'One.');
        $this->assertTrue($first->awaitsSecondApproval());
        $this->assertSame(Stage::Cultivar, $this->reread()->stage);
        $this->assertSame(RequestStatus::Approved, $strict->decide($this->moderator, $this->made->id, 'approve', 'Two.')->status);
    }

    public function testARequestForCultivarStillNeedsOneApproval(): void
    {
        $select = $this->moveTo($this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Young One', 'clone_name' => 'Young One'], []), Stage::Select);
        $forCultivar = $this->requests->ask($this->otherGrower, $select->id, 'Grown by four of us.', '');

        $this->assertTrue($this->reader->approvalSettles($this->moderator, $forCultivar));
        $this->assertSame(RequestStatus::Approved, $this->requests->decide($this->moderator, $forCultivar->id, 'approve', 'Agreed.')->status);
    }

    // ---- The pages

    public function testACultivarsPageOffersTheRequest(): void
    {
        $this->requests->withdraw($this->otherGrower, $this->made->id);

        $page = $this->send('GET', $this->plant->path(), $this->otherGrower)->body();
        $this->assertTrue(str_contains($page, 'The next stage: Registered Cultivar') && str_contains($page, 'Ask for Registered Cultivar'));
        $this->assertTrue(str_contains($this->send('GET', $this->plant->path() . '/requests/new', $this->otherGrower)->body(), 'Ask for Registered Cultivar'));
    }

    public function testTheRequestPageSaysWhetherAnApprovalIsTheFirstOrTheLast(): void
    {
        $path = $this->made->path();

        $this->assertTrue(str_contains($this->send('GET', $path, $this->moderator)->body(), 'Approve: the first of two approvals'));
        $this->assertTrue(str_contains($this->send('GET', $path, $this->admin)->body(), 'Approve: make it a Registered Cultivar'));

        $this->assertRedirect($this->send('POST', $path . '/decide', $this->moderator, ['decision' => 'approve', 'note' => 'Seen in <i>three</i> climates.']), $path);
        $this->assertSame(Stage::Cultivar, $this->reread()->stage);

        $public = $this->send('GET', $path)->body();
        $this->assertTrue(str_contains($public, 'approved once') && str_contains($public, 'The first approval') && str_contains($public, 'By Mo Moderator'));
        $this->assertTrue(str_contains($public, 'Seen in &lt;i&gt;three&lt;/i&gt; climates.') && str_contains($public, 'Evidence today'));
        $this->assertFalse(str_contains($public, $path . '/take-back') || str_contains($public, $path . '/decide'));

        $firsts = $this->send('GET', $path, $this->moderator)->body();
        $this->assertTrue(str_contains($firsts, $path . '/take-back') && str_contains($firsts, 'You gave the first approval') && !str_contains($firsts, $path . '/decide'));
        $seconds = $this->send('GET', $path, $this->secondModerator)->body();
        $this->assertTrue(str_contains($seconds, 'Approve: confirm the first approval') && !str_contains($seconds, $path . '/take-back'));

        $this->assertTrue(str_contains($this->send('GET', $this->plant->path())->body(), 'It has one approval and waits for a second.'));
        $queue = $this->send('GET', '/reviews', $this->secondModerator)->body();
        $this->assertTrue(str_contains($queue, 'Approved once, by Mo Moderator'));

        $this->assertRedirect($this->send('POST', $path . '/decide', $this->secondModerator, ['decision' => 'approve', 'note' => 'I agree.']), $path);
        $after = $this->send('GET', $path, $this->moderator)->body();
        $this->assertTrue(str_contains($after, 'Confirmed by the decision below.') && str_contains($after, 'May Moderator') && !str_contains($after, $path . '/take-back'));
        $this->assertSame(Stage::RegisteredCultivar, $this->reread()->stage);
    }

    public function testTakingAnApprovalBackThroughThePage(): void
    {
        $path = $this->made->path();
        $takeBack = $path . '/take-back';
        $this->requests->decide($this->moderator, $this->made->id, 'approve', 'Seen in three climates.');

        $this->assertSame(303, $this->send('POST', $takeBack)->status(), 'A visitor is sent to sign in.');
        $this->assertSame(403, $this->send('POST', $takeBack, $this->secondModerator)->status());
        $this->assertSame(400, $this->send('POST', $takeBack, $this->moderator, [], [], false)->status(), 'No CSRF token.');
        $this->assertSame(405, $this->send('GET', $takeBack, $this->moderator)->status());
        $this->assertSame(404, $this->send('POST', '/requests/99/take-back', $this->moderator)->status());
        $this->assertTrue($this->reader->find($this->made->id)->awaitsSecondApproval());

        $this->assertRedirect($this->send('POST', $takeBack, $this->moderator), $path);
        $after = $this->send('GET', $path, $this->moderator)->body();
        $this->assertTrue(str_contains($after, 'Approve: the first of two approvals') && !str_contains($after, 'The first approval</h2>'));

        // A lapsed approval is shown as such on a request that ended without a second.
        $this->requests->decide($this->moderator, $this->made->id, 'approve', 'Again.');
        $this->moveTo($this->plant, Stage::Select);
        $this->assertTrue(str_contains($this->send('GET', $path)->body(), 'It lapsed when the request ended without a second.'));
    }

    /** Move a plant to a stage as the site's Admin would. */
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
