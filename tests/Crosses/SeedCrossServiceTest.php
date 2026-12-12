<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Crosses;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Audit\ChangeLogFilter;
use SarrSelectReg\Audit\ChangeLogRepository;
use SarrSelectReg\Audit\LoggedKind;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Crosses\DirectionalCross;
use SarrSelectReg\Crosses\DirectionalCrossRepository;
use SarrSelectReg\Crosses\DirectionalCrossService;
use SarrSelectReg\Crosses\ReciprocalLinkService;
use SarrSelectReg\Crosses\GrowoutRepository;
use SarrSelectReg\Crosses\GrowoutService;
use SarrSelectReg\Crosses\SeedCross;
use SarrSelectReg\Crosses\SeedCrossRepository;
use SarrSelectReg\Crosses\SeedCrossService;
use SarrSelectReg\Fields\RecordType;
use SarrSelectReg\Plants\PlantRepository;
use SarrSelectReg\Tests\Fields\FieldsTestCase;
use SarrSelectReg\Users\Role;
use SarrSelectReg\Users\User;
use SarrSelectReg\Users\UserRepository;

final class SeedCrossServiceTest extends FieldsTestCase
{
    private SeedCrossRepository $seedCrosses;
    private GrowoutRepository $growouts;
    private SeedCrossService $service;
    private DirectionalCross $cross;
    private User $otherGrower;
    private User $moderator;

    public function setUp(): void
    {
        parent::setUp();
        $changeLog = new ChangeLog($this->db);
        $crosses = new DirectionalCrossService($this->db, $crossRepository = new DirectionalCrossRepository($this->db), new ReciprocalLinkService($this->db, $crossRepository, $changeLog), $this->values, $changeLog);
        $this->cross = $crosses->create($this->grower, ['pod_parent' => 'S. flava', 'pollen_parent' => 'S. purpurea'], []);

        $this->seedCrosses = new SeedCrossRepository($this->db);
        $this->growouts = new GrowoutRepository($this->db);
        $this->service = new SeedCrossService($this->db, $this->seedCrosses, $this->growouts, $this->values, $changeLog);

        $users = new UserRepository($this->db);
        $this->otherGrower = $users->findById($users->create('Olive Other', 'olive@example.org', self::unusedPasswordHash(), Role::Grower));
        $this->moderator = $users->findById($users->create('Mo Moderator', 'mo@example.org', self::unusedPasswordHash(), Role::Moderator));
    }

    public function testCreateByTheMemberAddingIt(): void
    {
        $seedCross = $this->add(['cross_date' => ['year' => '2025', 'month' => '4', 'approx' => '1'], 'seed_count' => '120']);

        $this->assertSame('SC-000001', $seedCross->code());
        $this->assertSame($this->cross->id, $seedCross->directionalCrossId);
        $this->assertSame('Gus Grower', $seedCross->madeBy());
        $this->assertSame('c. Apr 2025', $seedCross->crossDate->format());
        $this->assertSame(null, $seedCross->harvestDate);
        $this->assertSame(120, $seedCross->seedCount);
    }

    public function testMakerCanBeATypedName(): void
    {
        $seedCross = $this->add(['made_by' => SeedCrossService::MADE_BY_OTHER, 'made_by_name' => '  Jane   Breeder ']);

        $this->assertSame(null, $seedCross->madeByUserId);
        $this->assertSame('Jane Breeder', $seedCross->madeBy());

        $error = $this->assertThrows(ValidationException::class, fn () => $this->add(['made_by' => SeedCrossService::MADE_BY_OTHER]));
        $this->assertSame(['made_by_name'], array_keys($error->errors()));
    }

    public function testCrossDateIsRequiredAndHarvestCannotComeFirst(): void
    {
        $error = $this->assertThrows(ValidationException::class, fn () => $this->add(['cross_date' => [], 'seed_count' => 'many']));
        $this->assertSame(['cross_date', 'seed_count'], array_keys($error->errors()));

        $error = $this->assertThrows(ValidationException::class, fn () => $this->add([
            'cross_date'   => ['year' => '2025', 'month' => '5'],
            'harvest_date' => ['year' => '2025', 'month' => '3'],
        ]));
        $this->assertSame(['harvest_date'], array_keys($error->errors()));

        // A harvest given only as a year is not "before" a cross in April of that year.
        $seedCross = $this->add(['cross_date' => ['year' => '2025', 'month' => '4'], 'harvest_date' => ['year' => '2025']]);
        $this->assertSame('2025', $seedCross->harvestDate->format());
    }

    public function testSamePersonCanRecordTheCrossAgainInAnotherYear(): void
    {
        $this->add(['cross_date' => ['year' => '2025']]);
        $this->add(['cross_date' => ['year' => '2026']]);

        $years = array_map(static fn (SeedCross $s): string => $s->crossDate->format(), $this->seedCrosses->forDirectionalCross($this->cross->id));
        $this->assertSame(['2025', '2026'], $years);
    }

    public function testEditKeepsTheMakerAsTheCreatorAndLogsChanges(): void
    {
        $seedCross = $this->add(['seed_count' => '10']);

        // A Moderator edits: "made by member" still means Gus, who added it.
        $changed = $this->service->update($this->moderator, $seedCross->id, ['reason' => 'Corrected for the maker',
            'made_by' => SeedCrossService::MADE_BY_MEMBER,
            'cross_date' => ['year' => '2025'],
            'seed_count' => '12',
        ], []);
        $edited = $this->seedCrosses->find($seedCross->id);

        $this->assertTrue($changed);
        $this->assertSame($this->grower->id, $edited->madeByUserId);
        $this->assertSame(12, $edited->seedCount);
        $this->assertSame('Mo Moderator', $edited->updatedByName);

        $log = (new ChangeLogRepository($this->db))->find(ChangeLogFilter::ofRecord(LoggedKind::from('seed_cross'), $seedCross->id), 100);
        // Newest first: the Moderator's reason (D61), then the change itself.
        $this->assertSame(['moderator_edit', 'Corrected for the maker'], [$log[0]['action'], $log[0]['note']]);
        $this->assertSame('seed_count', $log[1]['field']);
        $this->assertSame('10', $log[1]['old_value']);
        $this->assertSame('12', $log[1]['new_value']);
    }

    public function testOnlyCreatorAndModeratorsMayEdit(): void
    {
        $seedCross = $this->add([]);

        $this->assertFalse($this->service->canEdit(null, $seedCross));
        $this->assertFalse($this->service->canEdit($this->otherGrower, $seedCross));
        $this->assertTrue($this->service->canEdit($this->grower, $seedCross));
        $this->assertThrows(HttpException::class, fn () => $this->service->update($this->otherGrower, $seedCross->id, ['cross_date' => ['year' => '2024']], []));
    }

    public function testFormInputRoundTrip(): void
    {
        $seedCross = $this->add([
            'made_by' => SeedCrossService::MADE_BY_OTHER, 'made_by_name' => 'Jane',
            'cross_date' => ['year' => '2024', 'month' => '5', 'day' => '3', 'approx' => '1'], 'seed_count' => '7',
        ]);

        $changed = $this->service->update($this->grower, $seedCross->id, SeedCrossService::toFormInput($seedCross), []);

        $this->assertFalse($changed, 'saving the unchanged form reports no change');
        $this->assertSame(null, $this->seedCrosses->find($seedCross->id)->updatedAt, 'saving the unchanged form changes nothing');
    }

    public function testMadeByMustBeAKnownChoice(): void
    {
        $error = $this->assertThrows(ValidationException::class, fn () => $this->add(['made_by' => 'nobody']));
        $this->assertSame(['made_by'], array_keys($error->errors()));
    }

    public function testCraftedDateInputIsRejectedNotCrashed(): void
    {
        // A tampered form can send cross_date[year][]=... instead of a plain value.
        $error = $this->assertThrows(ValidationException::class, fn () => $this->add(['cross_date' => ['year' => ['2025']]]));
        $this->assertSame(['cross_date'], array_keys($error->errors()));
    }

    public function testDatesCannotMovePastAGrowoutsSowing(): void
    {
        $seedCross = $this->add(['cross_date' => ['year' => '2024', 'month' => '5']]);
        $growouts = new GrowoutService($this->db, $this->growouts, $this->seedCrosses, new PlantRepository($this->db), $this->values, new ChangeLog($this->db));
        $growouts->create($this->grower, $seedCross, ['sown_date' => ['year' => '2025', 'month' => '2']], []);

        $error = $this->assertThrows(ValidationException::class, fn () => $this->service->update($this->grower, $seedCross->id, [
            'made_by' => SeedCrossService::MADE_BY_MEMBER,
            'cross_date' => ['year' => '2025', 'month' => '6'],
        ], []));
        $this->assertSame(['cross_date'], array_keys($error->errors()));

        $error = $this->assertThrows(ValidationException::class, fn () => $this->service->update($this->grower, $seedCross->id, [
            'made_by' => SeedCrossService::MADE_BY_MEMBER,
            'cross_date' => ['year' => '2024', 'month' => '5'],
            'harvest_date' => ['year' => '2025', 'month' => '3'],
        ], []));
        $this->assertSame(['harvest_date'], array_keys($error->errors()));

        // A harvest in the same month as the sowing is allowed.
        $this->assertTrue($this->service->update($this->grower, $seedCross->id, [
            'made_by' => SeedCrossService::MADE_BY_MEMBER,
            'cross_date' => ['year' => '2024', 'month' => '5'],
            'harvest_date' => ['year' => '2025', 'month' => '2'],
        ], []));
    }

    public function testCustomFieldsAreSaved(): void
    {
        $this->makeField(RecordType::SeedCross, 'Pollen stored', 'yes_no');

        $seedCross = $this->service->create($this->grower, $this->cross, ['cross_date' => ['year' => '2025']], ['pollen_stored' => 'yes']);

        $this->assertSame(['pollen_stored' => true], $this->values->load(RecordType::SeedCross, $seedCross->id));
    }

    /** @param array<string, mixed> $input overrides for a valid seed cross */
    private function add(array $input): SeedCross
    {
        return $this->service->create($this->grower, $this->cross, $input + [
            'made_by'    => SeedCrossService::MADE_BY_MEMBER,
            'cross_date' => ['year' => '2025'],
        ], []);
    }
}
