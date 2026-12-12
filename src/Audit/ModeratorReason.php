<?php

declare(strict_types=1);

namespace SarrSelectReg\Audit;

use SarrSelectReg\Core\Text;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Users\User;

/**
 * The reason a Moderator or Admin gives when changing a record that belongs
 * to someone else (DECISIONS D57, D61). The person a record belongs to (who
 * added it; for a grower copy, its holder) needs no reason for their own
 * changes.
 *
 * A service reads the reason with read(), checks the rest of the form inside
 * check() so every problem is shown at once, and, when something did change,
 * writes the reason to the change log with log().
 */
final class ModeratorReason
{
    public const MAX = 200;

    /** The change log action that carries the reason in its note. */
    public const ACTION = 'moderator_edit';

    /** True when this person must give a reason: anyone but the record's own member. */
    public static function isNeeded(?User $actor, ?int $ownerId): bool
    {
        return $actor !== null && $ownerId !== null && $actor->id !== $ownerId;
    }

    /**
     * The reason as typed, tidied to one line, or null for the record's own
     * member, who needs none.
     *
     * @param mixed                 $typed  the submitted "reason" box
     * @param array<string, string> $errors filled with a 'reason' message when it is missing or too long
     */
    public static function read(User $actor, int $ownerId, mixed $typed, array &$errors): ?string
    {
        if (!self::isNeeded($actor, $ownerId)) {
            return null;
        }

        $reason = is_string($typed) ? Text::oneLine($typed) : '';
        if ($reason === '') {
            $errors['reason'] = 'Say why you are changing this. The reason is kept in the change log.';
        } elseif (mb_strlen($reason) > self::MAX) {
            $errors['reason'] = 'The reason can be at most ' . self::MAX . ' characters.';
        }

        return $reason;
    }

    /**
     * Run the rest of a form's checks and add the reason's problem to theirs,
     * so the form shows every problem at once.
     *
     * @template T
     * @param array<string, string> $reasonErrors as filled by read()
     * @param callable(): T         $validate     throws ValidationException on a problem
     * @return T
     * @throws ValidationException
     */
    public static function check(array $reasonErrors, callable $validate): mixed
    {
        try {
            $result = $validate();
        } catch (ValidationException $error) {
            throw new ValidationException($error->errors() + $reasonErrors);
        }
        if ($reasonErrors !== []) {
            throw new ValidationException($reasonErrors);
        }

        return $result;
    }

    /** Write the reason to the change log. Does nothing for the record's own member (null). */
    public static function log(ChangeLog $changeLog, User $actor, string $entityType, int $entityId, ?string $reason): void
    {
        if ($reason !== null) {
            $changeLog->record($actor->id, self::ACTION, $entityType, $entityId, null, null, null, $reason);
        }
    }
}
