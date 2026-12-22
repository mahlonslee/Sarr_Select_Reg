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
use SarrSelectReg\Plants\PlantRepository;
use SarrSelectReg\Users\User;

/**
 * Rules for Growouts (CLAUDE.md, docs/REBUILD_PLAN.md 2.6, DECISIONS D10-D12):
 *
 * - A Growout belongs to one Seed Cross, and never moves to another. One
 *   Seed Cross can have many; each sowing is its own Growout, even when the
 *   same grower sows the same Seed Cross again in another year.
 * - Any signed-in grower can add one. Its creator, Moderators and Admins can
 *   edit it and record losses.
 * - The grower is either the person adding the record, or a typed name
 *   (someone without an account).
 * - The sown date is required (a year alone is fine) and cannot be before the
 *   Seed Cross was made, nor before its seed was harvested when that date is
 *   recorded (D14). Seeds sown and germinated are optional whole numbers,
 *   and germinated cannot be more than seeds sown.
 * - Losses are dated entries that are only added. The total lost cannot be
 *   more than the number germinated (or, before germination is counted, the
 *   number sown), so those counts cannot be edited below it, germinated cannot
 *   be cleared, and the sown date cannot be moved after a loss.
 * - Moderators and Admins can strike out a wrong loss entry, with a reason.
 *   It stays visible but no longer counts.
 * - No more plants can be picked out of a Growout than germinated (D22, checked
 *   in Plants\PlantService), so germinated cannot be edited below the number
 *   of plants already picked out.
 * - Every change, including custom field values and losses, goes in the change log.
 *
 * Recording and striking out losses is GrowoutLossService.
 */
final class GrowoutService
{
    public const ENTITY = 'growout';

    /** Form value of the "grower" choice: the person who added the record, or a typed name. */
    public const GROWER_MEMBER = 'member';
    public const GROWER_OTHER = 'other';

    public const GROWER_NAME_MAX = 100;
    /** The most digits a count may have (seeds sown, germinated, and a loss: GrowoutLossService). */
    public const COUNT_MAX_DIGITS = 7;

    public function __construct(
        private readonly Database $db,
        private readonly GrowoutRepository $growouts,
        private readonly SeedCrossRepository $seedCrosses,
        private readonly PlantRepository $plants,
        private readonly FieldValueService $fieldValues,
        private readonly ChangeLog $changeLog
    ) {
    }

    /**
     * Add a Growout under a Seed Cross.
     *
     * @param array<string, mixed> $input     grower, grower_name, sown_date[], seeds_sown, germinated
     * @param array<string, mixed> $customRaw the submitted custom[...] values
     * @throws ValidationException
     */
    public function create(User $actor, SeedCross $seedCross, array $input, array $customRaw): Growout
    {
        [$columns, $custom] = $this->validated($actor->id, $seedCross, null, [], $input, $customRaw, []);
        $columns['seed_cross_id'] = $seedCross->id;

        $id = $this->db->transaction(function () use ($actor, $seedCross, $columns, $custom): int {
            $id = $this->growouts->create($columns, $actor->id);
            $this->changeLog->record($actor->id, 'create', self::ENTITY, $id, null, null, null, 'under ' . $seedCross->code());
            $this->fieldValues->save(RecordType::Growout, $id, $custom, $actor->id);

            return $id;
        });

        return $this->existing($id);
    }

    /**
     * Change a Growout. "Grower member" always means the person who added
     * the record, whoever is editing it.
     *
     * The checks run inside the transaction, so a loss or a Seed Cross edit
     * saved at the same moment cannot slip past them.
     *
     * @param array<string, mixed> $input same shape as create()
     * @param array<string, mixed> $customRaw
     * @param CorrectionToApply|null $correction the suggested correction the form was opened for, accepted when this saves a change (D162)
     * @return bool true when anything changed
     * @throws ValidationException|HttpException
     */
    public function update(User $actor, int $id, array $input, array $customRaw, ?CorrectionToApply $correction = null): bool
    {
        $this->requireCanEdit($actor, $this->existing($id));

        return $this->db->transaction(function () use ($actor, $id, $input, $customRaw, $correction): bool {
            $growout = $this->existing($id);
            $seedCross = $this->seedCrosses->find($growout->seedCrossId)
                ?? throw HttpException::notFound('That seed cross does not exist.');

            $currentCustom = $this->fieldValues->load(RecordType::Growout, $growout->id);
            $countedLosses = array_values(array_filter(
                $this->growouts->losses($growout->id),
                static fn (GrowoutLoss $loss): bool => !$loss->isStruck()
            ));
            $reasonErrors = [];
            $reason = ModeratorReason::read($actor, $growout->createdBy, $input['reason'] ?? '', $reasonErrors);
            [$columns, $custom] = ModeratorReason::check(
                $reasonErrors,
                fn (): array => $this->validated($growout->createdBy, $seedCross, $growout, $countedLosses, $input, $customRaw, $currentCustom)
            );

            $before = self::columnsOf($growout);
            $changes = array_filter(
                $columns,
                static fn (mixed $value, string $column): bool => $value !== $before[$column],
                ARRAY_FILTER_USE_BOTH
            );

            if ($changes !== []) {
                $this->growouts->update($growout->id, $changes, $actor->id);
                foreach ($changes as $column => $new) {
                    $this->changeLog->record(
                        $actor->id,
                        'edit',
                        self::ENTITY,
                        $growout->id,
                        $column,
                        $before[$column] === null ? null : (string) $before[$column],
                        $new === null ? null : (string) $new
                    );
                }
            }
            $customChanged = $this->fieldValues->save(RecordType::Growout, $growout->id, $custom, $actor->id);

            $changed = $changes !== [] || $customChanged;
            if ($changed) {
                ModeratorReason::log($this->changeLog, $actor, self::ENTITY, $growout->id, $reason);
                $correction?->markApplied($actor, CorrectionTarget::Growout, $growout->id);
            }

            return $changed;
        });
    }

    /** May this person edit the growout? Its creator, Moderators and Admins may. */
    public function canEdit(?User $user, Growout $growout): bool
    {
        return $user !== null && ($user->id === $growout->createdBy || $user->canModerate());
    }

    /**
     * The form values for an existing growout (the opposite of validated()).
     *
     * @return array<string, mixed>
     */
    public static function toFormInput(Growout $growout): array
    {
        return [
            'grower'      => $growout->growerUserId !== null ? self::GROWER_MEMBER : self::GROWER_OTHER,
            'grower_name' => (string) $growout->growerName,
            'sown_date'   => $growout->sownDate->toFormArray(),
            'seeds_sown'  => $growout->seedsSown === null ? '' : (string) $growout->seedsSown,
            'germinated'  => $growout->germinated === null ? '' : (string) $growout->germinated,
        ];
    }

    /**
     * Check the built-in and custom fields together, so the form shows every
     * problem at once.
     *
     * @param int                  $memberId      the user meant by "grower member"
     * @param Growout|null         $existing      the growout being edited, or null for a new one
     * @param list<GrowoutLoss>    $countedLosses its loss entries that still count (not struck out)
     * @param array<string, mixed> $input
     * @param array<string, mixed> $customRaw
     * @param array<string, mixed> $currentCustom
     * @return array{0: array<string, mixed>, 1: array<string, mixed>} [table columns, custom values]
     * @throws ValidationException
     */
    private function validated(
        int $memberId,
        SeedCross $seedCross,
        ?Growout $existing,
        array $countedLosses,
        array $input,
        array $customRaw,
        array $currentCustom
    ): array {
        $errors = [];
        $columns = $this->growerColumns($memberId, $input, $errors)
            + $this->sownColumns($seedCross, $existing, $countedLosses, $input, $errors)
            + $this->countColumns($existing, $input, $errors);

        $custom = [];
        try {
            $custom = $this->fieldValues->readInput(RecordType::Growout, $customRaw, $currentCustom);
        } catch (ValidationException $error) {
            $errors += $error->errors();
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return [$columns, $custom];
    }

    /**
     * @param array<string, mixed>  $input
     * @param array<string, string> $errors
     * @return array<string, mixed> grower_user_id, grower_name
     */
    private function growerColumns(int $memberId, array $input, array &$errors): array
    {
        if (($input['grower'] ?? '') !== self::GROWER_OTHER) {
            return ['grower_user_id' => $memberId, 'grower_name' => null];
        }

        $name = Text::oneLine((string) ($input['grower_name'] ?? ''));
        if ($name === '') {
            $errors['grower_name'] = 'Type the name of the person who grew the seed.';
        } elseif (mb_strlen($name) > self::GROWER_NAME_MAX) {
            $errors['grower_name'] = 'The name can be at most ' . self::GROWER_NAME_MAX . ' characters.';
        }

        return ['grower_user_id' => null, 'grower_name' => $name];
    }

    /**
     * The sown date must fall between the cross date and the first counted
     * loss, and not after any of the Growout's plants was picked out.
     *
     * @param Growout|null          $existing the Growout being edited, or null when adding
     * @param list<GrowoutLoss>     $countedLosses
     * @param array<string, mixed>  $input
     * @param array<string, string> $errors
     * @return array<string, mixed> sown_date, sown_date_approx
     */
    private function sownColumns(SeedCross $seedCross, ?Growout $existing, array $countedLosses, array $input, array &$errors): array
    {
        $sown = self::readDate($input['sown_date'] ?? null, 'sown_date', $errors);
        if ($sown === null && !isset($errors['sown_date'])) {
            $errors['sown_date'] = 'Enter at least the year the seed was sown.';
        }
        if ($sown !== null && $sown->isSurelyBefore($seedCross->crossDate)) {
            $errors['sown_date'] = 'Seed cannot be sown before the cross was made (' . $seedCross->crossDate->format() . ').';
        } elseif ($sown !== null && $seedCross->harvestDate !== null && $sown->isSurelyBefore($seedCross->harvestDate)) {
            // D14: seed cannot be sown before it was harvested, when the harvest date is known.
            $errors['sown_date'] = 'Seed cannot be sown before it was harvested (' . $seedCross->harvestDate->format() . ').';
        }
        if ($sown !== null && !isset($errors['sown_date'])) {
            foreach ($countedLosses as $loss) {
                if ($loss->date->isSurelyBefore($sown)) {
                    $errors['sown_date'] = 'Seed cannot be sown after a recorded loss (' . $loss->date->format()
                        . '). If that loss entry is wrong, a Moderator can strike it out.';
                    break;
                }
            }
        }
        if ($sown !== null && !isset($errors['sown_date']) && $existing !== null) {
            // The same rule PlantService applies from the plant's side.
            foreach ($this->plants->forGrowout($existing->id) as $plant) {
                if ($plant->pickedDate !== null && $plant->pickedDate->isSurelyBefore($sown)) {
                    $errors['sown_date'] = "Seed cannot be sown after a plant was picked out ({$plant->code()}, "
                        . $plant->pickedDate->format() . "). Correct that plant's date first if it is wrong.";
                    break;
                }
            }
        }

        return [
            'sown_date'        => $sown?->toStored(),
            'sown_date_approx' => (int) ($sown?->approximate ?? false),
        ];
    }

    /**
     * Germinated must cover the seedlings already counted as lost and the
     * plants already picked out. Once it is counted it cannot be cleared while
     * losses count against it, or the loss total would no longer be checked.
     *
     * @param array<string, mixed>  $input
     * @param array<string, string> $errors
     * @return array<string, mixed> seeds_sown, germinated
     */
    private function countColumns(?Growout $existing, array $input, array &$errors): array
    {
        $alreadyLost = $existing?->totalLost ?? 0;
        $seedsSown = self::readCount($input['seeds_sown'] ?? '', 'seeds_sown', 'Seeds sown must be a whole number, such as 120.', $errors);
        $germinated = self::readCount($input['germinated'] ?? '', 'germinated', 'Germinated must be a whole number, such as 80.', $errors);

        if ($seedsSown !== null && $germinated !== null && $germinated > $seedsSown) {
            $errors['germinated'] = 'Germinated cannot be more than the seeds sown (' . $seedsSown . ').';
        }
        if ($germinated !== null && $germinated < $alreadyLost && !isset($errors['germinated'])) {
            $errors['germinated'] = 'Germinated cannot be less than the ' . $alreadyLost . ' already recorded as lost.';
        }
        if ($seedsSown !== null && $seedsSown < $alreadyLost && !isset($errors['seeds_sown'])) {
            $errors['seeds_sown'] = 'Seeds sown cannot be less than the ' . $alreadyLost . ' already recorded as lost.';
        }
        $picked = $existing === null ? 0 : $this->plants->countForGrowout($existing->id);
        if ($germinated !== null && $germinated < $picked && !isset($errors['germinated'])) {
            $errors['germinated'] = 'Germinated cannot be less than the ' . $picked
                . ($picked === 1 ? ' plant' : ' plants') . ' already picked out of this growout.';
        }
        $wasCounted = $existing?->germinated !== null;
        if ($germinated === null && $wasCounted && $alreadyLost > 0 && !isset($errors['germinated'])) {
            $errors['germinated'] = 'Germinated cannot be left empty while ' . $alreadyLost . ' seedlings are recorded as lost.';
        }

        return ['seeds_sown' => $seedsSown, 'germinated' => $germinated];
    }

    /**
     * Read one date from its year/month/day/approx boxes. Also used for the
     * date of a loss (GrowoutLossService).
     *
     * @param array<string, string> $errors  a message is added under $key when the date is invalid
     */
    public static function readDate(mixed $raw, string $key, array &$errors): ?PartialDate
    {
        try {
            return PartialDate::fromFormArray($raw);
        } catch (\InvalidArgumentException $error) {
            $errors[$key] = $error->getMessage();

            return null;
        }
    }

    /**
     * Read an optional whole number. Returns null when the box is empty.
     *
     * @param array<string, string> $errors  $message is added under $key when the value is not a whole number
     */
    private static function readCount(mixed $raw, string $key, string $message, array &$errors): ?int
    {
        $text = trim((string) $raw);
        if ($text === '') {
            return null;
        }
        if (!preg_match('/\A\d{1,' . self::COUNT_MAX_DIGITS . '}\z/', $text)) {
            $errors[$key] = $message;

            return null;
        }

        return (int) $text;
    }

    /** @return array<string, mixed> the table columns of an existing growout, as validated() builds them */
    private static function columnsOf(Growout $growout): array
    {
        return [
            'grower_user_id'   => $growout->growerUserId,
            'grower_name'      => $growout->growerName,
            'sown_date'        => $growout->sownDate->toStored(),
            'sown_date_approx' => (int) $growout->sownDate->approximate,
            'seeds_sown'       => $growout->seedsSown,
            'germinated'       => $growout->germinated,
        ];
    }

    /**
     * Stop when this person may not edit the growout (canEdit()). Also asked
     * by GrowoutLossService before a loss is recorded.
     *
     * @throws HttpException 403
     */
    public function requireCanEdit(User $actor, Growout $growout): void
    {
        if (!$this->canEdit($actor, $growout)) {
            throw HttpException::forbidden('Only the person who added this growout, Moderators and Admins can change it.')
                ->withBackLink($growout->path(), $growout->code());
        }
    }

    private function existing(int $id): Growout
    {
        return $this->growouts->find($id) ?? throw HttpException::notFound('That growout does not exist.');
    }
}
