<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Cultivars;

use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Cultivars\CultivarLink;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\Stage;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * A plant and its cultivar kept in step (DECISIONS D246, D247): the record
 * made at Cultivar, one clone name for one cultivar, and what a move down, a
 * new name, a merge, a removal and the ICPS designation do to the link.
 */
final class CultivarLinkTest extends ControllerTestCase
{
    // ---- The stage decides ---------------------------------------------------

    public function testAPlantGetsItsCultivarWhenItReachesCultivar(): void
    {
        $plant = $this->plant('Goldie', 'select');
        $this->assertSame([null, 0], [$plant->cultivarId, $this->cultivars()]);

        $plant = $this->move($plant, 'cultivar');

        $this->assertSame(["Confirmed as 'Goldie' (CV-000001)", 1], [$plant->cultivarLine(), $this->cultivars()]);
        $this->assertSame("Confirmed as 'Goldie' (CV-000001)", $this->move($plant, 'registered_cultivar')->cultivarLine());
        $this->assertSame(
            [['action' => 'create', 'field' => 'name', 'new_value' => 'Goldie'], ['action' => 'edit', 'field' => 'confirmed_plant', 'new_value' => $plant->code()]],
            $this->db->fetchAll("SELECT action, field, new_value FROM change_log WHERE entity_type = 'cultivar' ORDER BY id")
        );
    }

    public function testBelowCultivarItIsOnlyLabelledAndTheRecordStays(): void
    {
        $plant = $this->move($this->plant('Goldie', 'cultivar'), 'select');
        $this->assertSame([CultivarLink::Labelled, 'Goldie', 1], [$plant->cultivarLink, $plant->cultivarName, $this->cultivars()]);

        // The name is free again, and another plant takes the same record.
        $second = $this->plant('GOLDIE', 'cultivar');
        $this->assertSame(["Confirmed as 'Goldie' (CV-000001)", 1], [$second->cultivarLine(), $this->cultivars()]);
        $refused = $this->assertThrows(ValidationException::class, fn () => $this->move($plant, 'cultivar'));
        $this->assertTrue(str_contains($refused->errors()['stage'], $second->code()));
    }

    // ---- One clone name, one cultivar ----------------------------------------

    public function testTheSameCloneNameIsRefusedWhateverTheSpecies(): void
    {
        $first = $this->plant('Goldie', 'cultivar', 'flava');
        $second = $this->plant('Goldie', 'select', 'leucophylla');

        $refused = $this->assertThrows(ValidationException::class, fn () => $this->move($second, 'cultivar'));
        $this->assertTrue(str_contains($refused->errors()['stage'], "is already that of {$first->code()}"));
        $this->assertSame(Stage::Select, $this->reread($second)->stage);
    }

    public function testRenamingThePlantRenamesItsCultivarButNotToAnothersName(): void
    {
        $plant = $this->plant('Goldie', 'cultivar');
        $this->move($this->plant('Old Gold', 'cultivar'), 'select'); // CV-000002, without a plant now
        $edit = fn (string $name): bool => $this->app()->plantService()->update($this->grower, $plant->id, ['no_cross' => true, 'clone_name' => $name], []);

        $edit('Golden Girl');
        $this->assertSame("Confirmed as 'Golden Girl' (CV-000001)", $this->reread($plant)->cultivarLine());
        $this->assertSame('golden girl', $this->db->fetchValue('SELECT name_key FROM cultivars WHERE id = 1'));

        $refused = $this->assertThrows(ValidationException::class, fn () => $edit('old gold'));
        $this->assertTrue(str_contains($refused->errors()['clone_name'], 'CV-000002'));
        $this->assertSame('Golden Girl', $this->reread($plant)->cultivarName);
    }

    // ---- Merging, removing, restoring ----------------------------------------

    public function testAConfirmedPlantIsKeptInAMerge(): void
    {
        $confirmed = $this->plant('Goldie', 'cultivar');
        $other = $this->plant('Goldie');
        $removal = $this->app()->plantRemovalService();

        $refused = $this->assertThrows(ValidationException::class, fn () => $removal->merge($this->moderator, $confirmed->id, $other->code(), 'Same plant'));
        $this->assertTrue(str_contains(implode(' ', $refused->errors()), $confirmed->code()));

        $removal->merge($this->moderator, $other->id, $confirmed->code(), 'Same plant');
        $this->assertTrue($this->reread($confirmed)->isConfirmed());
    }

    public function testAMergePassesALabelOnOnlyToARecordWithoutACultivar(): void
    {
        $this->plant('Goldie', 'cultivar');
        $this->plant('Bris', 'cultivar');
        [$plain, $bris] = [$this->plant('Tray 4'), $this->labelled('Tray 5', 'bris')];
        $removal = $this->app()->plantRemovalService();

        $removal->merge($this->moderator, $this->labelled('Tray 6', 'goldie')->id, $plain->code(), 'Same plant');
        $this->assertSame("Labelled as 'Goldie' (CV-000001)", $this->reread($plain)->cultivarLine());

        $removal->merge($this->moderator, $this->labelled('Tray 7', 'goldie')->id, $bris->code(), 'Same plant');
        $this->assertSame("Labelled as 'Bris' (CV-000002)", $this->reread($bris)->cultivarLine(), 'Its own label stays.');
    }

    public function testARemovedPlantKeepsItsLinkAndComesBackOnlyWhileTheNameIsFree(): void
    {
        $first = $this->plant('Goldie', 'cultivar');
        $removal = $this->app()->plantRemovalService();
        $removal->remove($this->moderator, $first->id, 'Entered twice');
        $this->assertTrue($this->reread($first)->isConfirmed());
        $removal->restore($this->moderator, $first->id);
        $this->assertSame("Confirmed as 'Goldie' (CV-000001)", $this->reread($first)->cultivarLine());

        $removal->remove($this->moderator, $first->id, 'Entered twice');
        $second = $this->plant('Goldie', 'cultivar');
        $this->assertThrows(ValidationException::class, fn () => $removal->restore($this->moderator, $first->id));
        $this->assertTrue($this->reread($first)->isRemoved() && $this->reread($second)->isConfirmed());
    }

    // ---- The ICPS designation ------------------------------------------------

    public function testTheDesignationStaysWithTheCultivarWhenItsPlantIsRemoved(): void
    {
        $first = $this->plant('Goldie');
        $this->app()->icpsService()->set($this->admin, $first->id, 'Goldie', 'CPN 31(2)');
        $this->app()->plantRemovalService()->remove($this->moderator, $first->id, 'Entered twice');

        // Asked for as a Cultivar, the next plant of that name is a Registered Cultivar at once (D102).
        $second = $this->plant('Goldie', 'cultivar');
        $this->assertSame([Stage::RegisteredCultivar, true, 'CPN 31(2)'], [$second->stage, $second->icpsRegistered, $second->icpsNote]);
        $notes = array_map(static fn ($change): string => $change->note, $this->app()->plantStageService()->history($second));
        $this->assertTrue(str_contains($notes[0], 'is registered with the ICPS (CV-000001)'));
    }

    // ---- Helpers -------------------------------------------------------------

    private function plant(string $cloneName, ?string $stage = null, string $species = ''): Plant
    {
        $plant = $this->app()->plantService()->createDirect($this->grower, ['no_cross' => true, 'clone_name' => $cloneName, 'species_or_hybrid' => $species], []);

        return $stage === null ? $plant : $this->move($plant, $stage);
    }

    private function move(Plant $plant, string $stage): Plant
    {
        return $this->app()->plantStageService()->change($this->admin, $plant->id, $stage, 'A well-known plant.');
    }

    private function labelled(string $cloneName, string $cultivarKey): Plant
    {
        $plant = $this->plant($cloneName);
        $this->app()->cultivarLinkService()->label($this->grower, $plant, $this->app()->cultivarRepository()->named($cultivarKey));

        return $this->reread($plant);
    }

    private function reread(Plant $plant): Plant
    {
        return $this->app()->plantRepository()->find($plant->id) ?? $this->fail('The plant is gone.');
    }

    private function cultivars(): int
    {
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM cultivars');
    }
}
