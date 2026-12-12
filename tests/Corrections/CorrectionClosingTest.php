<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Corrections;

use SarrSelectReg\Corrections\CorrectionTarget;
use SarrSelectReg\Stages\RequestStatus;
use SarrSelectReg\Users\UserAdminService;

/**
 * The site closes open suggestions that can no longer be decided
 * (DECISIONS D162 (8)): when the plant is removed or merged (D94), and when
 * the suggester is blocked. Ended ones and others' stay as they are.
 */
final class CorrectionClosingTest extends CorrectionTestCase
{
    public function testRemovingThePlantClosesItsOpenSuggestions(): void
    {
        $open = $this->suggestName();
        $ended = $this->suggestName('Big Red Dawn', $this->thirdGrower);
        $this->corrections->withdraw($this->thirdGrower, $ended->id);
        $crossSuggestion = $this->corrections->suggest($this->otherGrower, CorrectionTarget::Growout, $this->growout->id, 'germinated', '11', 'Counted again today.');

        $this->app()->plantRemovalService()->remove($this->moderator, $this->plant->id, 'Entered by mistake');

        $repository = $this->app()->correctionRepository();
        $closed = $repository->find($open->id);
        $this->assertSame([RequestStatus::Closed, $this->moderator->id, 'The plant record was removed'], [$closed->status, $closed->decidedBy, $closed->decisionNote]);
        $this->assertSame(RequestStatus::Withdrawn, $repository->find($ended->id)->status);
        $this->assertTrue($repository->find($crossSuggestion->id)->isOpen(), 'Another record\'s.');
    }

    public function testMergingClosesOnlyThePlantMergedAway(): void
    {
        $other = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Pale One'], []);
        $onMerged = $this->corrections->suggest($this->otherGrower, CorrectionTarget::Plant, $other->id, 'name', 'Pale Two', 'Its tag says Pale Two.');
        $onKept = $this->suggestName();

        $this->app()->plantRemovalService()->merge($this->moderator, $other->id, $this->plant->code(), 'The same plant');

        $repository = $this->app()->correctionRepository();
        $closed = $repository->find($onMerged->id);
        $this->assertSame([RequestStatus::Closed, 'The plant record was merged into SARR-000001'], [$closed->status, $closed->decisionNote]);
        $this->assertTrue($repository->find($onKept->id)->isOpen());
    }

    public function testBlockingTheSuggesterClosesTheirOpenSuggestions(): void
    {
        $theirs = $this->suggestName();
        $onCross = $this->corrections->suggest($this->otherGrower, CorrectionTarget::SeedCross, $this->seedCross->id, 'seed_count', '300', 'From the seed packet.');
        $someoneElses = $this->suggestName('Big Red Dawn', $this->thirdGrower);

        $this->app()->userAdminService()->block($this->admin, $this->otherGrower->id, 'Spam');

        $repository = $this->app()->correctionRepository();
        foreach ([$theirs, $onCross] as $made) {
            $closed = $repository->find($made->id);
            $this->assertSame([RequestStatus::Closed, $this->admin->id, UserAdminService::CORRECTION_CLOSED_NOTE], [$closed->status, $closed->decidedBy, $closed->decisionNote]);
        }
        $this->assertTrue($repository->find($someoneElses->id)->isOpen());
        $this->assertSame(['create', 'create', 'create', 'close', 'close'], $this->loggedActions());
    }
}
