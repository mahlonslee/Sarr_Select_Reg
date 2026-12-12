<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Collections;

use SarrSelectReg\Collections\GrowerCopy;
use SarrSelectReg\Collections\GrowerCopyCloneService;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * The rules for the clones listed inside a grower copy (DECISIONS D38).
 * $copy is $grower's copy of SARR-000001.
 */
final class GrowerCopyCloneTest extends ControllerTestCase
{
    private GrowerCopyCloneService $clones;
    private GrowerCopy $copy;

    public function setUp(): void
    {
        parent::setUp();
        $this->clones = $this->app()->growerCopyCloneService();
        $plant = $this->app()->plantService()->createDirect($this->grower, ['no_cross' => true, 'grows_it' => true], []);
        $this->copy = $this->app()->growerCopyRepository()->findFor($plant->id, $this->grower->id);
    }

    public function testClonesAreListedOneLineEachWithALabel(): void
    {
        $this->assertSame([], $this->listed(), 'Listing clones is optional.');

        $bog = $this->clones->add($this->grower, $this->copy->id, '  bog   bed ');
        $this->clones->add($this->grower, $this->copy->id, 'greenhouse pot 2');

        $this->assertSame('bog bed', $bog->label);
        $this->assertSame(['bog bed', 'greenhouse pot 2'], array_column($this->listed(), 'label'));
        $this->assertSame(2, $this->app()->growerCopyRepository()->find($this->copy->id)->growingClones);
        $this->assertSame('bog bed', $this->db->fetchValue("SELECT note FROM change_log WHERE entity_type = 'grower_copy_clone' AND action = 'create' AND entity_id = ?", [$bog->id]));
    }

    public function testALabelIsRequiredAndCanBeChanged(): void
    {
        foreach (['', '   ', str_repeat('n', GrowerCopyCloneService::LABEL_MAX + 1)] as $label) {
            $error = $this->assertThrows(ValidationException::class, fn () => $this->clones->add($this->grower, $this->copy->id, $label));
            $this->assertTrue(isset($error->errors()['label']));
        }
        $clone = $this->clones->add($this->grower, $this->copy->id, 'pot 1');

        $this->assertFalse($this->clones->relabel($this->grower, $this->copy->id, $clone->id, 'pot 1'));
        $this->assertTrue($this->clones->relabel($this->grower, $this->copy->id, $clone->id, 'pot 1, north bench'));
        $this->assertSame('pot 1, north bench', $this->listed()[0]->label);
        $this->assertThrows(ValidationException::class, fn () => $this->clones->relabel($this->grower, $this->copy->id, $clone->id, ''));
    }

    public function testACloneIsEndedOnItsOwnAndTheCopyGoesOn(): void
    {
        $clone = $this->clones->add($this->grower, $this->copy->id, 'bog bed');
        $this->clones->add($this->grower, $this->copy->id, 'pot 2');

        $missing = $this->assertThrows(ValidationException::class, fn () => $this->clones->end($this->grower, $this->copy->id, $clone->id, []));
        $this->assertTrue(isset($missing->errors()['ended_date']));

        // Not before the plant was acquired, as for the copy itself.
        $this->app()->growerCopyService()->update($this->grower, $this->copy->id, ['acquired_date' => ['year' => '2025'], 'show_holder' => true], []);
        $early = $this->assertThrows(ValidationException::class, fn () => $this->clones->end($this->grower, $this->copy->id, $clone->id, ['ended_date' => ['year' => '2024']]));
        $this->assertTrue(isset($early->errors()['ended_date']));

        $copyEnded = $this->clones->end($this->grower, $this->copy->id, $clone->id, ['ended_date' => ['year' => '2026'], 'ended_note' => 'given away']);
        $this->assertFalse($copyEnded);
        $ended = $this->listed()[0];
        $this->assertFalse($ended->isGrowing());
        $this->assertSame('given away', $ended->endedNote);

        $copy = $this->app()->growerCopyRepository()->find($this->copy->id);
        $this->assertTrue($copy->isGrowing(), 'Another clone is still growing, so the copy goes on (D54).');
        $this->assertSame(1, $copy->growingClones);
        $this->assertThrows(ValidationException::class, fn () => $this->clones->end($this->grower, $this->copy->id, $clone->id, ['ended_date' => ['year' => '2026']]));

        $this->clones->reopen($this->grower, $this->copy->id, $clone->id);
        $this->assertTrue($this->listed()[0]->isGrowing());
        $this->assertThrows(ValidationException::class, fn () => $this->clones->reopen($this->grower, $this->copy->id, $clone->id));
        $this->assertSame(1, (int) $this->db->fetchValue("SELECT COUNT(*) FROM change_log WHERE entity_type = 'grower_copy_clone' AND action = 'end' AND note = 'given away'"));
        $this->assertSame(1, (int) $this->db->fetchValue("SELECT COUNT(*) FROM change_log WHERE entity_type = 'grower_copy_clone' AND action = 'reopen'"));
    }

    public function testOnlyThoseWhoMayChangeTheCopyMayChangeItsClones(): void
    {
        $clone = $this->clones->add($this->grower, $this->copy->id, 'bog bed');

        foreach ([
            fn () => $this->clones->add($this->otherGrower, $this->copy->id, 'not mine'),
            fn () => $this->clones->relabel($this->otherGrower, $this->copy->id, $clone->id, 'not mine'),
            fn () => $this->clones->end($this->otherGrower, $this->copy->id, $clone->id, ['ended_date' => ['year' => '2026']]),
            fn () => $this->clones->reopen($this->otherGrower, $this->copy->id, $clone->id),
        ] as $attempt) {
            $this->assertSame(403, $this->assertThrows(HttpException::class, $attempt)->status());
        }
        $this->assertSame(['bog bed'], array_column($this->listed(), 'label'));

        // A Moderator may, with a reason that is kept in the change log (D61).
        $noReason = $this->assertThrows(ValidationException::class, fn () => $this->clones->relabel($this->moderator, $this->copy->id, $clone->id, 'bog bed (east)'));
        $this->assertTrue(isset($noReason->errors()['reason']));
        $this->assertSame('bog bed', $this->listed()[0]->label);
        $this->assertTrue($this->clones->relabel($this->moderator, $this->copy->id, $clone->id, 'bog bed (east)', 'The holder asked'));
        $this->assertSame(1, (int) $this->db->fetchValue("SELECT COUNT(*) FROM change_log WHERE entity_type = 'grower_copy_clone' AND action = 'moderator_edit' AND note = 'The holder asked'"));
    }

    public function testEndingTheLastCloneStillGrowingEndsTheCopy(): void
    {
        $bog = $this->clones->add($this->grower, $this->copy->id, 'bog bed');
        $pot = $this->clones->add($this->grower, $this->copy->id, 'pot 2');
        $copies = $this->app()->growerCopyRepository();

        $this->assertFalse($this->clones->end($this->grower, $this->copy->id, $bog->id, ['ended_date' => ['year' => '2025']]));
        $this->assertTrue($copies->find($this->copy->id)->isGrowing(), 'One clone remains (D54).');

        // The last one: the copy ends with it, with the same date and note (D59).
        $last = ['ended_date' => ['year' => '2026', 'month' => '8'], 'ended_note' => 'rotted'];
        $this->assertTrue($this->clones->end($this->grower, $this->copy->id, $pot->id, $last));
        $copy = $copies->find($this->copy->id);
        $this->assertFalse($copy->isGrowing());
        $this->assertSame('2026-08', $copy->endedDate->toStored());
        $this->assertSame('rotted', $copy->endedNote);
        $this->assertSame(0, $this->app()->growerCopyReader()->holdersOf($this->app()->plantRepository()->find($copy->plantId))['count'], 'No longer counted (D39).');
        $this->assertSame(1, (int) $this->db->fetchValue("SELECT COUNT(*) FROM change_log WHERE entity_type = 'grower_copy' AND action = 'end' AND entity_id = ?", [$copy->id]));

        // Set back in two steps: the copy first, then the clone.
        $this->assertThrows(ValidationException::class, fn () => $this->clones->reopen($this->grower, $this->copy->id, $pot->id));
        $this->app()->growerCopyService()->reopen($this->grower, $this->copy->id);
        $this->clones->reopen($this->grower, $this->copy->id, $pot->id);
        $this->assertSame(1, $copies->find($this->copy->id)->growingClones);
    }

    public function testACopyWithNoClonesListedIsNotEndedByThisRule(): void
    {
        // Listing clones is optional (D38): a copy without any simply goes on.
        $this->assertSame([], $this->listed());
        $this->assertTrue($this->app()->growerCopyRepository()->find($this->copy->id)->isGrowing());
    }

    public function testACloneIsReachedOnlyThroughItsOwnCopy(): void
    {
        $clone = $this->clones->add($this->grower, $this->copy->id, 'bog bed');
        // Olive's own copy of the same plant: she may change it, but the clone is not in it.
        $olives = $this->app()->growerCopyService()->add($this->otherGrower, $this->copy->plantId);

        $error = $this->assertThrows(HttpException::class, fn () => $this->clones->relabel($this->otherGrower, $olives->id, $clone->id, 'taken over'));
        $this->assertSame(404, $error->status());
        $this->assertSame('bog bed', $this->listed()[0]->label);
    }

    public function testClonesOfAnEndedCopyAreKeptButLocked(): void
    {
        $clone = $this->clones->add($this->grower, $this->copy->id, 'bog bed');
        $this->app()->growerCopyService()->end($this->grower, $this->copy->id, ['ended_date' => ['year' => '2026']]);

        $this->assertTrue($this->listed()[0]->isGrowing(), 'The line is kept as it was.');
        foreach ([
            fn () => $this->clones->add($this->grower, $this->copy->id, 'pot 2'),
            fn () => $this->clones->end($this->grower, $this->copy->id, $clone->id, ['ended_date' => ['year' => '2026']]),
        ] as $attempt) {
            $this->assertTrue(str_contains($this->assertThrows(ValidationException::class, $attempt)->errors()['form'], 'Re-open'));
        }
    }

    /** @return list<\SarrSelectReg\Collections\GrowerCopyClone> */
    private function listed(): array
    {
        return $this->app()->growerCopyRepository()->clones($this->copy->id);
    }
}
