<?php

declare(strict_types=1);

namespace SarrSelectReg\Corrections;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Stages\RequestStatus;

/**
 * SQL for correction_suggestions (migration 0045) and the one column of users
 * it adds (suggestions_seen_at). Suggestions are added, read and ended, never
 * deleted (D12); contains no rules.
 *
 * "Open now" leaves out a suggestion whose creator's decline has stood for 30
 * days (CorrectionSuggestion::hasLapsed()): it waits only for
 * CorrectionService to write the decline down, and no list should offer it.
 */
final class CorrectionRepository
{
    private const SELECT = 'SELECT c.*, asked.display_name AS suggested_by_name,
            creator.display_name AS creator_declined_by_name, decided.display_name AS decided_by_name
        FROM correction_suggestions c
        JOIN users asked ON asked.id = c.suggested_by
        LEFT JOIN users creator ON creator.id = c.creator_declined_by
        LEFT JOIN users decided ON decided.id = c.decided_by';

    /** Open, and not a creator's decline older than 30 days; takes the cut-off time as its parameter. */
    private const OPEN_NOW = "c.status = 'open' AND (c.creator_declined_at IS NULL OR c.creator_declined_at > ?)";

    /**
     * The suggestions about records a member added: takes their id four
     * times. A suggestion stores only the record's kind and id, so each kind
     * is looked up in its own table.
     */
    private const ON_RECORDS_OF = "((c.record_kind = 'plant' AND c.record_id IN (SELECT id FROM plants WHERE created_by = ?))
        OR (c.record_kind = 'directional_cross' AND c.record_id IN (SELECT id FROM directional_crosses WHERE created_by = ?))
        OR (c.record_kind = 'seed_cross' AND c.record_id IN (SELECT id FROM seed_crosses WHERE created_by = ?))
        OR (c.record_kind = 'growout' AND c.record_id IN (SELECT id FROM growouts WHERE created_by = ?)))";

    public function __construct(private readonly Database $db)
    {
    }

    public function find(int $id): ?CorrectionSuggestion
    {
        $row = $this->db->fetchOne(self::SELECT . ' WHERE c.id = ?', [$id]);

        return $row === null ? null : CorrectionSuggestion::fromRow($row);
    }

    /**
     * Add an open suggestion.
     *
     * @param array{record_kind: string, record_id: int, field_key: string, field_label: string,
     *              value_then: string, suggested_value: string, reason: string} $columns
     */
    public function add(array $columns, int $userId): int
    {
        return $this->db->insert('correction_suggestions', $columns + [
            'suggested_by' => $userId,
            'created_at'   => Clock::now(),
        ]);
    }

    /** The member's open suggestion about this record and field; there is at most one (D162 (8)). */
    public function openFor(int $userId, CorrectionTarget $target, int $recordId, string $fieldKey): ?CorrectionSuggestion
    {
        $row = $this->db->fetchOne(
            self::SELECT . " WHERE c.suggested_by = ? AND c.record_kind = ? AND c.record_id = ? AND c.field_key = ? AND c.status = 'open'",
            [$userId, $target->value, $recordId, $fieldKey]
        );

        return $row === null ? null : CorrectionSuggestion::fromRow($row);
    }

    /** How many suggestions the member has open now. */
    public function countOpenBy(int $userId): int
    {
        return (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM correction_suggestions c WHERE c.suggested_by = ? AND ' . self::OPEN_NOW,
            [$userId, self::cutoff()]
        );
    }

    /** How many suggestions the member has made since a time, whatever became of them. */
    public function countMadeSince(int $userId, string $since): int
    {
        return (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM correction_suggestions WHERE suggested_by = ? AND created_at >= ?',
            [$userId, $since]
        );
    }

    /**
     * Every suggestion about one record, newest first.
     *
     * @return list<CorrectionSuggestion>
     */
    public function forRecord(CorrectionTarget $target, int $recordId): array
    {
        return $this->list(
            ' WHERE c.record_kind = ? AND c.record_id = ? ORDER BY c.id DESC',
            [$target->value, $recordId]
        );
    }

    /** @return list<CorrectionSuggestion> the record's open suggestions, oldest first */
    public function openForRecord(CorrectionTarget $target, int $recordId): array
    {
        return $this->list(
            " WHERE c.record_kind = ? AND c.record_id = ? AND c.status = 'open' ORDER BY c.id",
            [$target->value, $recordId]
        );
    }

    /** @return list<CorrectionSuggestion> every suggestion the member made, newest first */
    public function bySuggester(int $userId): array
    {
        return $this->list(' WHERE c.suggested_by = ? ORDER BY c.id DESC', [$userId]);
    }

    /** @return list<CorrectionSuggestion> the member's open suggestions, oldest first */
    public function openBySuggester(int $userId): array
    {
        return $this->list(" WHERE c.suggested_by = ? AND c.status = 'open' ORDER BY c.id", [$userId]);
    }

    /** @return list<CorrectionSuggestion> every suggestion about records the member added, newest first */
    public function onRecordsOf(int $userId): array
    {
        return $this->list(' WHERE ' . self::ON_RECORDS_OF . ' ORDER BY c.id DESC', array_fill(0, 4, $userId));
    }

    /** How many suggestions about records the member added are open now. */
    public function countOpenOnRecordsOf(int $userId): int
    {
        return (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM correction_suggestions c WHERE ' . self::ON_RECORDS_OF . ' AND ' . self::OPEN_NOW,
            [...array_fill(0, 4, $userId), self::cutoff()]
        );
    }

    /**
     * One page of the suggestions open now, oldest first: the review queue (D162 (6a)).
     *
     * @return list<CorrectionSuggestion>
     */
    public function queue(int $limit, int $offset): array
    {
        return $this->list(
            ' WHERE ' . self::OPEN_NOW . ' ORDER BY c.created_at, c.id LIMIT ? OFFSET ?',
            [self::cutoff(), $limit, $offset]
        );
    }

    public function countOpen(): int
    {
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM correction_suggestions c WHERE ' . self::OPEN_NOW, [self::cutoff()]);
    }

    /**
     * @return list<CorrectionSuggestion> open suggestions whose creator's decline has stood for
     *                                    30 days, oldest first; CorrectionService ends them
     */
    public function lapsed(): array
    {
        return $this->list(
            " WHERE c.status = 'open' AND c.creator_declined_at <= ? ORDER BY c.id",
            [self::cutoff()]
        );
    }

    /** How many of the member's suggestions were ended since they last opened "My suggestions" (D162 (7a)). */
    public function countDecidedSinceSeen(int $userId): int
    {
        return (int) $this->db->fetchValue(
            "SELECT COUNT(*) FROM correction_suggestions c
              WHERE c.suggested_by = ? AND c.status <> 'open'
                AND c.decided_at > COALESCE((SELECT suggestions_seen_at FROM users WHERE id = ?), '')",
            [$userId, $userId]
        );
    }

    /** Remember that the member has just opened "My suggestions". */
    public function markSeen(int $userId): void
    {
        $this->db->run('UPDATE users SET suggestions_seen_at = ? WHERE id = ?', [Clock::now(), $userId]);
    }

    /** Keep the record creator's decline; the suggestion stays open (D162 (6a)). */
    public function addCreatorDecline(int $id, int $userId, string $note): void
    {
        $this->db->run(
            "UPDATE correction_suggestions SET creator_declined_by = ?, creator_declined_at = ?, creator_note = ?
              WHERE id = ? AND status = 'open' AND creator_declined_at IS NULL",
            [$userId, Clock::now(), $note, $id]
        );
    }

    /**
     * End an open suggestion with any status but open.
     *
     * @param string|null $at when it ended; now unless given (a decline that stood is dated when it stood)
     */
    public function end(int $id, RequestStatus $status, int $userId, ?string $note, ?string $at = null): void
    {
        $this->db->run(
            "UPDATE correction_suggestions SET status = ?, decided_by = ?, decided_at = ?, decision_note = ?
              WHERE id = ? AND status = 'open'",
            [$status->value, $userId, $at ?? Clock::now(), $note, $id]
        );
    }

    /**
     * @param list<mixed> $params
     * @return list<CorrectionSuggestion>
     */
    private function list(string $where, array $params): array
    {
        return array_map([CorrectionSuggestion::class, 'fromRow'], $this->db->fetchAll(self::SELECT . $where, $params));
    }

    /** Creator declines made at or before this time have stood for 30 days. */
    private static function cutoff(): string
    {
        return Clock::secondsAgo(CorrectionSuggestion::MODERATOR_WINDOW_DAYS * 86400);
    }
}
