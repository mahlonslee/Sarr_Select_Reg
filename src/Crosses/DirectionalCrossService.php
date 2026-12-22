<?php

declare(strict_types=1);

namespace SarrSelectReg\Crosses;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Audit\ModeratorReason;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\NameMarks;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Corrections\CorrectionTarget;
use SarrSelectReg\Corrections\CorrectionToApply;
use SarrSelectReg\Fields\FieldValueService;
use SarrSelectReg\Fields\RecordType;
use SarrSelectReg\Plants\RecordedGeneration;
use SarrSelectReg\Users\User;

/**
 * Rules for Directional Crosses (CLAUDE.md, docs/REBUILD_PLAN.md 2.6):
 *
 * - Any signed-in grower can record a cross. Its creator, Moderators and
 *   Admins can edit it.
 * - The same pod and pollen parents, in the same direction, can be recorded
 *   only once. Names are compared with ParentName::key(), so "S. Flava" and
 *   "s.  flava" count as the same parent.
 * - A cross can be a self: the pod parent pollinated with its own pollen
 *   (D98). A self has no pollen parent of its own and no reciprocal. There
 *   is one self per pod parent: per plant record when the pod parent is
 *   linked to one, so two plant records that share a name each have their
 *   own (D134). A self is never the same cross as "A × A" typed by hand.
 * - A × B and B × A are separate crosses. When both are recorded the site
 *   links them as reciprocals; Moderators can link or unlink them by hand
 *   (for example when the names were typed differently). Editing a parent
 *   name redoes a link the site made, but keeps one made by hand (D16).
 *   The links themselves are kept by ReciprocalLinkService.
 * - A parent can be linked to its plant record (Plants\ParentLinkService).
 *   Changing that parent's name drops the link, because it was made for the
 *   old name (D28).
 * - Its generation (F1, a backcross..., D230) is optional and is that of every
 *   plant from it. It stays when a parent's name changes; making the cross a
 *   self takes away only which parent a backcross goes back to.
 * - Every change, including custom field values, goes in the change log.
 */
final class DirectionalCrossService
{
    /** The entity name used in the change log (the same one custom field values use). */
    public const ENTITY = 'directional_cross';

    private const PARENT_LABELS = ['pod_parent' => 'Pod parent', 'pollen_parent' => 'Pollen parent'];

    /** The change-log note on what a cross loses when it is made a self. */
    private const NOW_A_SELF = 'now a self';

    public function __construct(
        private readonly Database $db,
        private readonly DirectionalCrossRepository $crosses,
        private readonly ReciprocalLinkService $reciprocals,
        private readonly FieldValueService $fieldValues,
        private readonly ChangeLog $changeLog
    ) {
    }

    /**
     * Record a new cross, with its custom field values.
     *
     * @param array<string, mixed> $input     pod_parent, pollen_parent, is_self (ticked = a self; the pollen parent is then ignored), generation and backcross_to
     * @param array<string, mixed> $customRaw the submitted custom[...] values
     * @throws ValidationException     when a value breaks a rule
     * @throws DuplicateCrossException when the cross is already recorded
     */
    public function create(User $actor, array $input, array $customRaw): DirectionalCross
    {
        [$columns, $custom] = $this->validated($input, $customRaw, []);

        $id = $this->db->transaction(function () use ($actor, $columns, $custom): int {
            // Checked inside the transaction, so two people saving the same cross
            // at the same moment cannot both get through.
            // A new cross has no parent linked to a plant record yet.
            $this->guardAgainstDuplicate($columns, null, null);
            $id = $this->crosses->create($columns, $actor->id);
            $this->changeLog->record(
                $actor->id,
                'create',
                self::ENTITY,
                $id,
                null,
                null,
                $columns['pod_parent'] . ' × ' . self::pollenValue($columns)
            );
            $this->fieldValues->save(RecordType::DirectionalCross, $id, $custom, $actor->id);
            $this->reciprocals->linkMatchingReciprocal($actor->id, $id, $columns);

            return $id;
        });

        return $this->existing($id);
    }

    /**
     * Change a cross's parents, generation and custom field values.
     *
     * If the parents change, a reciprocal link the site made itself is
     * removed and the site looks for a reciprocal that matches the new
     * parents. A link a Moderator made by hand stays (D16).
     *
     * Ticking "Self" on an ordinary cross takes its pollen parent away, and
     * with it the pollen parent's plant link and the reciprocal link, even
     * one made by hand: a self has no reverse (D134). Each is logged.
     * Unticking it asks for a pollen parent again.
     *
     * @param array<string, mixed> $input     pod_parent, pollen_parent, is_self, generation, backcross_to, and reason where one is needed
     * @param array<string, mixed> $customRaw
     * @param CorrectionToApply|null $correction the suggested correction the form was opened for, accepted when this saves a change (D162)
     * @return bool true when anything changed
     * @throws ValidationException|DuplicateCrossException|HttpException
     */
    public function update(User $actor, int $id, array $input, array $customRaw, ?CorrectionToApply $correction = null): bool
    {
        $cross = $this->existing($id);
        if (!$this->canEdit($actor, $cross)) {
            throw HttpException::forbidden('Only the person who added this cross, Moderators and Admins can edit it.')
                ->withBackLink($cross->path(), $cross->code());
        }

        return $this->db->transaction(function () use ($actor, $id, $input, $customRaw, $correction): bool {
            // Read again inside the transaction, so the link state is current.
            $cross = $this->existing($id);
            $currentCustom = $this->fieldValues->load(RecordType::DirectionalCross, $cross->id);
            $reasonErrors = [];
            $reason = ModeratorReason::read($actor, $cross->createdBy, $input['reason'] ?? '', $reasonErrors);
            [$columns, $custom] = ModeratorReason::check(
                $reasonErrors,
                fn (): array => $this->validated($input, $customRaw, $currentCustom)
            );
            $isSelf = $columns['is_self'] === 1;
            $podKeyChanged = $columns['pod_parent_key'] !== ParentName::key($cross->podParent);
            $keysChanged = $podKeyChanged || $columns['pollen_parent_key'] !== ParentName::key($cross->pollenParent);
            // The pod parent's plant link goes when its name changes (D28), so a self is then compared without one.
            $this->guardAgainstDuplicate($columns, $podKeyChanged ? null : $cross->podParentPlantId, $cross->id);

            $changes = [];
            foreach (['pod_parent', 'pollen_parent'] as $column) {
                if ($columns[$column] !== ($column === 'pod_parent' ? $cross->podParent : $cross->pollenParent)) {
                    $changes[$column] = $columns[$column];
                    $changes[$column . '_key'] = $columns[$column . '_key'];
                }
            }
            if ($isSelf !== $cross->isSelf) {
                $changes['is_self'] = $columns['is_self'];
            }
            foreach (RecordedGeneration::columnsOf($cross->generation) as $column => $value) {
                if ($columns[$column] !== $value) {
                    $changes[$column] = $columns[$column];
                }
            }

            if ($isSelf) {
                // First, in its own statement: the database refuses a self that still has a reciprocal.
                $this->reciprocals->removeReciprocalLink($actor->id, $cross->id, $cross->reciprocalId, self::NOW_A_SELF);
            }
            if ($changes !== []) {
                $this->crosses->update($cross->id, $changes + $this->parentLinkChanges($actor, $cross, $columns), $actor->id);
                $this->logEdits($actor->id, $cross, $columns);
            }
            if (!$isSelf && ($keysChanged || $cross->isSelf) && !$cross->reciprocalByHand) {
                // A link the site made matched the old parents, so it no longer holds.
                $this->reciprocals->removeReciprocalLink($actor->id, $cross->id, $cross->reciprocalId);
                $this->reciprocals->linkMatchingReciprocal($actor->id, $cross->id, $columns);
            }
            $customChanged = $this->fieldValues->save(RecordType::DirectionalCross, $cross->id, $custom, $actor->id);

            $changed = $changes !== [] || $customChanged;
            if ($changed) {
                ModeratorReason::log($this->changeLog, $actor, self::ENTITY, $cross->id, $reason);
                $correction?->markApplied($actor, CorrectionTarget::DirectionalCross, $cross->id);
            }

            return $changed;
        });
    }

    /** May this person edit the cross? Its creator, Moderators and Admins may. */
    public function canEdit(?User $user, DirectionalCross $cross): bool
    {
        return $user !== null && ($user->id === $cross->createdBy || $user->canModerate());
    }

    /**
     * Check the built-in and custom fields together, so the form shows every
     * problem at once.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $customRaw
     * @param array<string, mixed> $currentCustom the record's current custom values (for retired choices)
     * For a self the pollen parent typed (if any) is ignored: the pollen
     * columns repeat the pod parent's, as the database asks (migration 0030).
     *
     * @return array{0: array{pod_parent: string, pod_parent_key: string, pollen_parent: string, pollen_parent_key: string, is_self: int,
     *                  generation: ?string, backcross_to: ?string},
     *               1: array<string, mixed>}
     * @throws ValidationException
     */
    private function validated(array $input, array $customRaw, array $currentCustom): array
    {
        $isSelf = !empty($input['is_self']);
        $errors = [];
        $columns = [];
        foreach (self::PARENT_LABELS as $name => $label) {
            // Typed quotation marks are taken out, as in a plant's name (D166).
            $value = NameMarks::strip((string) ($input[$isSelf ? 'pod_parent' : $name] ?? ''));
            if ($isSelf && $name === 'pollen_parent') {
                // Any problem with the name is already reported for the pod parent.
                $columns += ['pollen_parent' => $value, 'pollen_parent_key' => ParentName::key($value)];
                continue;
            }
            if ($value === '') {
                $errors[$name] = "$label is required.";
            } elseif (mb_strlen($value) > ParentName::MAX_LENGTH) {
                $errors[$name] = "$label can be at most " . ParentName::MAX_LENGTH . ' characters.';
            }
            $columns[$name] = $value;
            $columns[$name . '_key'] = ParentName::key($value);
        }
        $columns['is_self'] = (int) $isSelf;
        $columns += RecordedGeneration::columnsFrom($input, !$isSelf, $errors);

        $custom = [];
        try {
            $custom = $this->fieldValues->readInput(RecordType::DirectionalCross, $customRaw, $currentCustom);
        } catch (ValidationException $error) {
            $errors += $error->errors();
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return [$columns, $custom];
    }

    /**
     * The changes to the two parent links that go with an edit, each link lost
     * being logged. Runs inside update()'s transaction.
     *
     * - A parent whose name now compares as a different name loses its link,
     *   because the link was made for the old name (D28).
     * - A self has no pollen parent, so its pollen link repeats the pod
     *   parent's. An ordinary cross made a self loses its own pollen link; a
     *   self made an ordinary cross starts with none.
     *
     * @param array<string, mixed> $columns from validated()
     * @return array<string, int|null> link column => new value, only the ones that change
     */
    private function parentLinkChanges(User $actor, DirectionalCross $cross, array $columns): array
    {
        $becomesSelf = $columns['is_self'] === 1;
        $logLoss = function (string $side, ?string $code, string $note) use ($actor, $cross): void {
            $this->changeLog->record($actor->id, 'unlink', self::ENTITY, $cross->id, $side . '_parent_plant', $code, null, $note);
        };

        $podLink = $cross->podParentPlantId;
        if ($podLink !== null && $columns['pod_parent_key'] !== ParentName::key($cross->podParent)) {
            $podLink = null;
            $logLoss('pod', $cross->podParentPlantCode(), 'parent name changed');
        }

        if ($becomesSelf) {
            $pollenLink = $podLink;
        } elseif ($cross->isSelf || $columns['pollen_parent_key'] !== ParentName::key($cross->pollenParent)) {
            $pollenLink = null;
        } else {
            $pollenLink = $cross->pollenParentPlantId;
        }
        // The pollen link of a self is only a copy of the pod parent's, so its going is nothing to log.
        if (!$cross->isSelf && $cross->pollenParentPlantId !== null && ($becomesSelf || $pollenLink === null)) {
            $logLoss('pollen', $cross->pollenParentPlantCode(), $becomesSelf ? self::NOW_A_SELF : 'parent name changed');
        }

        $changes = [];
        if ($podLink !== $cross->podParentPlantId) {
            $changes['pod_parent_plant_id'] = $podLink;
        }
        if ($pollenLink !== $cross->pollenParentPlantId) {
            $changes['pollen_parent_plant_id'] = $pollenLink;
        }

        return $changes;
    }

    /**
     * Log what an edit changed about the parents and the generation. A self has no pollen parent,
     * so the log shows none for it (not the pod parent's name the column repeats).
     *
     * @param array<string, mixed> $columns from validated()
     */
    private function logEdits(int $userId, DirectionalCross $cross, array $columns): void
    {
        $isSelf = $columns['is_self'] === 1;
        $edits = [
            'pod_parent'    => [$cross->podParent, $columns['pod_parent']],
            'pollen_parent' => [$cross->isSelf ? null : $cross->pollenParent, $isSelf ? null : $columns['pollen_parent']],
            'is_self'       => [$cross->isSelf ? 'yes' : 'no', $isSelf ? 'yes' : 'no'],
        ];
        foreach (RecordedGeneration::columnsOf($cross->generation) as $column => $value) {
            $edits[$column] = [
                RecordedGeneration::columnInWords($column, $value),
                RecordedGeneration::columnInWords($column, $columns[$column]),
            ];
        }
        foreach ($edits as $field => [$old, $new]) {
            if ($old !== $new) {
                $this->changeLog->record($userId, 'edit', self::ENTITY, $cross->id, $field, $old, $new);
            }
        }
    }

    /**
     * The pollen side of the values being saved, as shown: the name, or "Self".
     *
     * @param array<string, mixed> $columns from validated()
     */
    private static function pollenValue(array $columns): string
    {
        return $columns['is_self'] === 1 ? DirectionalCross::SELF_LABEL : $columns['pollen_parent'];
    }

    /**
     * Refuse a cross that is already recorded (see the class comment for what
     * makes two crosses the same).
     *
     * @param array<string, mixed> $columns          from validated()
     * @param int|null             $podParentPlantId the plant record the pod parent will be linked to once saved
     * @param int|null             $exceptId         the cross being edited, which may keep its own values
     * @throws DuplicateCrossException
     */
    private function guardAgainstDuplicate(array $columns, ?int $podParentPlantId, ?int $exceptId): void
    {
        $existing = $columns['is_self'] === 1
            ? $this->crosses->findSelf($columns['pod_parent_key'], $podParentPlantId)
            : $this->crosses->findByKeys($columns['pod_parent_key'], $columns['pollen_parent_key']);
        if ($existing !== null && $existing->id !== $exceptId) {
            throw new DuplicateCrossException($existing);
        }
    }

    private function existing(int $id): DirectionalCross
    {
        return $this->crosses->find($id) ?? throw HttpException::notFound('That cross does not exist.');
    }

}
