<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Plants;

use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * "I grow this plant" on the Add a plant form: ticked on a direct entry
 * (D37), unticked when the form records a cross's parent ("Create this
 * parent's record", D173), since the member often does not hold that parent.
 */
final class ParentRecordFormTest extends ControllerTestCase
{
    private const GROWS_IT_TICKED = '<input type="checkbox" name="grows_it" value="1" checked>';
    private const GROWS_IT_UNTICKED = '<input type="checkbox" name="grows_it" value="1" >';

    public function testADirectEntryStartsWithTheBoxTicked(): void
    {
        $page = $this->send('GET', '/plants/new', $this->grower)->body();

        $this->assertTrue(str_contains($page, self::GROWS_IT_TICKED));
    }

    public function testAParentsRecordStartsWithTheBoxUnticked(): void
    {
        $page = $this->send('GET', '/plants/new', $this->otherGrower, [], ['parent_of' => 'DC-000001', 'side' => 'pollen'])->body();

        $this->assertTrue(str_contains($page, '<input type="hidden" name="parent_of" value="DC-000001">'));
        $this->assertTrue(str_contains($page, self::GROWS_IT_UNTICKED));
        $this->assertFalse(str_contains($page, self::GROWS_IT_TICKED));
    }

    public function testAParentsRecordSavedWithoutTheBoxIsNotInTheCollection(): void
    {
        $this->send('POST', '/plants/new', $this->otherGrower, ['parent_of' => 'DC-000001', 'side' => 'pollen', 'name' => 'S. purpurea Big Lip', 'no_cross' => '1']);

        $this->assertSame(0, (int) $this->db->fetchValue('SELECT COUNT(*) FROM grower_copies'));
        $this->assertSame(1, (int) $this->db->fetchValue('SELECT COUNT(*) FROM plants'));
    }
}
