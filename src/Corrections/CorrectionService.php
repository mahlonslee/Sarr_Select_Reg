<?php

declare(strict_types=1);

namespace SarrSelectReg\Corrections;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\Text;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Stages\RequestStatus;
use SarrSelectReg\Users\User;

/**
 * Suggested corrections: making, withdrawing and deciding them
 * (DECISIONS D161 point 14, D162; docs/SUGGEST_CORRECTION_PLAN.md).
 *
 * - A signed-in member who is not blocked suggests, on a Plant or one of the
 *   three cross levels they cannot edit themself (D162 (1a), (2a);
 *   CorrectionReader::canSuggest()).
 * - One field per suggestion, built-in or custom, or "Something else", with
 *   what it should say and why; no photos (D162 (3a); CorrectionFields). The
 *   field's value then is kept with it (D162 (9a)).
 * - Limits (D162 (8)): one open suggestion per member, record and field (also
 *   a unique index, migration 0045); at most 20 open per member and 10 new in
 *   any 24 hours; the value up to the field's own limit, the reason 10 to 1000
 *   characters, a note up to 500.
 * - The suggester may withdraw it while it is open (D162 (8)).
 * - The record's creator and the Moderators and Admins decide, whoever acts
 *   first (D162 (5a)). "Already corrected" accepts it without a change
 *   (acceptAlreadyDone()); "Make this change" goes through the record's own
 *   edit form (`?suggestion=<id>`), whose service ends it with markApplied()
 *   inside its own transaction when the form changed something, so the record
 *   and the suggestion change together or not at all (CorrectionToApply).
 *   A decline needs a note.
 * - A creator's decline is not the end (D162 (6a)): the suggestion stays open
 *   for Moderators, who may still accept it within 30 days; then the decline
 *   stands. A Moderator's or Admin's decline is final. A decline that has
 *   stood is written down (status declined, by the creator, dated when it
 *   stood) at the start of the next action of this class
 *   (settleLapsedDeclines()); until then the lists leave it out.
 * - A Moderator may close one as "not a correction" (spam, abuse), with a
 *   note; logged like every Moderator action (D63).
 * - The site closes open suggestions when a plant is removed or merged (D94)
 *   and when the suggester is blocked (CorrectionCloser).
 * - Nothing is deleted (D12). Every action is logged as kind
 *   'correction_suggestion': create, withdraw, creator_decline, accept,
 *   decline, close. A change made through the edit form also writes
 *   'correction_applied' on the record itself, naming the suggestion. The
 *   site sends no email (D93).
 *
 * What a page may show, and who may do what, is read from CorrectionReader,
 * which this class is given and asks again inside each transaction.
 */
final class CorrectionService
{
    private const ENTITY = 'correction_suggestion';

    public const REASON_MIN = 10;
    public const REASON_MAX = 1000;
    /** The longest decline note, closing note or note on accepting. */
    public const NOTE_MAX = 500;
    /** The most suggestions one member may have open at once. */
    public const OPEN_MAX = 20;
    /** The most suggestions one member may make in any 24 hours. */
    public const DAY_MAX = 10;
    /** The decision note of a suggestion accepted through the record's edit form. */
    public const APPLIED_NOTE = "Changed through the record's edit form.";

    public function __construct(
        private readonly Database $db,
        private readonly CorrectionRepository $suggestions,
        private readonly CorrectionFields $fields,
        private readonly CorrectionReader $reader,
        private readonly ChangeLog $changeLog
    ) {
    }

    /**
     * Suggest a correction to one field of a record.
     *
     * @throws ValidationException|HttpException
     */
    public function suggest(
        User $actor,
        CorrectionTarget $target,
        int $recordId,
        string $fieldKey,
        string $suggestedValue,
        string $reason
    ): CorrectionSuggestion {
        if ($actor->isBlocked) {
            throw HttpException::forbidden('A blocked account cannot suggest a correction.');
        }
        $suggestedValue = Text::manyLines($suggestedValue);
        $reason = Text::manyLines($reason);

        $id = $this->db->transaction(function () use ($actor, $target, $recordId, $fieldKey, $suggestedValue, $reason): int {
            $this->settleLapsedDeclines();
            $record = $this->fields->find($target, $recordId) ?? throw HttpException::notFound('That record does not exist.');
            if (!$this->reader->canSuggest($actor, $record)) {
                throw HttpException::forbidden($this->reader->canEditRecord($actor, $record)
                    ? 'You can edit this record yourself.'
                    : 'You cannot suggest a correction to this record.')
                    ->withBackLink($record->path(), $record->code());
            }
            $field = $this->fields->field($record, $fieldKey)
                ?? throw new ValidationException(['field_key' => 'Choose the field that is wrong.']);

            $this->checkLimits($actor, $record, $field['key']);
            $this->checkText($field, $suggestedValue, $reason);

            $id = $this->suggestions->add([
                'record_kind'     => $target->value,
                'record_id'       => $record->id,
                'field_key'       => $field['key'],
                'field_label'     => $field['label'],
                'value_then'      => $field['value'],
                'suggested_value' => $suggestedValue,
                'reason'          => $reason,
            ], $actor->id);
            $this->changeLog->record($actor->id, 'create', self::ENTITY, $id, $field['key'], $field['value'], $suggestedValue, $record->code());

            return $id;
        });

        return $this->existing($id);
    }

    /**
     * Take back an open suggestion. Only the suggester may. Sending the form
     * twice changes nothing the second time.
     *
     * @throws HttpException
     */
    public function withdraw(User $actor, int $id): CorrectionSuggestion
    {
        $this->db->transaction(function () use ($actor, $id): void {
            $this->settleLapsedDeclines();
            $suggestion = $this->existing($id);
            if ($suggestion->suggestedBy === $actor->id && $suggestion->status === RequestStatus::Withdrawn) {
                return;
            }
            if (!$this->reader->canWithdraw($actor, $suggestion)) {
                throw HttpException::forbidden('Only the member who made an open suggestion can withdraw it.')
                    ->withBackLink($suggestion->path(), 'the suggestion');
            }
            $this->end($actor, $suggestion, RequestStatus::Withdrawn, 'withdraw', null);
        });

        return $this->existing($id);
    }

    /**
     * The record's creator declines, with a note. The suggestion stays open
     * for the Moderators for 30 days (D162 (6a)).
     *
     * @throws ValidationException|HttpException
     */
    public function declineAsCreator(User $actor, int $id, string $note): CorrectionSuggestion
    {
        $note = self::requiredNote($note, 'Say why the suggestion is declined.');

        $this->db->transaction(function () use ($actor, $id, $note): void {
            $this->settleLapsedDeclines();
            $suggestion = $this->existing($id);
            $record = $this->recordOf($suggestion);
            if (!$this->reader->canDecideAsCreator($actor, $suggestion, $record)) {
                throw HttpException::forbidden('Only the member who added the record can decline this as its creator.')
                    ->withBackLink($suggestion->path(), 'the suggestion');
            }
            $this->suggestions->addCreatorDecline($suggestion->id, $actor->id, $note);
            $this->changeLog->record($actor->id, 'creator_decline', self::ENTITY, $suggestion->id, 'status', null, 'creator_declined', $note);
        });

        return $this->existing($id);
    }

    /**
     * A Moderator or Admin declines, with a note. Final (D162 (6a)).
     *
     * @throws ValidationException|HttpException
     */
    public function decline(User $actor, int $id, string $note): CorrectionSuggestion
    {
        $note = self::requiredNote($note, 'Say why the suggestion is declined.');

        $this->db->transaction(function () use ($actor, $id, $note): void {
            $this->settleLapsedDeclines();
            $suggestion = $this->existing($id);
            if (!$this->reader->canModerate($actor, $suggestion)) {
                throw HttpException::forbidden('Only a Moderator or Admin can decline this suggestion.')
                    ->withBackLink($suggestion->path(), 'the suggestion');
            }
            $this->end($actor, $suggestion, RequestStatus::Declined, 'decline', $note);
        });

        return $this->existing($id);
    }

    /**
     * "Already corrected": accept it without changing the record, by the
     * creator or a Moderator (D162 (5a)). The note may be left empty.
     *
     * @throws ValidationException|HttpException
     */
    public function acceptAlreadyDone(User $actor, int $id, string $note = ''): CorrectionSuggestion
    {
        $note = Text::manyLines($note);
        if (mb_strlen($note) > self::NOTE_MAX) {
            throw new ValidationException(['note' => 'The note can be at most ' . self::NOTE_MAX . ' characters.']);
        }

        $this->db->transaction(function () use ($actor, $id, $note): void {
            $this->settleLapsedDeclines();
            $suggestion = $this->existing($id);
            if (!$this->reader->canAccept($actor, $suggestion, $this->recordOf($suggestion))) {
                throw HttpException::forbidden('You cannot accept this suggestion.')
                    ->withBackLink($suggestion->path(), 'the suggestion');
            }
            $this->end($actor, $suggestion, RequestStatus::Approved, 'accept', $note === '' ? null : $note);
        });

        return $this->existing($id);
    }

    /**
     * A Moderator closes it as "not a correction" (spam, abuse), with a note
     * (D162 (8), D63).
     *
     * @throws ValidationException|HttpException
     */
    public function closeAsNotACorrection(User $actor, int $id, string $note): CorrectionSuggestion
    {
        $note = self::requiredNote($note, 'Say why this is not a correction.');

        $this->db->transaction(function () use ($actor, $id, $note): void {
            $this->settleLapsedDeclines();
            $suggestion = $this->existing($id);
            if (!$this->reader->canModerate($actor, $suggestion)) {
                throw HttpException::forbidden('Only a Moderator or Admin can close this suggestion.')
                    ->withBackLink($suggestion->path(), 'the suggestion');
            }
            $this->end($actor, $suggestion, RequestStatus::Closed, 'close', $note);
        });

        return $this->existing($id);
    }

    /**
     * For the record's edit form opened with `?suggestion=<id>`: what its
     * service's update() is given, to end the suggestion when it saves.
     */
    public function toApply(int $id): CorrectionToApply
    {
        return new CorrectionToApply($this, $id);
    }

    /**
     * The record's edit form saved a change for this suggestion: accept it
     * (D162 (5a)). Called by PlantService and the three cross services'
     * update(), inside their transaction, through CorrectionToApply; this
     * transaction joins theirs, so a refusal here undoes the record's change.
     * Logged twice: 'accept' on the suggestion, and 'correction_applied' on
     * the record, naming the suggestion.
     *
     * @throws HttpException for another record, an ended suggestion, or a person who may not decide it
     */
    public function markApplied(User $actor, int $id, CorrectionTarget $target, int $recordId): void
    {
        $this->db->transaction(function () use ($actor, $id, $target, $recordId): void {
            $this->settleLapsedDeclines();
            $suggestion = $this->existing($id);
            $this->reader->guardApplicable($actor, $suggestion, $target, $recordId);
            $this->end($actor, $suggestion, RequestStatus::Approved, 'accept', self::APPLIED_NOTE);
            $named = "Suggested correction {$suggestion->id} ({$suggestion->fieldLabel}), by {$suggestion->suggestedByName}";
            $this->changeLog->record($actor->id, 'correction_applied', $target->value, $recordId, $suggestion->fieldKey, null, null, $named);
        });
    }

    /** The member has opened "My suggestions": the menu's count starts again from now (D162 (7a)). */
    public function markSeen(User $user): void
    {
        $this->suggestions->markSeen($user->id);
    }

    /**
     * Write down every creator's decline that has stood for 30 days with no
     * Moderator acting (D162 (6a)): declined, by the creator, with their note,
     * dated when it stood. Each action of this class calls it first, inside
     * its transaction; it may also be called on its own.
     */
    public function settleLapsedDeclines(): void
    {
        foreach ($this->suggestions->lapsed() as $lapsed) {
            $stoodAt = (string) $lapsed->moderatorWindowEndsAt();
            $this->suggestions->end($lapsed->id, RequestStatus::Declined, (int) $lapsed->creatorDeclinedBy, $lapsed->creatorNote, $stoodAt);
            $this->changeLog->record(
                $lapsed->creatorDeclinedBy,
                'decline',
                self::ENTITY,
                $lapsed->id,
                'status',
                RequestStatus::Open->value,
                RequestStatus::Declined->value,
                "The record's creator declined it and no Moderator acted within "
                    . CorrectionSuggestion::MODERATOR_WINDOW_DAYS . ' days'
            );
        }
    }

    /**
     * The limits on making a suggestion (D162 (8)).
     *
     * @throws ValidationException
     */
    private function checkLimits(User $actor, CorrectionRecord $record, string $fieldKey): void
    {
        $same = $this->suggestions->openFor($actor->id, $record->target, $record->id, $fieldKey);
        if ($same !== null) {
            throw new ValidationException([
                'form' => "You already have an open suggestion about this field of {$record->code()} (suggestion {$same->id}). Withdraw it first to make a new one.",
            ]);
        }
        if ($this->suggestions->countOpenBy($actor->id) >= self::OPEN_MAX) {
            throw new ValidationException([
                'form' => 'You have ' . self::OPEN_MAX . ' suggestions waiting for an answer, the most at one time. Withdraw one, or wait until one is decided.',
            ]);
        }
        if ($this->suggestions->countMadeSince($actor->id, Clock::secondsAgo(86400)) >= self::DAY_MAX) {
            throw new ValidationException([
                'form' => 'You have made ' . self::DAY_MAX . ' suggestions in the last 24 hours, the most allowed. Please try again tomorrow.',
            ]);
        }
    }

    /**
     * The suggested value and the reason (D162 (8)).
     *
     * @param array{key: string, label: string, value: string, max: int} $field
     * @throws ValidationException
     */
    private function checkText(array $field, string $suggestedValue, string $reason): void
    {
        $errors = [];
        if ($suggestedValue === '') {
            $errors['suggested_value'] = $field['key'] === CorrectionFields::OTHER
                ? 'Say what is wrong and what it should be.'
                : "Say what the {$field['label']} should be.";
        } elseif (mb_strlen($suggestedValue) > $field['max']) {
            $errors['suggested_value'] = 'The suggestion can be at most ' . $field['max'] . ' characters.';
        } elseif ($field['key'] !== CorrectionFields::OTHER && $suggestedValue === $field['value']) {
            $errors['suggested_value'] = 'That is what the record says now.';
        }
        $length = mb_strlen($reason);
        if ($length < self::REASON_MIN || $length > self::REASON_MAX) {
            $errors['reason'] = 'Say why, in ' . self::REASON_MIN . ' to ' . self::REASON_MAX . ' characters.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
    }

    private function end(User $actor, CorrectionSuggestion $suggestion, RequestStatus $status, string $action, ?string $note): void
    {
        $this->suggestions->end($suggestion->id, $status, $actor->id, $note);
        $this->changeLog->record($actor->id, $action, self::ENTITY, $suggestion->id, 'status', RequestStatus::Open->value, $status->value, $note);
    }

    /** @throws HttpException 404 */
    private function existing(int $id): CorrectionSuggestion
    {
        return $this->suggestions->find($id) ?? throw HttpException::notFound('That suggestion does not exist.');
    }

    /**
     * The record a suggestion is about. Records are never deleted (D12), so
     * one that cannot be found is an error in the data.
     *
     * @throws HttpException 404
     */
    private function recordOf(CorrectionSuggestion $suggestion): CorrectionRecord
    {
        return $this->reader->recordOf($suggestion) ?? throw HttpException::notFound('The record of this suggestion does not exist.');
    }

    /**
     * A note that must be given, up to NOTE_MAX characters.
     *
     * @throws ValidationException
     */
    private static function requiredNote(string $note, string $missing): string
    {
        $note = Text::manyLines($note);
        if ($note === '') {
            throw new ValidationException(['note' => $missing]);
        }
        if (mb_strlen($note) > self::NOTE_MAX) {
            throw new ValidationException(['note' => 'The note can be at most ' . self::NOTE_MAX . ' characters.']);
        }

        return $note;
    }
}
