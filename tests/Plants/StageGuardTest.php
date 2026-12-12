<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Plants;

use PDOException;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\Stage;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * The database guards on the stage columns (migration 0044, D161 point 12):
 * triggers that refuse a value outside Plants\Stage in plants.stage and in
 * plant_stage_history.from_stage / to_stage.
 *
 * The first test keeps the triggers' list and Stage::cases() in step: a new
 * stage added in the code fails it until a migration re-creates the triggers.
 */
final class StageGuardTest extends ControllerTestCase
{
    /** The four triggers made by 0044. */
    private const TRIGGERS = [
        'plants_stage_guard_insert',
        'plants_stage_guard_update',
        'plant_stage_history_stage_guard_insert',
        'plant_stage_history_stage_guard_update',
    ];

    private Plant $plant;

    public function setUp(): void
    {
        parent::setUp();
        $this->plant = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Big Red'], []);
    }

    public function testEveryTriggerListsExactlyTheStagesOfTheCode(): void
    {
        $expected = array_map(static fn (Stage $stage): string => $stage->value, Stage::cases());
        sort($expected);

        foreach (self::TRIGGERS as $name) {
            $sql = $this->db->fetchValue("SELECT sql FROM sqlite_master WHERE type = 'trigger' AND name = ?", [$name]);
            $this->assertTrue(is_string($sql), "Trigger $name exists.");

            // Every "NOT IN (...)" list in the trigger, as sorted values.
            preg_match_all('/NOT IN \(([^)]*)\)/', (string) $sql, $lists);
            $this->assertTrue($lists[1] !== [], "Trigger $name has a NOT IN list.");
            foreach ($lists[1] as $list) {
                preg_match_all("/'([^']*)'/", $list, $values);
                $found = $values[1];
                sort($found);
                $this->assertSame($expected, $found, "Trigger $name lists the stages of Plants\\Stage");
            }
        }
    }

    public function testAKnownStageIsStillAccepted(): void
    {
        $this->db->run("UPDATE plants SET stage = 'candidate' WHERE id = ?", [$this->plant->id]);
        $this->assertSame('candidate', $this->db->fetchValue('SELECT stage FROM plants WHERE id = ?', [$this->plant->id]));

        $this->insertHistory('individual', 'candidate');
        $this->assertSame(1, (int) $this->db->fetchValue('SELECT COUNT(*) FROM plant_stage_history WHERE plant_id = ?', [$this->plant->id]));
    }

    public function testAnUnknownStageIsRefusedOnAPlant(): void
    {
        $update = $this->assertThrows(PDOException::class, fn () => $this->db->run("UPDATE plants SET stage = 'champion' WHERE id = ?", [$this->plant->id]));
        $this->assertTrue(str_contains($update->getMessage(), 'not a known stage'), 'The refusal says why.');
        // Case matters: the stored values are lower case.
        $this->assertThrows(PDOException::class, fn () => $this->db->run("UPDATE plants SET stage = 'Candidate' WHERE id = ?", [$this->plant->id]));
        $this->assertSame('individual', $this->db->fetchValue('SELECT stage FROM plants WHERE id = ?', [$this->plant->id]));

        // A copy of the plant's row with only the stage changed is refused too.
        $row = $this->db->fetchOne('SELECT * FROM plants WHERE id = ?', [$this->plant->id]);
        unset($row['id']);
        $row['stage'] = 'unknown';
        $insert = $this->assertThrows(PDOException::class, fn () => $this->db->insert('plants', $row));
        $this->assertTrue(str_contains($insert->getMessage(), 'not a known stage'), 'Refused by the guard, not for another reason.');
    }

    public function testAnUnknownStageIsRefusedInTheHistory(): void
    {
        $history = $this->assertThrows(PDOException::class, fn () => $this->insertHistory('seedling', 'candidate'));
        $this->assertTrue(str_contains($history->getMessage(), 'not a known stage'), 'Refused by the guard.');
        $this->assertThrows(PDOException::class, fn () => $this->insertHistory('individual', 'champion'));

        $id = $this->insertHistory('individual', 'candidate');
        $this->assertThrows(PDOException::class, fn () => $this->db->run("UPDATE plant_stage_history SET to_stage = 'x' WHERE id = ?", [$id]));
        $this->assertSame('candidate', $this->db->fetchValue('SELECT to_stage FROM plant_stage_history WHERE id = ?', [$id]));
    }

    private function insertHistory(string $from, string $to): int
    {
        return $this->db->insert('plant_stage_history', [
            'plant_id'   => $this->plant->id,
            'from_stage' => $from,
            'to_stage'   => $to,
            'note'       => 'Test',
            'changed_by' => $this->grower->id,
            'changed_at' => '2026-12-10 12:00:00',
        ]);
    }
}
