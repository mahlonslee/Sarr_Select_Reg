<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Stages;

use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\Stage;
use SarrSelectReg\Stages\ApprovalRule;
use SarrSelectReg\Stages\RequestKind;
use SarrSelectReg\Stages\RequestStatus;
use SarrSelectReg\Stages\StageRequest;
use SarrSelectReg\Stages\StageRules;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;
use SarrSelectReg\Users\Role;
use SarrSelectReg\Users\User;
use SarrSelectReg\Users\UserRepository;

/**
 * The rules of StageRules and ApprovalRule about requests, asked directly:
 * which stage can be asked for (DECISIONS D104), who may decide a request
 * (D83, D86, D100), whether an approval settles it (D86, D99), who may take
 * a first approval back (D110), and who sets or suggests the ICPS
 * designation (D100). Moving a plant by hand is in StageRulesTest.
 *
 * Most checks build a StageRequest by hand (request()), so each can name
 * exactly who asked, who added the plant and who approved first. Last, the
 * settings: ApprovalRule::fromSettings(), and that the site reads
 * review.registered_cultivar from its configuration. SARR-1 "Big Red" was
 * picked out of GO-1 by $grower.
 */
final class StageRequestRulesTest extends ControllerTestCase
{
    private Plant $plant;
    private User $secondModerator;
    private User $secondAdmin;

    public function setUp(): void
    {
        parent::setUp();
        $users = new UserRepository($this->db);
        $this->secondModerator = $users->findById($users->create('May Moderator', 'may@example.org', self::unusedPasswordHash(), Role::Moderator));
        $this->secondAdmin = $users->findById($users->create('Abe Admin', 'abe@example.org', self::unusedPasswordHash(), Role::Admin));

        $this->plant = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Big Red', 'clone_name' => 'Big Red'], []);
    }
    // ---- Which stage can be asked for (D104)

    public function testCultivarIsAskedForFromSelectAndRegisteredCultivarFromCultivarOnly(): void
    {
        $expected = [
            [Stage::Individual, null],
            [Stage::Candidate, null],
            [Stage::Select, Stage::Cultivar],
            [Stage::Cultivar, Stage::RegisteredCultivar],
            [Stage::RegisteredCultivar, null],
        ];
        $this->assertSame(count(Stage::cases()), count($expected), 'Every stage is in the table.');

        foreach ($expected as [$from, $target]) {
            $this->assertSame($target, StageRules::requestTarget($this->plantAt($from)), "from {$from->value}");
        }
    }

    // ---- Who may decide a request: canDecide()

    /** D83 (Cultivar) and D86 (Registered Cultivar): a Moderator or Admin, never a Grower. */
    public function testAModeratorOrAdminWithNoPartInTheRequestDecidesIt(): void
    {
        foreach ([Stage::Cultivar, Stage::RegisteredCultivar] as $to) {
            $this->assertDeciders(
                ['moderator', 'second moderator', 'admin', 'second admin'],
                $this->request($to, $this->otherGrower, $this->grower),
                "for {$to->value}"
            );
        }
    }

    /** D83, D86: the requester does not decide their own request, whatever their role. */
    public function testTheRequesterDoesNotDecide(): void
    {
        foreach ([Stage::Cultivar, Stage::RegisteredCultivar] as $to) {
            $this->assertDeciders(
                ['second moderator', 'admin', 'second admin'],
                $this->request($to, $this->moderator, $this->grower),
                "a Moderator asked for {$to->value}"
            );
            $this->assertDeciders(
                ['moderator', 'second moderator', 'second admin'],
                $this->request($to, $this->admin, $this->grower),
                "an Admin asked for {$to->value}"
            );
        }
    }

    /** D83, D86: the person who added the plant does not decide its requests, whatever their role. */
    public function testThePersonWhoAddedThePlantDoesNotDecide(): void
    {
        foreach ([Stage::Cultivar, Stage::RegisteredCultivar] as $to) {
            $this->assertDeciders(
                ['second moderator', 'admin', 'second admin'],
                $this->request($to, $this->otherGrower, $this->moderator),
                "a Moderator's plant, for {$to->value}"
            );
            $this->assertDeciders(
                ['moderator', 'second moderator', 'second admin'],
                $this->request($to, $this->otherGrower, $this->admin),
                "an Admin's plant, for {$to->value}"
            );
        }
    }

    /** D86, D110: the second approval comes from someone else; the first approver takes no further part. */
    public function testWhoeverGaveTheFirstApprovalDoesNotDecideAgain(): void
    {
        $this->assertDeciders(
            ['second moderator', 'admin', 'second admin'],
            $this->request(Stage::RegisteredCultivar, $this->otherGrower, $this->grower, $this->moderator)
        );
    }

    /** D100: a suggestion about the ICPS designation is decided by an Admin who did not make it. */
    public function testOnlyAnAdminWhoDidNotMakeItDecidesAnIcpsSuggestion(): void
    {
        $this->assertDeciders(
            ['admin', 'second admin'],
            $this->request(Stage::RegisteredCultivar, $this->moderator, $this->grower, null, RequestKind::Icps),
            'suggested by a Moderator'
        );
        $this->assertDeciders(
            ['second admin'],
            $this->request(Stage::RegisteredCultivar, $this->admin, $this->grower, null, RequestKind::Icps),
            'made by an Admin'
        );
        // Whether the plant is registered with the ICPS is a fact about the ICPS's list,
        // so the Admin who added the plant may decide it too.
        $this->assertDeciders(
            ['admin', 'second admin'],
            $this->request(Stage::RegisteredCultivar, $this->moderator, $this->admin, null, RequestKind::Icps),
            "about an Admin's plant"
        );
    }

    /** A blocked member decides nothing and has no say on the ICPS designation, whatever their role. */
    public function testABlockedModeratorOrAdminDecidesNothing(): void
    {
        $blockedModerator = $this->blocked($this->secondModerator);
        $blockedAdmin = $this->blocked($this->secondAdmin);
        $stage = $this->request(Stage::RegisteredCultivar, $this->otherGrower, $this->grower);
        $suggestion = $this->request(Stage::RegisteredCultivar, $this->moderator, $this->grower, null, RequestKind::Icps);

        $this->assertFalse(StageRules::canDecide($blockedModerator, $stage) || StageRules::canDecide($blockedAdmin, $stage));
        $this->assertFalse(StageRules::canDecide($blockedAdmin, $suggestion));
        $this->assertFalse(StageRules::canSetIcps($blockedAdmin));
        $this->assertFalse(StageRules::canSuggestIcps($blockedModerator) || StageRules::canSuggestIcps($blockedAdmin));
    }

    // ---- Whether an approval settles the request: approvalSettles()

    /** D83: one approval settles a request for Cultivar, whatever the settings say about Registered Cultivar. */
    public function testOneApprovalSettlesARequestForCultivar(): void
    {
        $request = $this->request(Stage::Cultivar, $this->otherGrower, $this->grower);

        foreach ([new ApprovalRule(), new ApprovalRule(moderatorApprovals: 2, adminAlone: false)] as $rule) {
            $this->assertTrue(StageRules::approvalSettles($this->moderator, $request, $rule));
            $this->assertTrue(StageRules::approvalSettles($this->admin, $request, $rule));
        }
    }

    /** D86, the defaults: an Admin alone, or two Moderators. */
    public function testWithTheDefaultsAnAdminSettlesAloneAndAModeratorIsTheFirstOfTwo(): void
    {
        $rule = new ApprovalRule();
        $new = $this->request(Stage::RegisteredCultivar, $this->otherGrower, $this->grower);
        $approvedOnce = $this->request(Stage::RegisteredCultivar, $this->otherGrower, $this->grower, $this->moderator);

        $this->assertFalse(StageRules::approvalSettles($this->moderator, $new, $rule), 'The first of two.');
        $this->assertTrue(StageRules::approvalSettles($this->admin, $new, $rule), 'An Admin alone.');
        $this->assertTrue(StageRules::approvalSettles($this->secondModerator, $approvedOnce, $rule), 'The second of two.');
        $this->assertTrue(StageRules::approvalSettles($this->admin, $approvedOnce, $rule));
    }

    /** D99: with admin_alone off, an Admin's approval counts as a Moderator's: the first of two, or the second. */
    public function testWithAdminAloneOffAnAdminIsTheFirstOfTwoLikeAModerator(): void
    {
        $rule = new ApprovalRule(moderatorApprovals: 2, adminAlone: false);
        $new = $this->request(Stage::RegisteredCultivar, $this->otherGrower, $this->grower);
        $approvedOnce = $this->request(Stage::RegisteredCultivar, $this->otherGrower, $this->grower, $this->moderator);

        $this->assertFalse(StageRules::approvalSettles($this->admin, $new, $rule));
        $this->assertFalse(StageRules::approvalSettles($this->moderator, $new, $rule));
        $this->assertTrue(StageRules::approvalSettles($this->admin, $approvedOnce, $rule));
        $this->assertTrue(StageRules::approvalSettles($this->secondModerator, $approvedOnce, $rule));
    }

    /** D99: with moderator_approvals 1, the first approval settles it, an Admin's or a Moderator's. */
    public function testWithOneModeratorApprovalTheFirstApprovalSettlesIt(): void
    {
        $new = $this->request(Stage::RegisteredCultivar, $this->otherGrower, $this->grower);

        foreach ([true, false] as $adminAlone) {
            $rule = new ApprovalRule(moderatorApprovals: 1, adminAlone: $adminAlone);
            $this->assertTrue(StageRules::approvalSettles($this->moderator, $new, $rule));
            $this->assertTrue(StageRules::approvalSettles($this->admin, $new, $rule));
        }
    }

    /** D100: an Admin's approval of an ICPS suggestion is never the first of two, whatever the settings. */
    public function testAnIcpsSuggestionIsNeverTheFirstOfTwo(): void
    {
        $suggestion = $this->request(Stage::RegisteredCultivar, $this->moderator, $this->grower, null, RequestKind::Icps);

        foreach ([new ApprovalRule(), new ApprovalRule(moderatorApprovals: 2, adminAlone: false)] as $rule) {
            $this->assertTrue(StageRules::approvalSettles($this->admin, $suggestion, $rule));
        }
    }

    // ---- Taking the first approval back: canTakeBack() (D110)

    public function testOnlyWhoeverGaveTheFirstApprovalTakesItBack(): void
    {
        $new = $this->request(Stage::RegisteredCultivar, $this->otherGrower, $this->grower);
        $approvedOnce = $this->request(Stage::RegisteredCultivar, $this->otherGrower, $this->grower, $this->moderator);

        foreach ($this->people() as $who => $person) {
            $this->assertFalse(StageRules::canTakeBack($person, $new), "$who: nothing to take back yet");
            $this->assertSame($who === 'moderator', StageRules::canTakeBack($person, $approvedOnce), $who);
        }
    }

    // ---- The ICPS designation: canSetIcps(), canSuggestIcps() (D100)

    public function testAnAdminSetsTheIcpsDesignationAndAModeratorSuggestsIt(): void
    {
        $expected = [
            // who            sets   suggests
            'grower'       => [false, false],
            'other grower' => [false, false],
            'moderator'    => [false, true],
            'admin'        => [true, false],  // an Admin makes the change directly, so has nothing to suggest
        ];
        $people = $this->people();

        foreach ($expected as $who => [$sets, $suggests]) {
            $this->assertSame($sets, StageRules::canSetIcps($people[$who]), "$who sets");
            $this->assertSame($suggests, StageRules::canSuggestIcps($people[$who]), "$who suggests");
        }
    }

    // ---- The settings: ApprovalRule::fromSettings()

    /** D86: with nothing set, two Moderators or an Admin alone. */
    public function testMissingSettingsGiveTwoModeratorsOrAnAdminAlone(): void
    {
        $this->assertRule(2, true, []);
        $this->assertRule(2, false, ['admin_alone' => false]);
        $this->assertRule(1, true, ['moderator_approvals' => 1]);
        $this->assertRule(1, false, ['moderator_approvals' => 1, 'admin_alone' => false]);
        // The same as a new ApprovalRule with no arguments.
        $this->assertSame([2, true], [(new ApprovalRule())->moderatorApprovals, (new ApprovalRule())->adminAlone]);
    }

    /** D120 (choice 1): a request keeps one first approval, so a number above 2 is read as 2. */
    public function testANumberOfApprovalsOutsideOneToTwoIsBroughtInside(): void
    {
        $this->assertRule(2, true, ['moderator_approvals' => 3]);
        $this->assertRule(2, true, ['moderator_approvals' => 10]);
        // Below the range, as ApprovalRule::fromSettings() says: at least one approval.
        $this->assertRule(1, true, ['moderator_approvals' => 0]);
    }

    // ---- The site reads the setting (D99)

    public function testTheSiteReadsTheApprovalRuleFromItsConfiguration(): void
    {
        $this->app()->plantStageService()->change($this->admin, $this->plant->id, Stage::Cultivar->value, 'Set up for the test');
        $made = $this->app()->stageRequestService()->ask($this->otherGrower, $this->plant->id, 'In thirty collections.', '');

        // Nothing set: the defaults of D86.
        $this->assertTrue($this->app()->stageRequestReader()->approvalSettles($this->admin, $made));
        $this->assertFalse($this->app()->stageRequestReader()->approvalSettles($this->moderator, $made));

        // One Moderator approval is enough.
        $oneApproval = $this->app(null, ['review' => ['registered_cultivar' => ['moderator_approvals' => 1]]])->stageRequestReader();
        $this->assertTrue($oneApproval->approvalSettles($this->moderator, $made));

        // An Admin alone is not enough: the Admin's approval is kept as the first of two.
        $strictApp = $this->app(null, ['review' => ['registered_cultivar' => ['admin_alone' => false]]]);
        $twoReviewers = $strictApp->stageRequestService();
        $this->assertFalse($strictApp->stageRequestReader()->approvalSettles($this->admin, $made));

        $first = $twoReviewers->decide($this->admin, $made->id, 'approve', 'Everywhere, and well documented.');
        $this->assertTrue($first->awaitsSecondApproval());
        $this->assertSame($this->admin->id, $first->firstApprovedBy);
        $this->assertSame(Stage::Cultivar, $this->app()->plantRepository()->find($this->plant->id)->stage, 'The plant has not moved yet.');
    }

    // ---- Helpers

    /** The test's plant, put at this stage directly in the database. */
    private function plantAt(Stage $stage): Plant
    {
        $this->db->updateById('plants', $this->plant->id, ['stage' => $stage->value]);

        return $this->app()->plantRepository()->find($this->plant->id);
    }

    /**
     * Everyone in these tests, by a name the checks can list.
     *
     * @return array<string, User>
     */
    private function people(): array
    {
        return [
            'grower'           => $this->grower,
            'other grower'     => $this->otherGrower,
            'moderator'        => $this->moderator,
            'second moderator' => $this->secondModerator,
            'admin'            => $this->admin,
            'second admin'     => $this->secondAdmin,
        ];
    }

    /**
     * Check that exactly these people, of everyone in people(), may decide the request.
     *
     * @param list<string> $expected names from people(), in its order
     */
    private function assertDeciders(array $expected, StageRequest $request, string $message = ''): void
    {
        $deciders = array_keys(array_filter(
            $this->people(),
            static fn (User $person): bool => StageRules::canDecide($person, $request)
        ));

        $this->assertSame($expected, $deciders, $message);
    }

    /**
     * An open request as StageRequestRepository would read it, built by hand
     * so the test says who has which part in it. Nothing is saved.
     *
     * @param Stage     $to            the stage asked for (for an ICPS suggestion, always Registered Cultivar)
     * @param User      $requester     who asked
     * @param User      $adder         who added the plant
     * @param User|null $firstApprover who gave the first of two approvals, if anyone
     */
    private function request(
        Stage $to,
        User $requester,
        User $adder,
        ?User $firstApprover = null,
        RequestKind $kind = RequestKind::Stage
    ): StageRequest {
        return new StageRequest(
            id: 1,
            plantId: $this->plant->id,
            plantName: 'Big Red',
            plantCreatedBy: $adder->id,
            from: $to === Stage::Cultivar ? Stage::Select : Stage::Cultivar,
            to: $to,
            reason: 'Worth it.',
            changedSince: null,
            evidenceAsked: [],
            evidenceDecided: null,
            requestedBy: $requester->id,
            requestedByName: $requester->displayName,
            createdAt: '2026-12-07 00:00:00',
            status: RequestStatus::Open,
            decidedBy: null,
            decidedByName: null,
            decidedAt: null,
            decisionNote: null,
            firstApprovedBy: $firstApprover?->id,
            firstApprovedByName: $firstApprover?->displayName,
            kind: $kind,
            icpsAction: $kind === RequestKind::Icps ? 'set' : null,
            icpsName: $kind === RequestKind::Icps ? 'Scarlet Belle' : null
        );
    }

    /** The same member, blocked. */
    private function blocked(User $user): User
    {
        $this->db->updateById('users', $user->id, ['is_blocked' => 1]);
        $blocked = (new UserRepository($this->db))->findById($user->id);
        $this->assertTrue($blocked->isBlocked);

        return $blocked;
    }

    /** @param array<string, mixed> $settings the review.registered_cultivar part of the configuration */
    private function assertRule(int $moderatorApprovals, bool $adminAlone, array $settings): void
    {
        $rule = ApprovalRule::fromSettings($settings);

        $this->assertSame([$moderatorApprovals, $adminAlone], [$rule->moderatorApprovals, $rule->adminAlone], json_encode($settings));
    }
}
