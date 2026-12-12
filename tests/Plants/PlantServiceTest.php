<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Plants;

use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Crosses\GrowoutService;
use SarrSelectReg\Fields\RecordType;
use SarrSelectReg\Plants\PlantService;
use SarrSelectReg\Plants\Stage;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * The rules for Individual Plant Records (DECISIONS D17-D24). The sample chain
 * comes from ControllerTestCase: DC-1 (S. flava × S. purpurea) > SC-1 > GO-1,
 * sown 2026 with 10 germinated, all added by $grower.
 */
final class PlantServiceTest extends ControllerTestCase
{
    private PlantService $plants;

    public function setUp(): void
    {
        parent::setUp();
        $this->plants = $this->app()->plantService();
    }

    public function testAPlantPickedFromAGrowoutGetsAnIdAndTheCrossParents(): void
    {
        $plant = $this->plants->pickOut($this->grower, $this->growout->id, ['name' => ' Clone  3 ', 'picked_date' => ['year' => '2027']], []);

        $this->assertSame('SARR-000001', $plant->code());
        $this->assertSame('Clone 3', $plant->name);
        $this->assertSame(Stage::Individual, $plant->stage);
        $this->assertSame('GO-000001', $plant->growoutCode());
        $this->assertSame('SC-000001', $plant->seedCrossCode());
        $this->assertSame('DC-000001', $plant->directionalCrossCode());
        $this->assertSame('S. flava × S. purpurea', $plant->parentsTitle());
        $this->assertSame('2027', $plant->pickedDate->format());
        $this->assertSame(
            'picked from GO-000001',
            $this->db->fetchValue("SELECT note FROM change_log WHERE entity_type = 'plant' AND action = 'create'")
        );
    }

    public function testOnlyThePersonWhoAddedTheGrowoutMayPickFromIt(): void
    {
        // Not another grower, and not a Moderator or Admin either (D53).
        foreach ([$this->otherGrower, $this->moderator, $this->admin] as $user) {
            $error = $this->assertThrows(HttpException::class, fn () => $this->plants->pickOut($user, $this->growout->id, [], []));
            $this->assertSame(403, $error->status(), $user->displayName);
        }

        $this->assertSame('SARR-000001', $this->plants->pickOut($this->grower, $this->growout->id, [], [])->code());
    }

    public function testNoMorePlantsThanGerminatedCanBePicked(): void
    {
        $this->setGerminated('2');
        $this->plants->pickOut($this->grower, $this->growout->id, [], []);
        $this->plants->pickOut($this->grower, $this->growout->id, [], []);

        $error = $this->assertThrows(ValidationException::class, fn () => $this->plants->pickOut($this->grower, $this->growout->id, [], []));
        $this->assertTrue(isset($error->errors()['form']));
        $this->assertSame(2, $this->app()->plantRepository()->countForGrowout($this->growout->id));
    }

    public function testLossesDoNotReduceTheRoomAndNoCountMeansNoLimit(): void
    {
        $this->setGerminated('1');
        $this->app()->growoutLossService()->addLoss($this->grower, $this->growout->id, ['loss_date' => ['year' => '2026'], 'lost' => '1']);
        // The one seedling was lost, but it may still get a record (it may have had one before it died).
        $this->plants->pickOut($this->grower, $this->growout->id, [], []);

        $other = $this->app()->growoutService()->create($this->grower, $this->seedCross, [
            'grower' => GrowoutService::GROWER_MEMBER, 'sown_date' => ['year' => '2026'],
        ], []);
        for ($n = 0; $n < 3; $n++) {
            $this->plants->pickOut($this->grower, $other->id, [], []);
        }
        $this->assertSame(3, $this->app()->plantRepository()->countForGrowout($other->id));
    }

    public function testGerminatedCannotBeEditedBelowThePlantsPickedOut(): void
    {
        $this->plants->pickOut($this->grower, $this->growout->id, [], []);
        $this->plants->pickOut($this->grower, $this->growout->id, [], []);

        $error = $this->assertThrows(ValidationException::class, fn () => $this->setGerminated('1'));
        $this->assertTrue(isset($error->errors()['germinated']));
        $this->setGerminated('2');
    }

    public function testAPlantCannotBePickedOutBeforeTheSeedWasSown(): void
    {
        $error = $this->assertThrows(ValidationException::class, fn () => $this->plants->pickOut(
            $this->grower,
            $this->growout->id,
            ['picked_date' => ['year' => '2025']],
            []
        ));
        $this->assertSame(['picked_date'], array_keys($error->errors()));
    }

    public function testADirectEntryNeedsBothParentsOrNone(): void
    {
        $error = $this->assertThrows(ValidationException::class, fn () => $this->plants->createDirect($this->otherGrower, ['pod_parent' => 'S. alata'], []));
        $this->assertSame(['pollen_parent'], array_keys($error->errors()));

        $crossed = $this->plants->createDirect($this->otherGrower, ['pod_parent' => 'S. alata', 'pollen_parent' => 'unknown'], []);
        $this->assertSame('S. alata × unknown', $crossed->parentsTitle());
        $this->assertFalse($crossed->isFromGrowout());

        // Ticking "not from a recorded cross" leaves both empty, whatever was typed.
        $species = $this->plants->createDirect($this->otherGrower, ['no_cross' => true, 'pod_parent' => 'ignored', 'name' => 'Old clone'], []);
        $this->assertFalse($species->hasParents());
        $this->assertSame(null, $species->parentsTitle());
        $this->assertSame('direct entry', $this->db->fetchValue("SELECT note FROM change_log WHERE entity_type = 'plant' AND entity_id = ?", [$species->id]));
    }

    public function testNamesAreOptionalNeedNotBeUniqueAndHaveALimit(): void
    {
        $input = ['no_cross' => true, 'name' => 'Big Red'];
        $first = $this->plants->createDirect($this->grower, $input, []);
        $second = $this->plants->createDirect($this->otherGrower, $input, []);
        $unnamed = $this->plants->createDirect($this->grower, ['no_cross' => true], []);

        $this->assertSame($first->name, $second->name);
        $this->assertSame(null, $unnamed->name);
        $error = $this->assertThrows(ValidationException::class, fn () => $this->plants->createDirect(
            $this->grower,
            ['no_cross' => true, 'name' => str_repeat('a', PlantService::NAME_MAX + 1)],
            []
        ));
        $this->assertTrue(isset($error->errors()['name']));
    }

    public function testThePersonWhoAddedItAndModeratorsCanEditOthersCannot(): void
    {
        $plant = $this->plants->createDirect($this->grower, ['pod_parent' => 'A', 'pollen_parent' => 'B'], []);
        $input = ['name' => 'Renamed', 'pod_parent' => 'A', 'pollen_parent' => 'C'];

        $error = $this->assertThrows(HttpException::class, fn () => $this->plants->update($this->otherGrower, $plant->id, $input, []));
        $this->assertSame(403, $error->status());

        $this->assertTrue($this->plants->update($this->grower, $plant->id, $input, []));
        $this->assertFalse($this->plants->update($this->moderator, $plant->id, $input + ['reason' => 'Checked'], []), 'Nothing left to change.');

        $saved = $this->app()->plantRepository()->find($plant->id);
        $this->assertSame('Renamed', $saved->name);
        $this->assertSame('A × C', $saved->parentsTitle());
        // One entry per changed field: the name and the pollen parent (not their search keys).
        $this->assertSame(2, (int) $this->db->fetchValue("SELECT COUNT(*) FROM change_log WHERE entity_type = 'plant' AND action = 'edit'"));
    }

    public function testAPlantFromAGrowoutFollowsTheCrossParents(): void
    {
        $plant = $this->plants->pickOut($this->grower, $this->growout->id, [], []);

        // Parents sent with an edit are not read for a plant from a growout.
        $this->plants->update($this->grower, $plant->id, ['name' => 'Seedling A', 'pod_parent' => 'X', 'pollen_parent' => 'Y'], []);
        $this->assertSame('S. flava × S. purpurea', $this->app()->plantRepository()->find($plant->id)->parentsTitle());

        // Correcting the cross corrects the plant.
        $this->app()->directionalCrossService()->update($this->grower, $this->cross->id, [
            'pod_parent' => 'S. flava var. rugelii', 'pollen_parent' => 'S. purpurea',
        ], []);
        $this->assertSame('S. flava var. rugelii × S. purpurea', $this->app()->plantRepository()->find($plant->id)->parentsTitle());
    }

    public function testCustomFieldsAreSavedWithThePlant(): void
    {
        $this->makeField(RecordType::Plant, 'Pitcher colour', 'short_text', ['is_required' => true]);

        $error = $this->assertThrows(ValidationException::class, fn () => $this->plants->createDirect($this->grower, ['no_cross' => true], []));
        $this->assertTrue(isset($error->errors()['custom.pitcher_colour']));
        $this->assertSame(0, (int) $this->db->fetchValue('SELECT COUNT(*) FROM plants'), 'Nothing saved when a custom field is wrong.');

        $plant = $this->plants->createDirect($this->grower, ['no_cross' => true], ['pitcher_colour' => 'red']);
        $this->assertSame(['pitcher_colour' => 'red'], $this->app()->fieldValueService()->load(RecordType::Plant, $plant->id));
    }

    public function testSearchFindsNamesAndParentsOwnOrFromTheCross(): void
    {
        $picked = $this->plants->pickOut($this->grower, $this->growout->id, ['name' => 'Big Red'], []);
        $direct = $this->plants->createDirect($this->grower, ['pod_parent' => 'S. alata', 'pollen_parent' => 'S. Flava'], []);
        $species = $this->plants->createDirect($this->grower, ['no_cross' => true, 'name' => 'Hurricane Creek'], []);
        $search = $this->app()->plantSearch();
        $codes = static fn (array $found): array => array_map(static fn ($plant): string => $plant->code(), $found['rows']);

        $this->assertSame([$species->code(), $direct->code(), $picked->code()], $codes($search->plantsNamed('')));
        $this->assertSame([$picked->code()], $codes($search->plantsNamed('big  RED')));
        $this->assertSame([$direct->code(), $picked->code()], $codes($search->plantsNamed('flava')));
        $this->assertSame([$picked->code()], $codes($search->plantsNamed('flava x')));
        $this->assertSame([], $codes($search->plantsNamed('100%')));

        $second = $search->plantsNamed('', null, 2, 2);
        $this->assertSame(3, $second['pagination']->total);
        $this->assertSame([$picked->code()], $codes($second));
    }

    public function testSearchFindsPodAndPollenTypedInPartAsOnTheCrossList(): void
    {
        $picked = $this->plants->pickOut($this->grower, $this->growout->id, [], []);
        $direct = $this->plants->createDirect($this->grower, ['pod_parent' => 'S. purpurea', 'pollen_parent' => 'S. flava'], []);
        $this->plants->createDirect($this->grower, ['no_cross' => true, 'name' => 'Species clone'], []);
        $search = $this->app()->plantSearch();
        $codes = static fn (array $found): array => array_map(static fn ($plant): string => $plant->code(), $found['rows']);

        // The stored names are "S. flava" and "S. purpurea"; each half is looked for in its own parent.
        $this->assertSame([$picked->code()], $codes($search->plantsNamed('flava x purpurea')));
        $this->assertSame([$direct->code()], $codes($search->plantsNamed('PURPUREA × flava')));
        // A lone hybrid sign matches plants with parents only, not the one with none.
        $this->assertSame([$direct->code(), $picked->code()], $codes($search->plantsNamed('×')));
    }

    public function testAGrowoutCannotBeSownAfterItsPlantsWerePickedOut(): void
    {
        $plant = $this->plants->pickOut($this->grower, $this->growout->id, ['picked_date' => ['year' => '2026', 'month' => '6']], []);
        $input = ['grower' => GrowoutService::GROWER_MEMBER, 'seeds_sown' => '20', 'germinated' => '10'];

        $error = $this->assertThrows(ValidationException::class, fn () => $this->app()->growoutService()->update(
            $this->grower,
            $this->growout->id,
            $input + ['sown_date' => ['year' => '2027']],
            []
        ));
        $this->assertTrue(str_contains($error->errors()['sown_date'], $plant->code()));

        // A sown date the plant's date still fits is fine.
        $this->assertTrue($this->app()->growoutService()->update($this->grower, $this->growout->id, $input + ['sown_date' => ['year' => '2026', 'month' => '3']], []));
    }

    /** Change the sample growout's "germinated" count through its own service. */
    private function setGerminated(string $germinated): void
    {
        $this->app()->growoutService()->update($this->grower, $this->growout->id, [
            'grower' => GrowoutService::GROWER_MEMBER, 'sown_date' => ['year' => '2026'],
            'seeds_sown' => '20', 'germinated' => $germinated,
        ], []);
    }
}
