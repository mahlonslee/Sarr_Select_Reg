<?php

declare(strict_types=1);

namespace SarrSelectReg\Crosses;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Audit\ModeratorReason;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\RecordCode;
use SarrSelectReg\Core\Text;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Users\User;

/**
 * Reciprocal links between Directional Crosses (D16): A × B and B × A are
 * separate crosses, linked to each other when both are recorded.
 *
 * - The site links them itself when a cross is recorded or its parents are
 *   edited (linkMatchingReciprocal(), called inside DirectionalCrossService's
 *   own transaction). A self has no reciprocal (D98, D134).
 * - Moderators and Admins can link or unlink two crosses by hand, always
 *   with a reason (D63). A link made by hand survives parent-name edits.
 * - Each link and unlink is logged on both crosses, under the
 *   directional_cross entity (DirectionalCrossService::ENTITY).
 */
final class ReciprocalLinkService
{
    public function __construct(
        private readonly Database $db,
        private readonly DirectionalCrossRepository $crosses,
        private readonly ChangeLog $changeLog
    ) {
    }

    /**
     * Link two crosses as reciprocals by hand (Moderators and Admins only).
     * Neither cross may already be linked to a third one. It is a Moderator's
     * action on two records, so a reason is always asked for and logged (D63).
     *
     * @throws ValidationException|HttpException
     */
    public function linkReciprocal(User $actor, int $id, string $otherCode, string $reason = ''): void
    {
        self::requireModerator($actor);
        $reason = self::reciprocalReason($reason);

        // Both crosses are read and checked inside the transaction, so a link
        // made at the same moment by someone else cannot be overwritten.
        $this->db->transaction(function () use ($actor, $id, $otherCode, $reason): void {
            $cross = $this->existing($id);
            $otherId = RecordCode::parse(DirectionalCross::CODE_PREFIX, $otherCode);
            $other = $otherId === null ? null : $this->crosses->find($otherId);
            $error = match (true) {
                $otherId === null             => 'Type a cross ID, such as DC-000012.',
                $other === null               => 'There is no cross with the ID ' . trim($otherCode) . '.',
                $other->id === $cross->id     => 'A cross cannot be its own reciprocal.',
                $cross->isSelf                => 'A self-pollinated cross has no reciprocal.',
                $other->isSelf                => "{$other->code()} is a self-pollinated cross, which has no reciprocal.",
                $cross->reciprocalId !== null => "This cross is already linked to {$cross->reciprocalCode()}. Remove that link first.",
                $other->reciprocalId !== null => "{$other->code()} is already linked to {$other->reciprocalCode()}. Remove that link first.",
                default                       => null,
            };
            if ($error !== null) {
                throw new ValidationException(['reciprocal_code' => $error]);
            }

            $this->setReciprocalPair($actor->id, $cross->id, $other->id, 'linked by hand', true);
            $this->changeLog->record($actor->id, ModeratorReason::ACTION, DirectionalCrossService::ENTITY, $cross->id, null, null, null, $reason);
        });
    }

    /**
     * Remove a cross's reciprocal link, on both crosses (Moderators and Admins only).
     *
     * @return bool false when the cross had no link to remove
     * @throws ValidationException|HttpException
     */
    public function unlinkReciprocal(User $actor, int $id, string $reason = ''): bool
    {
        self::requireModerator($actor);
        $reason = self::reciprocalReason($reason);

        return $this->db->transaction(function () use ($actor, $id, $reason): bool {
            $cross = $this->existing($id);
            if ($cross->reciprocalId === null) {
                return false;
            }
            $this->removeReciprocalLink($actor->id, $cross->id, $cross->reciprocalId);
            $this->changeLog->record($actor->id, ModeratorReason::ACTION, DirectionalCrossService::ENTITY, $cross->id, null, null, null, $reason);

            return true;
        });
    }

    /**
     * The reason for linking or unlinking reciprocals by hand, tidied to one line.
     *
     * @throws ValidationException when it is missing or too long
     */
    private static function reciprocalReason(string $typed): string
    {
        $reason = Text::oneLine($typed);
        if ($reason === '') {
            throw new ValidationException(['reason' => 'Say why you are changing this link. The reason is kept in the change log.']);
        }
        if (mb_strlen($reason) > ModeratorReason::MAX) {
            throw new ValidationException(['reason' => 'The reason can be at most ' . ModeratorReason::MAX . ' characters.']);
        }

        return $reason;
    }

    /**
     * If B × A is recorded and not linked to anything yet, link it to this
     * A × B. A self has no reciprocal, and neither has an "A × A" typed by
     * hand (its reverse is itself).
     *
     * Runs inside the caller's transaction (DirectionalCrossService's create()
     * and update()).
     *
     * @param array<string, mixed> $columns from DirectionalCrossService's validated()
     */
    public function linkMatchingReciprocal(int $userId, int $id, array $columns): void
    {
        if ($columns['is_self'] === 1) {
            return;
        }
        $reverse = $this->crosses->findByKeys($columns['pollen_parent_key'], $columns['pod_parent_key']);
        if ($reverse !== null && $reverse->id !== $id && $reverse->reciprocalId === null) {
            $this->setReciprocalPair($userId, $id, $reverse->id, 'parents match');
        }
    }

    /** @param bool $byHand a Moderator made the link, so parent-name edits keep it (D16) */
    private function setReciprocalPair(int $userId, int $id, int $otherId, string $note, bool $byHand = false): void
    {
        $this->crosses->setReciprocal($id, $otherId, $byHand);
        $this->crosses->setReciprocal($otherId, $id, $byHand);
        $this->changeLog->record($userId, 'link', DirectionalCrossService::ENTITY, $id, 'reciprocal', null, RecordCode::format(DirectionalCross::CODE_PREFIX, $otherId), $note);
        $this->changeLog->record($userId, 'link', DirectionalCrossService::ENTITY, $otherId, 'reciprocal', null, RecordCode::format(DirectionalCross::CODE_PREFIX, $id), $note);
    }

    /**
     * Remove the link between a cross and its reciprocal, on both crosses,
     * logging each. Nothing happens when $reciprocalId is null. Runs inside
     * the caller's transaction.
     *
     * @param string|null $note why, for the change log, when the site removes the link itself
     */
    public function removeReciprocalLink(int $userId, int $id, ?int $reciprocalId, ?string $note = null): void
    {
        if ($reciprocalId === null) {
            return;
        }
        $this->crosses->setReciprocal($id, null);
        $this->crosses->setReciprocal($reciprocalId, null);
        $this->changeLog->record($userId, 'unlink', DirectionalCrossService::ENTITY, $id, 'reciprocal', RecordCode::format(DirectionalCross::CODE_PREFIX, $reciprocalId), null, $note);
        $this->changeLog->record($userId, 'unlink', DirectionalCrossService::ENTITY, $reciprocalId, 'reciprocal', RecordCode::format(DirectionalCross::CODE_PREFIX, $id), null, $note);
    }

    private function existing(int $id): DirectionalCross
    {
        return $this->crosses->find($id) ?? throw HttpException::notFound('That cross does not exist.');
    }

    private static function requireModerator(User $actor): void
    {
        if (!$actor->canModerate()) {
            throw HttpException::forbidden('Only Moderators and Admins can link or unlink reciprocal crosses.');
        }
    }
}
