<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Audit\ModeratorReason;
use SarrSelectReg\Collections\GrowerCopyService;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\RecordCode;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Corrections\CorrectionTarget;
use SarrSelectReg\Corrections\CorrectionToApply;
use SarrSelectReg\Crosses\Growout;
use SarrSelectReg\Crosses\GrowoutRepository;
use SarrSelectReg\Cultivars\Cultivar;
use SarrSelectReg\Cultivars\CultivarLabelService;
use SarrSelectReg\Cultivars\CultivarLinkService;
use SarrSelectReg\Fields\FieldValueService;
use SarrSelectReg\Fields\RecordType;
use SarrSelectReg\Users\User;

/**
 * Rules for Individual Plant Records (CLAUDE.md, DECISIONS D17-D24, D53):
 *
 * - A plant is picked out of a Growout only by the person who added that
 *   Growout (D53): picking out says "I hold this seedling", so Moderators and
 *   Admins do not do it for someone else. It stays with that Growout, and its
 *   parents are those of the Growout's Directional Cross (D23).
 * - Any signed-in member may enter a plant directly, with no Growout (D18).
 *   It needs both parents as typed names, unless it is marked as not from a
 *   recorded cross, which leaves both empty (D21).
 * - When a Growout's "germinated" number is recorded, no more plants than
 *   that can be picked from it; losses are not subtracted (D22).
 * - The name is optional and need not be unique (D20). It is typed, or put
 *   together from the plant's four optional parts (PlantName, D159); either
 *   way the full name is what is stored, shown, compared and checked.
 * - The date it was picked out or acquired is optional, and for a plant from
 *   a Growout cannot be before the seed was sown.
 * - The person who added a plant, Moderators and Admins can edit it (D19).
 *   Nobody can edit a record that has been removed (D27). A Moderator or
 *   Admin editing someone else's plant must give a reason, kept in the
 *   change log (D61).
 * - Its generation (F1, a backcross..., D230) is optional. A plant from a
 *   Growout has its cross's, like its parents; one entered directly has its
 *   own, which stays when a parent's name changes.
 * - Changing the typed name of a parent drops that parent's link to a plant
 *   record, because the link was made for the old name (D32).
 * - Another plant may have the same name; the person saving is told (D20).
 *   From Cultivar upward that ends: such a plant cannot be renamed to a name
 *   another plant at Cultivar or above has, or lose its name or the clone
 *   name it holds (CultivarNameRule, D117, D166). Its cultivar's record
 *   takes the new clone name with it (D247).
 * - Its other names (D227) are changed on the edit form, by the rules of
 *   PlantOtherNameService; a new plant has none.
 * - The cultivar it was received as, "Labelled as cultivar" (D248), is read
 *   and saved by CultivarLabelService in the same way.
 * - Every new plant starts as an Individual Plant Record.
 * - Picking a plant out of a Growout gives the person a grower copy of it, in
 *   the same transaction. Someone entering a plant directly gets one when
 *   "I grow this plant" is ticked (D37).
 * - Its makeup (hybrid class and species shares, D159) is optional and is
 *   checked and saved by PlantMakeupService, with the form's other fields. It
 *   is not asked for when a plant is picked out of a Growout.
 * - Its traits (D159) are optional too, and are checked and saved by
 *   PlantTraitService in the same way; the pick-out form does not ask for them.
 * - Every change, including custom field values, goes in the change log.
 */
final class PlantService
{
    private const ENTITY = 'plant';

    public const NAME_MAX = 100;

    public function __construct(
        private readonly Database $db,
        private readonly PlantRepository $plants,
        private readonly GrowoutRepository $growouts,
        private readonly GrowerCopyService $growerCopies,
        private readonly FieldValueService $fieldValues,
        private readonly PlantMakeupService $makeups,
        private readonly PlantTraitService $traits,
        private readonly PlantOtherNameService $otherNames,
        private readonly CultivarNameRule $nameRule,
        private readonly CultivarLinkService $cultivarLinks,
        private readonly CultivarLabelService $cultivarLabels,
        private readonly ChangeLog $changeLog
    ) {
    }

    /**
     * Pick a plant out of a Growout. The Growout is read again and its room
     * checked inside the transaction, so two people picking at the same moment
     * cannot together pass the number germinated. The person picking gets a
     * grower copy of the plant in the same transaction (D37).
     *
     * @param array<string, mixed> $input     name and its parts (PlantName::PARTS), picked_date[]
     * @param array<string, mixed> $customRaw the submitted custom[...] values
     * @throws ValidationException|HttpException
     */
    public function pickOut(User $actor, int $growoutId, array $input, array $customRaw): Plant
    {
        $growout = $this->existingGrowout($growoutId);
        if (!$this->canPickOut($actor, $growout)) {
            throw HttpException::forbidden('Only the person who added this growout can pick plants out of it.')
                ->withBackLink($growout->path(), $growout->code());
        }

        $id = $this->db->transaction(function () use ($actor, $growoutId, $input, $customRaw): int {
            $growout = $this->existingGrowout($growoutId);
            if (!$this->hasRoom($growout)) {
                throw new ValidationException(['form' => "All {$growout->germinated} seedlings that germinated in {$growout->code()} already have plant records."]);
            }
            // The pick-out form does not ask for a makeup or traits; whatever is sent is not read.
            [$columns, $custom] = $this->validated($growout, true, Stage::Individual, ['makeup' => [], 'traits' => []] + $input, $customRaw, [], self::noMakeup(), $this->traits->none());

            $id = $this->insert($actor, $columns + ['growout_id' => $growout->id], $custom, 'picked from ' . $growout->code());
            $this->growerCopies->add($actor, $id);

            return $id;
        });

        return $this->existing($id);
    }

    /**
     * Enter a plant directly, with no Growout. With grows_it set, the person
     * entering it gets a grower copy in the same transaction (D37).
     *
     * @param array<string, mixed> $input     name and its parts, picked_date[], no_cross, pod_parent, pollen_parent, generation, backcross_to, grows_it, makeup[], traits[], cultivar_label
     * @param array<string, mixed> $customRaw
     * @throws ValidationException
     */
    public function createDirect(User $actor, array $input, array $customRaw): Plant
    {
        $id = $this->db->transaction(function () use ($actor, $input, $customRaw): int {
            [$columns, $custom, $makeup, $traits, , $label] = $this->validated(null, false, Stage::Individual, $input, $customRaw, [], self::noMakeup(), $this->traits->none());

            $id = $this->insert($actor, $columns, $custom, 'direct entry');
            $this->makeups->save($actor, $id, $makeup);
            $this->traits->save($actor, $id, $traits);
            $this->cultivarLabels->save($actor, $this->existing($id), $label);
            if (!empty($input['grows_it'])) {
                $this->growerCopies->add($actor, $id);
            }

            return $id;
        });

        return $this->existing($id);
    }

    /**
     * Change a plant. Whether it came from a Growout never changes, so a
     * plant from a Growout keeps taking its parents from the cross.
     *
     * @param array<string, mixed> $input same shape as pickOut() or createDirect(), plus reason, and
     *                                    other_names[] and keep_old_name (PlantOtherNameService::read())
     * @param array<string, mixed> $customRaw
     * @param CorrectionToApply|null $correction the suggested correction the form was opened for, accepted when this saves a change (D162)
     * @return bool true when anything changed
     * @throws ValidationException|HttpException
     */
    public function update(User $actor, int $id, array $input, array $customRaw, ?CorrectionToApply $correction = null): bool
    {
        $this->guardEditable($actor, $this->existing($id));

        return $this->db->transaction(function () use ($actor, $id, $input, $customRaw, $correction): bool {
            $plant = $this->existing($id);
            // Again, on the row as it is now: it may have been removed a moment ago.
            $this->guardEditable($actor, $plant);
            $growout = $plant->growoutId === null ? null : $this->existingGrowout($plant->growoutId);
            $currentCustom = $this->fieldValues->load(RecordType::Plant, $plant->id);
            $reasonErrors = [];
            $reason = ModeratorReason::read($actor, $plant->createdBy, $input['reason'] ?? '', $reasonErrors);
            [$columns, $custom, $makeup, $traits, $otherNames, $label] = ModeratorReason::check($reasonErrors, function () use ($plant, $growout, $input, $customRaw, $currentCustom): array {
                $checked = $this->validated($growout, $plant->isFromGrowout(), $plant->stage, $input, $customRaw, $currentCustom, $this->makeups->of($plant->id), $this->traits->of($plant->id), $plant);
                $this->guardRename($plant, $checked[0]);

                return $checked;
            });

            $before = PlantInput::columnsOf($plant);
            $changes = array_filter(
                $columns,
                static fn (mixed $value, string $column): bool => $value !== $before[$column],
                ARRAY_FILTER_USE_BOTH
            );

            if ($changes !== []) {
                $this->plants->update($plant->id, $changes + $this->linksToDrop($actor, $plant, $changes), $actor->id);
                $this->logChanges($actor, $plant->id, $before, $changes);
                $this->cultivarLinks->rename($actor, $this->existing($plant->id));
            }
            $customChanged = $this->fieldValues->save(RecordType::Plant, $plant->id, $custom, $actor->id);
            $makeupChanged = $this->makeups->save($actor, $plant->id, $makeup);
            $traitsChanged = $this->traits->save($actor, $plant->id, $traits);
            $otherNamesChanged = $this->otherNames->save($actor, $plant->id, $otherNames);
            $labelChanged = $this->cultivarLabels->save($actor, $this->existing($plant->id), $label);
            if (($makeupChanged || $traitsChanged || $otherNamesChanged) && $changes === []) {
                // The makeup, the traits and the other names are part of the record, so the page's "last changed" follows them.
                $this->plants->update($plant->id, [], $actor->id);
            }

            $changed = $changes !== [] || $customChanged || $makeupChanged || $traitsChanged || $otherNamesChanged || $labelChanged;
            if ($changed) {
                ModeratorReason::log($this->changeLog, $actor, self::ENTITY, $plant->id, $reason);
                $correction?->markApplied($actor, CorrectionTarget::Plant, $plant->id);
            }

            return $changed;
        });
    }

    /** May this person pick a plant out of the growout? Only the person who added it (D53). */
    public function canPickOut(?User $user, Growout $growout): bool
    {
        return $user !== null && $user->id === $growout->createdBy;
    }

    /** False once every seedling that germinated has a plant record (D22). */
    public function hasRoom(Growout $growout): bool
    {
        return $growout->germinated === null || $this->plants->countForGrowout($growout->id) < $growout->germinated;
    }

    /**
     * May this person edit the plant? Whoever added it, Moderators and Admins
     * (D19); nobody once the record has been removed (D27).
     */
    public function canEdit(?User $user, Plant $plant): bool
    {
        return $user !== null && !$plant->isRemoved() && ($user->id === $plant->createdBy || $user->canModerate());
    }

    /**
     * Stop, with the reason, when this person may not change the plant.
     * Services call it before their transaction and again inside it, on the
     * freshly read plant.
     *
     * @throws HttpException 403
     */
    public function guardEditable(?User $user, Plant $plant): void
    {
        if ($plant->isRemoved()) {
            throw HttpException::forbidden("{$plant->code()} has been removed, so it cannot be changed.")
                ->withBackLink($plant->path(), $plant->code());
        }
        if (!$this->canEdit($user, $plant)) {
            throw HttpException::forbidden('Only the person who added this plant, Moderators and Admins can change it.')
                ->withBackLink($plant->path(), $plant->code());
        }
    }

    /**
     * Stop a change of name or clone name that would break the rule from
     * Cultivar upward (CultivarNameRule::changeErrors(), D117, D166).
     *
     * @param array<string, mixed> $columns the checked columns about to be saved
     * @throws ValidationException
     */
    private function guardRename(Plant $plant, array $columns): void
    {
        $errors = $this->nameRule->changeErrors($plant, $columns['name'], $columns['clone_name'], (bool) $columns['name_from_parts']);
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
    }

    /**
     * Other plants with the same name, compared like parent names so case and
     * spacing do not matter (D20). Empty for a plant with no name.
     *
     * @return list<Plant>
     */
    public function sameNamed(Plant $plant): array
    {
        return $plant->name === null ? [] : $this->plants->named((string) PlantName::key($plant->name), $plant->id);
    }

    /**
     * Save a new plant with its log entry and custom values. Runs inside the
     * caller's transaction.
     *
     * @param array<string, mixed> $columns
     * @param array<string, mixed> $custom
     */
    private function insert(User $actor, array $columns, array $custom, string $note): int
    {
        $id = $this->plants->create($columns + ['stage' => Stage::Individual->value], $actor->id);
        $this->changeLog->record($actor->id, 'create', self::ENTITY, $id, null, null, null, $note);
        $this->fieldValues->save(RecordType::Plant, $id, $custom, $actor->id);

        return $id;
    }

    /**
     * Check the built-in fields, the custom fields, the makeup and the traits together,
     * so the form shows every problem at once. The built-in fields are read
     * by PlantInput, which needs no database; the custom fields, the makeup
     * and the traits are read here, because which fields, species and traits
     * exist is in the database (FieldValueService, PlantMakeupService,
     * PlantTraitService).
     *
     * @param Growout|null         $growout     the Growout the plant belongs to, if any
     * @param bool                 $fromGrowout true: the parents come from the cross and are not read
     * @param Stage                $stage       the plant's stage, which decides the marks in its name (D166)
     * @param array<string, mixed> $input
     * @param array<string, mixed> $customRaw
     * @param array<string, mixed> $currentCustom
     * @param PlantMakeup          $currentMakeup the makeup on record (empty for a new plant)
     * @param PlantTraits          $currentTraits the traits on record (PlantTraitService::none() for a new plant)
     * @return array{0: array<string, mixed>, 1: array<string, mixed>, 2: PlantMakeup, 3: PlantTraits, 4: list<PlantOtherName>, 5: Cultivar|null} [table columns, custom values, makeup, traits, other names, the cultivar it is labelled as]
     * @throws ValidationException
     */
    private function validated(?Growout $growout, bool $fromGrowout, Stage $stage, array $input, array $customRaw, array $currentCustom, PlantMakeup $currentMakeup, PlantTraits $currentTraits, ?Plant $edited = null): array
    {
        $errors = [];
        $columns = PlantInput::columns($growout, $fromGrowout, $stage, $input, $errors);

        $custom = [];
        try {
            $custom = $this->fieldValues->readInput(RecordType::Plant, $customRaw, $currentCustom);
        } catch (ValidationException $error) {
            $errors += $error->errors();
        }

        $makeup = $currentMakeup;
        try {
            $makeup = $this->makeups->read($input['makeup'] ?? [], $currentMakeup);
        } catch (ValidationException $error) {
            $errors += $error->errors();
        }

        $traits = $currentTraits;
        try {
            $traits = $this->traits->read($input['traits'] ?? [], $currentTraits, $makeup->speciesIds());
        } catch (ValidationException $error) {
            $errors += $error->errors();
        }

        $otherNames = [];
        try {
            $otherNames = $edited === null ? [] : $this->otherNames->read($input, $edited, $columns['name_key']);
        } catch (ValidationException $error) {
            $errors += $error->errors();
        }

        $label = null;
        try {
            $label = $this->cultivarLabels->read($input[CultivarLabelService::FIELD] ?? null, $edited, $fromGrowout);
        } catch (ValidationException $error) {
            $errors += $error->errors();
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return [$columns, $custom, $makeup, $traits, $otherNames, $label];
    }

    /** The makeup of a plant that does not exist yet. */
    private static function noMakeup(): PlantMakeup
    {
        return new PlantMakeup(null, []);
    }

    /**
     * One log entry per changed field. The *_key columns only mirror a name
     * that is logged itself, and name_from_parts only says how the name came
     * about, so they are left out. A part that changes the full name gives
     * two entries: the part, and the name.
     *
     * @param array<string, mixed> $before
     * @param array<string, mixed> $changes
     */
    private function logChanges(User $actor, int $plantId, array $before, array $changes): void
    {
        foreach ($changes as $column => $new) {
            if (str_ends_with($column, '_key') || $column === 'name_from_parts') {
                continue;
            }
            $words = static fn (mixed $value): ?string => match (true) {
                $value === null => null,
                in_array($column, ['generation', 'backcross_to'], true) => RecordedGeneration::columnInWords($column, $value),
                default => (string) $value,
            };
            $this->changeLog->record($actor->id, 'edit', self::ENTITY, $plantId, $column, $words($before[$column]), $words($new));
        }
    }

    /**
     * The parent links to clear because that parent's typed name changed (or
     * was taken away), each logged. Runs inside update()'s transaction.
     *
     * @param array<string, mixed> $changes the columns being changed
     * @return array<string, null> link column => null
     */
    private function linksToDrop(User $actor, Plant $plant, array $changes): array
    {
        $links = ['pod' => $plant->ownPodParentPlantId, 'pollen' => $plant->ownPollenParentPlantId];
        $drop = [];
        foreach ($links as $side => $linkedId) {
            if ($linkedId !== null && array_key_exists($side . '_parent_key', $changes)) {
                $drop[$side . '_parent_plant_id'] = null;
                $this->changeLog->record(
                    $actor->id,
                    'unlink',
                    self::ENTITY,
                    $plant->id,
                    $side . '_parent_plant',
                    RecordCode::format(Plant::CODE_PREFIX, $linkedId),
                    null,
                    'parent name changed'
                );
            }
        }

        return $drop;
    }

    private function existing(int $id): Plant
    {
        return $this->plants->find($id) ?? throw HttpException::notFound('That plant does not exist.');
    }

    private function existingGrowout(int $id): Growout
    {
        return $this->growouts->find($id) ?? throw HttpException::notFound('That growout does not exist.');
    }
}
