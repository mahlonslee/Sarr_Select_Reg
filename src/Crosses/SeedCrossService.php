<?php

declare(strict_types=1);

namespace SarrSelectReg\Crosses;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Audit\ModeratorReason;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\PartialDate;
use SarrSelectReg\Core\Text;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Corrections\CorrectionTarget;
use SarrSelectReg\Corrections\CorrectionToApply;
use SarrSelectReg\Fields\FieldValueService;
use SarrSelectReg\Fields\RecordType;
use SarrSelectReg\Users\User;

/**
 * Rules for Seed Crosses (CLAUDE.md, docs/REBUILD_PLAN.md 2.6, DECISIONS D12):
 *
 * - A Seed Cross belongs to one Directional Cross, and never moves to another.
 * - Any signed-in grower can add one. Its creator, Moderators and Admins can edit it.
 * - The maker is either the person adding the record, or a typed name (someone
 *   without an account).
 * - The cross date is required (a year alone is fine); a repeat of the same
 *   cross in another year is a new Seed Cross. The harvest date, if given,
 *   cannot be before the cross date.
 * - Once Growouts exist, neither date can move after a Growout's sown date
 *   (seed is made, then harvested, then sown; DECISIONS D14).
 * - Every change, including custom field values, goes in the change log.
 */
final class SeedCrossService
{
    private const ENTITY = 'seed_cross';

    /** Form value of the "made by" choice: the person who added the record, or a typed name. */
    public const MADE_BY_MEMBER = 'member';
    public const MADE_BY_OTHER = 'other';

    public const MAKER_NAME_MAX = 100;
    private const SEED_COUNT_MAX_DIGITS = 7;

    public function __construct(
        private readonly Database $db,
        private readonly SeedCrossRepository $seedCrosses,
        private readonly GrowoutRepository $growouts,
        private readonly FieldValueService $fieldValues,
        private readonly ChangeLog $changeLog
    ) {
    }

    /**
     * Add a Seed Cross under a Directional Cross.
     *
     * @param array<string, mixed> $input     made_by, made_by_name, cross_date[], harvest_date[], seed_count
     * @param array<string, mixed> $customRaw the submitted custom[...] values
     * @throws ValidationException
     */
    public function create(User $actor, DirectionalCross $directionalCross, array $input, array $customRaw): SeedCross
    {
        [$columns, $custom] = $this->validated($actor->id, [], $input, $customRaw, []);
        $columns['directional_cross_id'] = $directionalCross->id;

        $id = $this->db->transaction(function () use ($actor, $directionalCross, $columns, $custom): int {
            $id = $this->seedCrosses->create($columns, $actor->id);
            $this->changeLog->record($actor->id, 'create', self::ENTITY, $id, null, null, null, 'under ' . $directionalCross->code());
            $this->fieldValues->save(RecordType::SeedCross, $id, $custom, $actor->id);

            return $id;
        });

        return $this->existing($id);
    }

    /**
     * Change a Seed Cross. "Made by member" always means the person who added
     * the record, whoever is editing it.
     *
     * @param array<string, mixed> $input same shape as create()
     * @param array<string, mixed> $customRaw
     * @param CorrectionToApply|null $correction the suggested correction the form was opened for, accepted when this saves a change (D162)
     * @return bool true when anything changed
     * @throws ValidationException|HttpException
     */
    public function update(User $actor, int $id, array $input, array $customRaw, ?CorrectionToApply $correction = null): bool
    {
        $seedCross = $this->existing($id);
        if (!$this->canEdit($actor, $seedCross)) {
            throw HttpException::forbidden('Only the person who added this seed cross, Moderators and Admins can edit it.')
                ->withBackLink($seedCross->path(), $seedCross->code());
        }

        return $this->db->transaction(function () use ($actor, $seedCross, $input, $customRaw, $correction): bool {
            // Checked inside the transaction, so a Growout added at the same moment is seen.
            $currentCustom = $this->fieldValues->load(RecordType::SeedCross, $seedCross->id);
            $growouts = $this->growouts->forSeedCross($seedCross->id);
            $reasonErrors = [];
            $reason = ModeratorReason::read($actor, $seedCross->createdBy, $input['reason'] ?? '', $reasonErrors);
            [$columns, $custom] = ModeratorReason::check(
                $reasonErrors,
                fn (): array => $this->validated($seedCross->createdBy, $growouts, $input, $customRaw, $currentCustom)
            );

            $before = self::columnsOf($seedCross);
            $changes = array_filter(
                $columns,
                static fn (mixed $value, string $column): bool => $value !== $before[$column],
                ARRAY_FILTER_USE_BOTH
            );

            if ($changes !== []) {
                $this->seedCrosses->update($seedCross->id, $changes, $actor->id);
                foreach ($changes as $column => $new) {
                    $this->changeLog->record(
                        $actor->id,
                        'edit',
                        self::ENTITY,
                        $seedCross->id,
                        $column,
                        $before[$column] === null ? null : (string) $before[$column],
                        $new === null ? null : (string) $new
                    );
                }
            }
            $customChanged = $this->fieldValues->save(RecordType::SeedCross, $seedCross->id, $custom, $actor->id);

            $changed = $changes !== [] || $customChanged;
            if ($changed) {
                ModeratorReason::log($this->changeLog, $actor, self::ENTITY, $seedCross->id, $reason);
                $correction?->markApplied($actor, CorrectionTarget::SeedCross, $seedCross->id);
            }

            return $changed;
        });
    }

    /** May this person edit the seed cross? Its creator, Moderators and Admins may. */
    public function canEdit(?User $user, SeedCross $seedCross): bool
    {
        return $user !== null && ($user->id === $seedCross->createdBy || $user->canModerate());
    }

    /**
     * The form values for an existing seed cross (the opposite of validated()).
     *
     * @return array<string, mixed>
     */
    public static function toFormInput(SeedCross $seedCross): array
    {
        return [
            'made_by'      => $seedCross->madeByUserId !== null ? self::MADE_BY_MEMBER : self::MADE_BY_OTHER,
            'made_by_name' => (string) $seedCross->madeByName,
            'cross_date'   => $seedCross->crossDate->toFormArray(),
            'harvest_date' => $seedCross->harvestDate?->toFormArray() ?? [],
            'seed_count'   => $seedCross->seedCount === null ? '' : (string) $seedCross->seedCount,
        ];
    }

    /**
     * Check the built-in and custom fields together, so the form shows every
     * problem at once.
     *
     * @param int                  $memberId      the user meant by "made by member"
     * @param list<Growout>        $growouts      the Growouts already under it ([] for a new one)
     * @param array<string, mixed> $input
     * @param array<string, mixed> $customRaw
     * @param array<string, mixed> $currentCustom
     * @return array{0: array<string, mixed>, 1: array<string, mixed>} [table columns, custom values]
     * @throws ValidationException
     */
    private function validated(int $memberId, array $growouts, array $input, array $customRaw, array $currentCustom): array
    {
        $errors = [];
        $columns = ['made_by_user_id' => null, 'made_by_name' => null];
        $madeBy = (string) ($input['made_by'] ?? self::MADE_BY_MEMBER);

        if (!in_array($madeBy, [self::MADE_BY_MEMBER, self::MADE_BY_OTHER], true)) {
            $errors['made_by'] = 'Choose who made the cross.';
        } elseif ($madeBy === self::MADE_BY_OTHER) {
            $name = Text::oneLine((string) ($input['made_by_name'] ?? ''));
            if ($name === '') {
                $errors['made_by_name'] = 'Type the name of the person who made the cross.';
            } elseif (mb_strlen($name) > self::MAKER_NAME_MAX) {
                $errors['made_by_name'] = 'The name can be at most ' . self::MAKER_NAME_MAX . ' characters.';
            }
            $columns['made_by_name'] = $name;
        } else {
            $columns['made_by_user_id'] = $memberId;
        }

        $crossDate = self::readDate($input['cross_date'] ?? null, 'cross_date', $errors);
        $harvestDate = self::readDate($input['harvest_date'] ?? null, 'harvest_date', $errors);
        if ($crossDate === null && !isset($errors['cross_date'])) {
            $errors['cross_date'] = 'Enter at least the year of the cross.';
        }
        if ($crossDate !== null && $harvestDate !== null && $harvestDate->isSurelyBefore($crossDate)) {
            $errors['harvest_date'] = 'The harvest cannot be before the cross was made.';
        }
        foreach ($growouts as $growout) {
            if ($crossDate !== null && !isset($errors['cross_date']) && $growout->sownDate->isSurelyBefore($crossDate)) {
                $errors['cross_date'] = "The cross date cannot be after {$growout->code()} was sown ({$growout->sownDate->format()}).";
            }
            if ($harvestDate !== null && !isset($errors['harvest_date']) && $growout->sownDate->isSurelyBefore($harvestDate)) {
                $errors['harvest_date'] = "The harvest cannot be after {$growout->code()} was sown ({$growout->sownDate->format()}).";
            }
        }
        $columns['cross_date'] = $crossDate?->toStored();
        $columns['cross_date_approx'] = (int) ($crossDate?->approximate ?? false);
        $columns['harvest_date'] = $harvestDate?->toStored();
        $columns['harvest_date_approx'] = (int) ($harvestDate?->approximate ?? false);

        $seedCount = trim((string) ($input['seed_count'] ?? ''));
        if ($seedCount !== '' && !preg_match('/\A\d{1,' . self::SEED_COUNT_MAX_DIGITS . '}\z/', $seedCount)) {
            $errors['seed_count'] = 'Seed count must be a whole number, such as 120.';
        }
        $columns['seed_count'] = $seedCount === '' ? null : (int) $seedCount;

        $custom = [];
        try {
            $custom = $this->fieldValues->readInput(RecordType::SeedCross, $customRaw, $currentCustom);
        } catch (ValidationException $error) {
            $errors += $error->errors();
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return [$columns, $custom];
    }

    /**
     * Read one date from its year/month/day/approx boxes.
     *
     * @param array<string, string> $errors  a message is added under $key when the date is invalid
     */
    private static function readDate(mixed $raw, string $key, array &$errors): ?PartialDate
    {
        try {
            return PartialDate::fromFormArray($raw);
        } catch (\InvalidArgumentException $error) {
            $errors[$key] = $error->getMessage();

            return null;
        }
    }

    /** @return array<string, mixed> the table columns of an existing seed cross, as validated() builds them */
    private static function columnsOf(SeedCross $seedCross): array
    {
        return [
            'made_by_user_id'     => $seedCross->madeByUserId,
            'made_by_name'        => $seedCross->madeByName,
            'cross_date'          => $seedCross->crossDate->toStored(),
            'cross_date_approx'   => (int) $seedCross->crossDate->approximate,
            'harvest_date'        => $seedCross->harvestDate?->toStored(),
            'harvest_date_approx' => (int) ($seedCross->harvestDate?->approximate ?? false),
            'seed_count'          => $seedCross->seedCount,
        ];
    }

    private function existing(int $id): SeedCross
    {
        return $this->seedCrosses->find($id) ?? throw HttpException::notFound('That seed cross does not exist.');
    }
}
