<?php

declare(strict_types=1);

namespace SarrSelectReg\Corrections;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Crosses\DirectionalCross;
use SarrSelectReg\Crosses\DirectionalCrossService;
use SarrSelectReg\Crosses\Growout;
use SarrSelectReg\Crosses\GrowoutService;
use SarrSelectReg\Crosses\SeedCross;
use SarrSelectReg\Crosses\SeedCrossService;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\PlantService;
use SarrSelectReg\Users\User;

/**
 * What a page may show about suggested corrections, and the lists of them.
 * Reads only; CorrectionService asks the same questions inside its
 * transactions before it changes anything.
 *
 * - Who may suggest (DECISIONS D162 (1a)): a signed-in member who is not
 *   blocked, on a record they cannot edit themself. Who may edit is the
 *   record's own rule (PlantService::canEdit() and the three cross services'),
 *   asked here, never copied. A removed plant takes no suggestion.
 * - Who sees a suggestion (D162 (4a)): the suggester, the record's creator,
 *   Moderators and Admins; nobody else.
 * - Who decides (D162 (5a), (6a)): the record's creator and the Moderators and
 *   Admins, whoever acts first. A creator who is a Moderator decides as a
 *   Moderator. Once the creator has declined, only a Moderator or Admin may
 *   act, and only for 30 days; after that the decline stands
 *   (CorrectionSuggestion::hasLapsed()).
 * - The suggester may withdraw an open suggestion (D162 (8)); a Moderator may
 *   close one as "not a correction".
 */
final class CorrectionReader
{
    public function __construct(
        private readonly CorrectionRepository $suggestions,
        private readonly CorrectionFields $fields,
        private readonly PlantService $plants,
        private readonly DirectionalCrossService $crosses,
        private readonly SeedCrossService $seedCrosses,
        private readonly GrowoutService $growouts
    ) {
    }

    /** One suggestion by its number, or null. Whether this person may see it is canSee(). */
    public function find(int $id): ?CorrectionSuggestion
    {
        return $this->suggestions->find($id);
    }

    /** The record of a kind and id, or null when there is none. */
    public function record(CorrectionTarget $target, int $id): ?CorrectionRecord
    {
        return $this->fields->find($target, $id);
    }

    /** The record a suggestion is about; null if it no longer exists. */
    public function recordOf(CorrectionSuggestion $suggestion): ?CorrectionRecord
    {
        return $this->fields->find($suggestion->target, $suggestion->recordId);
    }

    /** May this person edit the record? The record's own rule. */
    public function canEditRecord(?User $user, CorrectionRecord $record): bool
    {
        $edited = $record->record;

        return match (true) {
            $edited instanceof Plant            => $this->plants->canEdit($user, $edited),
            $edited instanceof DirectionalCross => $this->crosses->canEdit($user, $edited),
            $edited instanceof SeedCross        => $this->seedCrosses->canEdit($user, $edited),
            $edited instanceof Growout          => $this->growouts->canEdit($user, $edited),
        };
    }

    /** May this person suggest a correction to the record (D162 (1a))? */
    public function canSuggest(?User $user, CorrectionRecord $record): bool
    {
        return $user !== null
            && !$user->isBlocked
            && !$record->isRemoved
            && !$this->canEditRecord($user, $record);
    }

    /** May this person see the suggestion (D162 (4a))? */
    public function canSee(?User $user, CorrectionSuggestion $suggestion, CorrectionRecord $record): bool
    {
        return $user !== null
            && ($user->id === $suggestion->suggestedBy || $user->id === $record->createdBy || $user->canModerate());
    }

    /** May this person see every suggestion about the record, not only their own? */
    public function seesAllFor(?User $user, CorrectionRecord $record): bool
    {
        return $user !== null && ($user->id === $record->createdBy || $user->canModerate());
    }

    /** May this person take the suggestion back? Only the suggester, while it is open. */
    public function canWithdraw(?User $user, CorrectionSuggestion $suggestion): bool
    {
        return $user !== null
            && $user->id === $suggestion->suggestedBy
            && $suggestion->isOpen()
            && !$suggestion->hasLapsed(Clock::now());
    }

    /**
     * May this person decide as the record's creator: accept or decline? A
     * creator who is a Moderator decides as one (canModerate()); a creator
     * has one say, so not after their own decline.
     */
    public function canDecideAsCreator(?User $user, CorrectionSuggestion $suggestion, CorrectionRecord $record): bool
    {
        return $user !== null
            && !$user->isBlocked
            && !$user->canModerate()
            && $user->id === $record->createdBy
            && $suggestion->isOpen()
            && !$suggestion->isCreatorDeclined();
    }

    /**
     * May this person decide as a Moderator or Admin: accept, decline or
     * close? While it is open, and within 30 days of a creator's decline.
     */
    public function canModerate(?User $user, CorrectionSuggestion $suggestion): bool
    {
        return $user !== null
            && !$user->isBlocked
            && $user->canModerate()
            && $suggestion->isOpen()
            && !$suggestion->hasLapsed(Clock::now());
    }

    /** May this person accept it, as the creator or as a Moderator? */
    public function canAccept(?User $user, CorrectionSuggestion $suggestion, CorrectionRecord $record): bool
    {
        return $this->canDecideAsCreator($user, $suggestion, $record) || $this->canModerate($user, $suggestion);
    }

    /**
     * The suggestion a record's edit form was opened for with
     * `?suggestion=<id>` ("Make this change"), or null when the address has
     * none. Refused as guardApplicable() says.
     *
     * @param string $raw the `suggestion` value of the address, '' when there is none
     * @throws HttpException
     */
    public function forEditForm(?User $user, string $raw, CorrectionTarget $target, int $recordId): ?CorrectionSuggestion
    {
        if ($raw === '') {
            return null;
        }
        $suggestion = ctype_digit($raw) ? $this->suggestions->find((int) $raw) : null;
        if ($suggestion === null) {
            throw HttpException::notFound('That suggestion does not exist.');
        }
        $this->guardApplicable($user, $suggestion, $target, $recordId);

        return $suggestion;
    }

    /**
     * Stop unless this person may make the suggested change to this record
     * now: the suggestion is about this record, still open, and theirs to
     * decide (canAccept()). One they may not see answers "not found", as on
     * its own page. Asked by the edit form and again by
     * CorrectionService::markApplied() inside the record's transaction.
     *
     * @throws HttpException
     */
    public function guardApplicable(?User $user, CorrectionSuggestion $suggestion, CorrectionTarget $target, int $recordId): void
    {
        $record = $this->recordOf($suggestion);
        if ($record === null || !$this->canSee($user, $suggestion, $record)) {
            throw HttpException::notFound('That suggestion does not exist.');
        }
        if ($suggestion->target !== $target || $suggestion->recordId !== $recordId) {
            throw HttpException::badRequest("Suggested correction {$suggestion->id} is about {$record->code()}, not this record.");
        }
        if (!$suggestion->isOpen() || $suggestion->hasLapsed(Clock::now())) {
            throw HttpException::forbidden("Suggested correction {$suggestion->id} is no longer open: see its page.")
                ->withBackLink($suggestion->path(), 'the suggestion');
        }
        if (!$this->canAccept($user, $suggestion, $record)) {
            throw HttpException::forbidden("You cannot decide suggested correction {$suggestion->id}.")
                ->withBackLink($suggestion->path(), 'the suggestion');
        }
    }

    /**
     * The fields the record offers, with their values now.
     *
     * @return list<array{key: string, label: string, value: string, max: int}>
     */
    public function fieldsOf(CorrectionRecord $record): array
    {
        return $this->fields->offered($record);
    }

    /** The field's value now as text; null when the record no longer offers the field. */
    public function valueNow(CorrectionSuggestion $suggestion, CorrectionRecord $record): ?string
    {
        return $this->fields->valueNow($record, $suggestion->fieldKey);
    }

    /**
     * The suggestions about a record this person may see: all of them for
     * the creator, Moderators and Admins, otherwise only their own. Newest first.
     *
     * @return list<CorrectionSuggestion>
     */
    public function forRecord(?User $user, CorrectionRecord $record): array
    {
        if ($user === null) {
            return [];
        }
        $all = $this->suggestions->forRecord($record->target, $record->id);
        if ($this->seesAllFor($user, $record)) {
            return $all;
        }

        return array_values(array_filter($all, static fn (CorrectionSuggestion $s): bool => $s->suggestedBy === $user->id));
    }

    /**
     * The open suggestions about a record that this person may see, newest
     * first, for the line "N suggested corrections" on the record's page
     * (partials/correction-link). A creator's decline older than 30 days is
     * no longer open (D162 (6a)).
     *
     * @return list<CorrectionSuggestion>
     */
    public function openForRecord(?User $user, CorrectionRecord $record): array
    {
        $now = Clock::now();

        return array_values(array_filter(
            $this->forRecord($user, $record),
            static fn (CorrectionSuggestion $s): bool => $s->isOpen() && !$s->hasLapsed($now)
        ));
    }

    /**
     * What the four record pages show about suggestions
     * (partials/correction-link): whether this person may suggest one, and
     * the open ones they may see. Nothing for a visitor, without a query.
     *
     * @return array{canSuggest: bool, open: list<CorrectionSuggestion>, seesAll: bool}
     */
    public function linkFor(?User $user, CorrectionTarget $target, int $id): array
    {
        $record = $user === null ? null : $this->fields->find($target, $id);
        if ($record === null) {
            return ['canSuggest' => false, 'open' => [], 'seesAll' => false];
        }

        return [
            'canSuggest' => $this->canSuggest($user, $record),
            'open'       => $this->openForRecord($user, $record),
            'seesAll'    => $this->seesAllFor($user, $record),
        ];
    }

    /** @return list<CorrectionSuggestion> "My suggestions": every one the member made, newest first */
    public function mine(User $user): array
    {
        return $this->suggestions->bySuggester($user->id);
    }

    /** @return list<CorrectionSuggestion> "For my records": suggestions about records the member added, newest first */
    public function forMyRecords(User $user): array
    {
        return $this->suggestions->onRecordsOf($user->id);
    }

    /**
     * One page of the review queue's section: the suggestions open now,
     * oldest first (D162 (6a)).
     *
     * @return list<CorrectionSuggestion>
     */
    public function queue(int $limit, int $offset): array
    {
        return $this->suggestions->queue($limit, $offset);
    }

    /** How many suggestions are open now, for the review queue and its count in the menu. */
    public function openCount(): int
    {
        return $this->suggestions->countOpen();
    }

    /** The menu's count for the member: their suggestions ended since they last opened "My suggestions" (D162 (7a)). */
    public function decidedSinceSeen(User $user): int
    {
        return $this->suggestions->countDecidedSinceSeen($user->id);
    }

    /** The count "N for my records": open suggestions about records the member added (D162 (7a)). */
    public function openForMyRecords(User $user): int
    {
        return $this->suggestions->countOpenOnRecordsOf($user->id);
    }
}
