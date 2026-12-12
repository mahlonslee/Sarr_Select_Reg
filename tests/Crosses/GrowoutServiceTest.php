<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Crosses;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Audit\ChangeLogFilter;
use SarrSelectReg\Audit\ChangeLogRepository;
use SarrSelectReg\Audit\LoggedKind;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Crosses\DirectionalCrossRepository;
use SarrSelectReg\Crosses\DirectionalCrossService;
use SarrSelectReg\Crosses\ReciprocalLinkService;
use SarrSelectReg\Crosses\Growout;
use SarrSelectReg\Crosses\GrowoutLossService;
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

final class GrowoutServiceTest extends FieldsTestCase
{
    private GrowoutRepository $growouts;
    private GrowoutService $service;
    private GrowoutLossService $losses;
    private SeedCross $seedCross;
    private User $otherGrower;
    private User $moderator;

    public function setUp(): void
    {
        parent::setUp();
        $changeLog = new ChangeLog($this->db);
        $crosses = new DirectionalCrossService($this->db, $crossRepository = new DirectionalCrossRepository($this->db), new ReciprocalLinkService($this->db, $crossRepository, $changeLog), $this->values, $changeLog);
        $cross = $crosses->create($this->grower, ['pod_parent' => 'S. flava', 'pollen_parent' => 'S. purpurea'], []);

        $seedCrosses = new SeedCrossRepository($this->db);
        $seedCrossService = new SeedCrossService($this->db, $seedCrosses, new GrowoutRepository($this->db), $this->values, $changeLog);
        $this->seedCross = $seedCrossService->create($this->grower, $cross, [
            'made_by' => SeedCrossService::MADE_BY_MEMBER, 'cross_date' => ['year' => '2025', 'month' => '4'],
        ], []);

        $this->growouts = new GrowoutRepository($this->db);
        $this->service = new GrowoutService($this->db, $this->growouts, $seedCrosses, new PlantRepository($this->db), $this->values, $changeLog);
        $this->losses = new GrowoutLossService($this->db, $this->growouts, $this->service, $changeLog);

        $users = new UserRepository($this->db);
        $this->otherGrower = $users->findById($users->create('Olive Other', 'olive@example.org', self::unusedPasswordHash(), Role::Grower));
        $this->moderator = $users->findById($users->create('Mo Moderator', 'mo@example.org', self::unusedPasswordHash(), Role::Moderator));
    }

    public function testCreateByTheMemberAddingIt(): void
    {
        $growout = $this->add(['sown_date' => ['year' => '2026', 'month' => '1', 'approx' => '1'], 'seeds_sown' => '50', 'germinated' => '30']);

        $this->assertSame('GO-000001', $growout->code());
        $this->assertSame('/growouts/GO-000001', $growout->path());
        $this->assertSame($this->seedCross->id, $growout->seedCrossId);
        $this->assertSame('Gus Grower', $growout->grower());
        $this->assertSame('c. Jan 2026', $growout->sownDate->format());
        $this->assertSame(50, $growout->seedsSown);
        $this->assertSame(30, $growout->germinated);
        $this->assertSame(30, $growout->aliveNow());
    }

    public function testGrowerCanBeATypedName(): void
    {
        $growout = $this->add(['grower' => GrowoutService::GROWER_OTHER, 'grower_name' => '  Jane   Nursery ']);

        $this->assertSame(null, $growout->growerUserId);
        $this->assertSame('Jane Nursery', $growout->grower());

        $error = $this->assertThrows(ValidationException::class, fn () => $this->add(['grower' => GrowoutService::GROWER_OTHER]));
        $this->assertSame(['grower_name'], array_keys($error->errors()));
    }

    public function testSownDateIsRequiredAndNotBeforeTheCross(): void
    {
        $error = $this->assertThrows(ValidationException::class, fn () => $this->add(['sown_date' => []]));
        $this->assertSame(['sown_date'], array_keys($error->errors()));

        $error = $this->assertThrows(ValidationException::class, fn () => $this->add(['sown_date' => ['year' => '2025', 'month' => '3']]));
        $this->assertSame('Seed cannot be sown before the cross was made (Apr 2025).', $error->errors()['sown_date']);

        // A year alone is not "before" a cross in April of that year.
        $growout = $this->add(['sown_date' => ['year' => '2025']]);
        $this->assertSame('2025', $growout->sownDate->format());
    }

    public function testGerminatedCannotExceedSeedsSownAndCountsMustBeNumbers(): void
    {
        $error = $this->assertThrows(ValidationException::class, fn () => $this->add(['seeds_sown' => '10', 'germinated' => '11']));
        $this->assertSame(['germinated'], array_keys($error->errors()));

        $error = $this->assertThrows(ValidationException::class, fn () => $this->add(['seeds_sown' => 'many', 'germinated' => '-1']));
        $this->assertSame(['seeds_sown', 'germinated'], array_keys($error->errors()));

        $growout = $this->add(['seeds_sown' => '10', 'germinated' => '10']);
        $this->assertSame(10, $growout->germinated);
    }

    public function testSameSeedCrossCanBeSownAgainInAnotherYear(): void
    {
        $this->add(['sown_date' => ['year' => '2026']]);
        $this->add(['sown_date' => ['year' => '2027']]);

        $years = array_map(static fn (Growout $g): string => $g->sownDate->format(), $this->growouts->forSeedCross($this->seedCross->id));
        $this->assertSame(['2026', '2027'], $years);
    }

    public function testOnlyCreatorAndModeratorsMayEdit(): void
    {
        $growout = $this->add([]);

        $this->assertFalse($this->service->canEdit(null, $growout));
        $this->assertFalse($this->service->canEdit($this->otherGrower, $growout));
        $this->assertTrue($this->service->canEdit($this->grower, $growout));
        $this->assertTrue($this->service->canEdit($this->moderator, $growout));
        $this->assertTrue($this->service->canEdit($this->admin, $growout));
        $this->assertThrows(HttpException::class, fn () => $this->service->update($this->otherGrower, $growout->id, ['sown_date' => ['year' => '2026']], []));
        $this->assertThrows(HttpException::class, fn () => $this->losses->addLoss($this->otherGrower, $growout->id, $this->loss(['lost' => '1'])));
    }

    public function testEditKeepsTheGrowerAsTheCreatorAndLogsChanges(): void
    {
        $growout = $this->add(['seeds_sown' => '10']);

        // A Moderator edits: "grower member" still means Gus, who added it.
        $changed = $this->service->update($this->moderator, $growout->id, ['reason' => 'Corrected for the grower',
            'grower'     => GrowoutService::GROWER_MEMBER,
            'sown_date'  => ['year' => '2026'],
            'seeds_sown' => '12',
        ], []);
        $edited = $this->growouts->find($growout->id);

        $this->assertTrue($changed);
        $this->assertSame($this->grower->id, $edited->growerUserId);
        $this->assertSame(12, $edited->seedsSown);
        $this->assertSame('Mo Moderator', $edited->updatedByName);

        $log = (new ChangeLogRepository($this->db))->find(ChangeLogFilter::ofRecord(LoggedKind::from('growout'), $growout->id), 100);
        // Newest first: the Moderator's reason (D61), then the change itself.
        $this->assertSame(['moderator_edit', 'Corrected for the grower'], [$log[0]['action'], $log[0]['note']]);
        $this->assertSame('seeds_sown', $log[1]['field']);
        $this->assertSame('10', $log[1]['old_value']);
        $this->assertSame('12', $log[1]['new_value']);
    }

    public function testLossesAreAddedAndCounted(): void
    {
        $growout = $this->add(['seeds_sown' => '50', 'germinated' => '30']);

        $this->losses->addLoss($this->grower, $growout->id, $this->loss(['lost' => '4', 'note' => '  damping   off ']));
        // A Moderator recording one on someone else's Growout says why (D61).
        $noReason = $this->assertThrows(ValidationException::class, fn () => $this->losses->addLoss($this->moderator, $growout->id, $this->loss(['lost' => '6'])));
        $this->assertTrue(isset($noReason->errors()['reason']));
        $this->assertSame(4, $this->growouts->totalLost($growout->id));
        $after = $this->losses->addLoss($this->moderator, $growout->id, $this->loss(['lost' => '6', 'loss_date' => ['year' => '2026', 'month' => '3'], 'reason' => 'Told by the grower']));

        $this->assertSame(10, $after->totalLost);
        $this->assertSame(20, $after->aliveNow());
        $this->assertSame(10, $this->growouts->totalLost($growout->id));

        $losses = $this->growouts->losses($growout->id);
        $this->assertSame(2, count($losses));
        $this->assertSame('damping off', $losses[0]->note);
        $this->assertSame(null, $losses[1]->note);
        $this->assertSame('Mo Moderator', $losses[1]->createdByName);

        $log = (new ChangeLogRepository($this->db))->find(ChangeLogFilter::ofRecord(LoggedKind::from('growout'), $growout->id), 100);
        // Newest first: the Moderator's reason (D61), then the loss itself.
        $this->assertSame(['moderator_edit', 'Told by the grower'], [$log[0]['action'], $log[0]['note']]);
        $this->assertSame('loss', $log[1]['action']);
        $this->assertSame('6', $log[1]['new_value']);
    }

    public function testLossRulesAreChecked(): void
    {
        $growout = $this->add(['sown_date' => ['year' => '2026', 'month' => '2'], 'germinated' => '5']);

        $error = $this->assertThrows(ValidationException::class, fn () => $this->losses->addLoss($this->grower, $growout->id, $this->loss([
            'loss_date' => ['year' => '2026', 'month' => '1'],
        ])));
        $this->assertSame(['loss_date'], array_keys($error->errors()));

        $error = $this->assertThrows(ValidationException::class, fn () => $this->losses->addLoss($this->grower, $growout->id, $this->loss([
            'loss_date' => [], 'lost' => '0', 'note' => str_repeat('x', 301),
        ])));
        $this->assertSame(['loss_date', 'lost', 'note'], array_keys($error->errors()));
    }

    public function testTotalLostCannotExceedGerminated(): void
    {
        $growout = $this->add(['germinated' => '5']);
        $this->losses->addLoss($this->grower, $growout->id, $this->loss(['lost' => '3']));

        $error = $this->assertThrows(ValidationException::class, fn () => $this->losses->addLoss($this->grower, $growout->id, $this->loss(['lost' => '3'])));
        $this->assertSame('Only 2 seedlings are left, so no more than that can be recorded as lost.', $error->errors()['lost']);

        // When germinated is not known there is nothing to check against.
        $unknown = $this->add([]);
        $after = $this->losses->addLoss($this->grower, $unknown->id, $this->loss(['lost' => '99']));
        $this->assertSame(99, $after->totalLost);
        $this->assertSame(null, $after->aliveNow());
    }

    public function testGerminatedCannotBeLoweredBelowTheLosses(): void
    {
        $growout = $this->add(['germinated' => '10']);
        $this->losses->addLoss($this->grower, $growout->id, $this->loss(['lost' => '6']));

        $input = GrowoutService::toFormInput($growout);
        $error = $this->assertThrows(ValidationException::class, fn () => $this->service->update($this->grower, $growout->id, ['germinated' => '5'] + $input, []));
        $this->assertSame(['germinated'], array_keys($error->errors()));

        $this->service->update($this->grower, $growout->id, ['germinated' => '6'] + $input, []);
        $this->assertSame(0, $this->growouts->find($growout->id)->aliveNow());
    }

    public function testGerminatedCannotBeClearedWhileLossesCount(): void
    {
        $growout = $this->add(['germinated' => '10']);
        $this->losses->addLoss($this->grower, $growout->id, $this->loss(['lost' => '2']));

        $input = GrowoutService::toFormInput($growout);
        $error = $this->assertThrows(ValidationException::class, fn () => $this->service->update($this->grower, $growout->id, ['germinated' => ''] + $input, []));
        $this->assertSame('Germinated cannot be left empty while 2 seedlings are recorded as lost.', $error->errors()['germinated']);

        // A growout whose germination was never counted can still be saved with losses.
        $unknown = $this->add([]);
        $this->losses->addLoss($this->grower, $unknown->id, $this->loss(['lost' => '3']));
        $this->service->update($this->grower, $unknown->id, ['seeds_sown' => '40'] + GrowoutService::toFormInput($unknown), []);
        $this->assertSame(40, $this->growouts->find($unknown->id)->seedsSown);
    }

    public function testSownDateCannotMoveAfterALoss(): void
    {
        $growout = $this->add(['sown_date' => ['year' => '2026', 'month' => '1']]);
        $this->losses->addLoss($this->grower, $growout->id, $this->loss(['loss_date' => ['year' => '2026', 'month' => '3']]));
        $input = GrowoutService::toFormInput($growout);

        $error = $this->assertThrows(ValidationException::class, fn () => $this->service->update(
            $this->grower, $growout->id, ['sown_date' => ['year' => '2026', 'month' => '4']] + $input, []
        ));
        $this->assertSame(['sown_date'], array_keys($error->errors()));
        $this->assertTrue(str_contains($error->errors()['sown_date'], 'Mar 2026'), 'Names the loss date.');

        // The same month as the loss, or a year alone, is not surely after it.
        $this->service->update($this->grower, $growout->id, ['sown_date' => ['year' => '2026', 'month' => '3']] + $input, []);
        $this->assertSame('Mar 2026', $this->growouts->find($growout->id)->sownDate->format());
    }

    public function testModeratorCanStrikeOutALossAndItStopsCounting(): void
    {
        $growout = $this->add(['germinated' => '10', 'sown_date' => ['year' => '2026', 'month' => '1']]);
        $this->losses->addLoss($this->grower, $growout->id, $this->loss(['lost' => '4', 'loss_date' => ['year' => '2026', 'month' => '2']]));
        $this->losses->addLoss($this->grower, $growout->id, $this->loss(['lost' => '1']));
        $wrong = $this->growouts->losses($growout->id)[0];

        $after = $this->losses->strikeLoss($this->moderator, $growout->id, $wrong->id, '  typed 4 instead of 1 ');

        $this->assertSame(1, $after->totalLost);
        $this->assertSame(9, $after->aliveNow());
        $struck = $this->growouts->findLoss($wrong->id);
        $this->assertTrue($struck->isStruck(), 'Entry is struck out.');
        $this->assertSame('Mo Moderator', $struck->struckByName);
        $this->assertSame('typed 4 instead of 1', $struck->struckReason);
        $this->assertSame(2, count($this->growouts->losses($growout->id)), 'Struck-out entry is still listed.');

        $log = (new ChangeLogRepository($this->db))->find(ChangeLogFilter::ofRecord(LoggedKind::from('growout'), $growout->id), 100);
        $this->assertSame('strike_loss', $log[0]['action']);
        $this->assertSame('4', $log[0]['old_value']);
        $this->assertSame('0', $log[0]['new_value'], 'The struck entry now counts for none.');

        // A struck-out loss no longer limits the sown date.
        $this->service->update($this->grower, $growout->id, ['sown_date' => ['year' => '2026', 'month' => '3']] + GrowoutService::toFormInput($growout), []);
        $this->assertSame('Mar 2026', $this->growouts->find($growout->id)->sownDate->format());
    }

    public function testStrikingOutIsLimitedAndChecked(): void
    {
        $growout = $this->add(['germinated' => '10']);
        $this->losses->addLoss($this->grower, $growout->id, $this->loss(['lost' => '2']));
        $loss = $this->growouts->losses($growout->id)[0];
        $other = $this->add([]);

        // The creator is not a Moderator, so cannot strike out even their own entry.
        $this->assertThrows(HttpException::class, fn () => $this->losses->strikeLoss($this->grower, $growout->id, $loss->id, 'wrong'));
        // The entry must belong to the growout in the address.
        $this->assertThrows(HttpException::class, fn () => $this->losses->strikeLoss($this->moderator, $other->id, $loss->id, 'wrong'));
        $this->assertThrows(HttpException::class, fn () => $this->losses->strikeLoss($this->moderator, $growout->id, 0, 'wrong'));

        $error = $this->assertThrows(ValidationException::class, fn () => $this->losses->strikeLoss($this->moderator, $growout->id, $loss->id, '   '));
        $this->assertSame(['reason'], array_keys($error->errors()));

        $this->losses->strikeLoss($this->admin, $growout->id, $loss->id, 'duplicate');
        $error = $this->assertThrows(ValidationException::class, fn () => $this->losses->strikeLoss($this->admin, $growout->id, $loss->id, 'again'));
        $this->assertSame(['form'], array_keys($error->errors()));
    }

    public function testFormInputRoundTrip(): void
    {
        $growout = $this->add([
            'grower' => GrowoutService::GROWER_OTHER, 'grower_name' => 'Jane',
            'sown_date' => ['year' => '2026', 'month' => '5', 'day' => '3', 'approx' => '1'],
            'seeds_sown' => '7', 'germinated' => '4',
        ]);

        $changed = $this->service->update($this->grower, $growout->id, GrowoutService::toFormInput($growout), []);

        $this->assertFalse($changed, 'saving the unchanged form reports no change');
        $this->assertSame(null, $this->growouts->find($growout->id)->updatedAt, 'saving the unchanged form changes nothing');
    }

    public function testSeedCannotBeSownBeforeItWasHarvested(): void
    {
        // D14: checked only when the Seed Cross has a harvest date.
        $seedCrossService = new SeedCrossService($this->db, new SeedCrossRepository($this->db), $this->growouts, $this->values, new ChangeLog($this->db));
        $seedCrossService->update($this->grower, $this->seedCross->id, [
            'made_by' => SeedCrossService::MADE_BY_MEMBER,
            'cross_date' => ['year' => '2025', 'month' => '4'],
            'harvest_date' => ['year' => '2025', 'month' => '9'],
        ], []);
        $this->seedCross = (new SeedCrossRepository($this->db))->find($this->seedCross->id);

        $error = $this->assertThrows(ValidationException::class, fn () => $this->add(['sown_date' => ['year' => '2025', 'month' => '6']]));
        $this->assertSame('Seed cannot be sown before it was harvested (Sep 2025).', $error->errors()['sown_date']);

        // The harvest month itself, or a year alone, is not surely before it.
        $this->assertSame('Sep 2025', $this->add(['sown_date' => ['year' => '2025', 'month' => '9']])->sownDate->format());
        $this->assertSame('2025', $this->add(['sown_date' => ['year' => '2025']])->sownDate->format());
    }

    public function testLossesCannotExceedSeedsSownBeforeGerminationIsCounted(): void
    {
        $growout = $this->add(['seeds_sown' => '5']);
        $this->losses->addLoss($this->grower, $growout->id, $this->loss(['lost' => '4']));

        $error = $this->assertThrows(ValidationException::class, fn () => $this->losses->addLoss($this->grower, $growout->id, $this->loss(['lost' => '2'])));
        $this->assertSame('Only 1 seedling is left, so no more than that can be recorded as lost.', $error->errors()['lost']);

        // Nor can seeds sown then be lowered below the losses.
        $error = $this->assertThrows(ValidationException::class, fn () => $this->service->update(
            $this->grower, $growout->id, ['seeds_sown' => '3'] + GrowoutService::toFormInput($growout), []
        ));
        $this->assertSame(['seeds_sown'], array_keys($error->errors()));
    }

    public function testAGrowerTryingToStrikeOutLearnsNothingAboutIds(): void
    {
        // Forbidden comes before "not found", whatever ids are given.
        $error = $this->assertThrows(HttpException::class, fn () => $this->losses->strikeLoss($this->grower, 999999, 999999, 'x'));
        $this->assertSame(403, $error->status());
    }

    public function testCustomFieldsAreSaved(): void
    {
        $this->makeField(RecordType::Growout, 'Heat mat', 'yes_no');

        $growout = $this->service->create($this->grower, $this->seedCross, ['sown_date' => ['year' => '2026']], ['heat_mat' => 'yes']);

        $this->assertSame(['heat_mat' => true], $this->values->load(RecordType::Growout, $growout->id));
    }

    /** @param array<string, mixed> $input overrides for a valid growout */
    private function add(array $input): Growout
    {
        return $this->service->create($this->grower, $this->seedCross, $input + [
            'grower'    => GrowoutService::GROWER_MEMBER,
            'sown_date' => ['year' => '2026'],
        ], []);
    }

    /**
     * @param array<string, mixed> $input overrides for a valid loss
     * @return array<string, mixed>
     */
    private function loss(array $input): array
    {
        return $input + ['loss_date' => ['year' => '2026', 'month' => '3'], 'lost' => '1'];
    }
}
