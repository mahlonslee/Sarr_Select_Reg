<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Plants;

use PDOException;
use SarrSelectReg\Plants\Generation;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * The database's own rules on the generation columns (migration 0057, D230):
 * triggers for the list of generations, CHECKs for what may go together.
 *
 * The first two tests keep the migration and Plants\Generation in step: a new
 * generation in the code fails them until a migration follows.
 */
final class GenerationGuardTest extends ControllerTestCase
{
    private const TABLES = ['directional_crosses', 'plants'];

    public function testEveryTriggerListsExactlyTheGenerationsOfTheCode(): void
    {
        $expected = array_map(static fn (Generation $generation): string => $generation->value, Generation::cases());
        foreach (self::TABLES as $table) {
            foreach (['insert', 'update'] as $when) {
                $name = "{$table}_generation_guard_{$when}";
                $sql = (string) $this->db->fetchValue("SELECT sql FROM sqlite_master WHERE type = 'trigger' AND name = ?", [$name]);
                $this->assertSame([$expected], self::listsIn($sql, 'NOT IN'), $name);
            }
        }
    }

    public function testTheChecksNameExactlyTheBackcrossesOfTheCode(): void
    {
        $backcrosses = array_values(array_filter(Generation::cases(), static fn (Generation $generation): bool => $generation->isBackcross()));
        $expected = array_map(static fn (Generation $generation): string => $generation->value, $backcrosses);
        foreach (self::TABLES as $table) {
            $sql = (string) $this->db->fetchValue("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = ?", [$table]);
            $this->assertSame([$expected], self::listsIn($sql, 'generation IN'), $table);
        }
    }

    public function testAnUnknownGenerationIsRefused(): void
    {
        $plant = $this->directPlant();
        foreach (['directional_crosses' => $this->cross->id, 'plants' => $plant] as $table => $id) {
            $this->db->run("UPDATE $table SET generation = 'f1' WHERE id = ?", [$id]);
            $this->assertRefused("UPDATE $table SET generation = 'f9' WHERE id = $id", 'not a known generation');

            $row = (array) $this->db->fetchOne("SELECT * FROM $table WHERE id = ?", [$id]);
            unset($row['id']);
            $row['generation'] = 'F1'; // the stored values are lower case
            if ($table === 'directional_crosses') {
                $row['pod_parent_key'] = 'another pod parent';
            }
            $error = $this->assertThrows(PDOException::class, fn () => $this->db->insert($table, $row));
            $this->assertTrue(str_contains($error->getMessage(), 'not a known generation'), $error->getMessage());
        }
    }

    public function testCrossedBackToNeedsABackcrossWithTwoParents(): void
    {
        $plant = $this->directPlant();
        foreach (['directional_crosses' => $this->cross->id, 'plants' => $plant] as $table => $id) {
            $this->db->run("UPDATE $table SET generation = 'bc1', backcross_to = 'pod' WHERE id = ?", [$id]);
            $this->assertRefused("UPDATE $table SET backcross_to = 'both' WHERE id = $id");
            $this->assertRefused("UPDATE $table SET generation = 'f2' WHERE id = $id");
            $this->assertRefused("UPDATE $table SET generation = NULL WHERE id = $id");
        }
        $this->assertRefused("UPDATE plants SET pod_parent = NULL, pod_parent_key = NULL, pollen_parent = NULL, pollen_parent_key = NULL WHERE id = $plant");

        $self = $this->app()->directionalCrossService()->create($this->grower, ['pod_parent' => 'Leah', 'is_self' => true, 'generation' => 'bc1'], []);
        $this->assertRefused("UPDATE directional_crosses SET backcross_to = 'pod' WHERE id = {$self->id}");
    }

    public function testAPlantFromAGrowoutHasNoGenerationOfItsOwn(): void
    {
        $plant = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Big Red'], []);

        $this->assertRefused("UPDATE plants SET generation = 'f1' WHERE id = {$plant->id}");
    }

    private function directPlant(): int
    {
        return $this->app()->plantService()->createDirect($this->grower, ['pod_parent' => 'S. alata', 'pollen_parent' => 'S. minor'], [])->id;
    }

    private function assertRefused(string $sql, string $reason = 'CHECK constraint failed'): void
    {
        $error = $this->assertThrows(PDOException::class, fn () => $this->db->run($sql), $sql);
        $this->assertTrue(str_contains($error->getMessage(), $reason), $error->getMessage());
    }

    /** @return list<list<string>> the values of every "<words> ('a', 'b')" in the SQL */
    private static function listsIn(string $sql, string $words): array
    {
        preg_match_all('/' . $words . " \\(([^)]*)\\)/", $sql, $lists);

        return array_map(static function (string $list): array {
            preg_match_all("/'([^']*)'/", $list, $values);

            return $values[1];
        }, $lists[1]);
    }
}
