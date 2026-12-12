<?php

declare(strict_types=1);

namespace SarrSelectReg\Stages;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Plants\Stage;

/**
 * SQL for stage_requests (migrations 0026, 0028, 0029). Requests are added, read and
 * closed, never deleted; contains no rules.
 */
final class StageRequestRepository
{
    private const SELECT = 'SELECT r.*, p.name AS plant_name, p.created_by AS plant_created_by,
            asked.display_name AS requested_by_name, decided.display_name AS decided_by_name,
            first_approver.display_name AS first_approved_by_name
        FROM stage_requests r
        JOIN plants p ON p.id = r.plant_id
        JOIN users asked ON asked.id = r.requested_by
        LEFT JOIN users decided ON decided.id = r.decided_by
        LEFT JOIN users first_approver ON first_approver.id = r.first_approved_by';

    public function __construct(private readonly Database $db)
    {
    }

    public function find(int $id): ?StageRequest
    {
        $row = $this->db->fetchOne(self::SELECT . ' WHERE r.id = ?', [$id]);

        return $row === null ? null : StageRequest::fromRow($row);
    }

    /** The plant's open request of this kind; there is at most one (D82). */
    public function openForPlant(int $plantId, RequestKind $kind = RequestKind::Stage): ?StageRequest
    {
        $row = $this->db->fetchOne(
            self::SELECT . " WHERE r.plant_id = ? AND r.kind = ? AND r.status = 'open'",
            [$plantId, $kind->value]
        );

        return $row === null ? null : StageRequest::fromRow($row);
    }

    /**
     * Every open request of the plant, whatever its kind: none, one or two.
     *
     * @return list<StageRequest>
     */
    public function allOpenForPlant(int $plantId): array
    {
        $rows = $this->db->fetchAll(self::SELECT . " WHERE r.plant_id = ? AND r.status = 'open' ORDER BY r.id", [$plantId]);

        return array_map([StageRequest::class, 'fromRow'], $rows);
    }

    /**
     * Every request made for a plant, newest first.
     *
     * @return list<StageRequest>
     */
    public function forPlant(int $plantId): array
    {
        $rows = $this->db->fetchAll(self::SELECT . ' WHERE r.plant_id = ? ORDER BY r.id DESC', [$plantId]);

        return array_map([StageRequest::class, 'fromRow'], $rows);
    }

    /**
     * One page of the open requests, oldest first: the review queue.
     *
     * @param int $limit  how many to return
     * @param int $offset how many to skip first (see Core\Pagination::offset())
     * @return list<StageRequest>
     */
    public function open(int $limit, int $offset): array
    {
        $rows = $this->db->fetchAll(self::SELECT . " WHERE r.status = 'open' ORDER BY r.id LIMIT ? OFFSET ?", [$limit, $offset]);

        return array_map([StageRequest::class, 'fromRow'], $rows);
    }

    public function countOpen(): int
    {
        return (int) $this->db->fetchValue("SELECT COUNT(*) FROM stage_requests WHERE status = 'open'");
    }

    /**
     * Every open request a member made, oldest first.
     *
     * @return list<StageRequest>
     */
    public function openByRequester(int $userId): array
    {
        $rows = $this->db->fetchAll(self::SELECT . " WHERE r.requested_by = ? AND r.status = 'open' ORDER BY r.id", [$userId]);

        return array_map([StageRequest::class, 'fromRow'], $rows);
    }

    /**
     * One page of the requests a member made, open or not, newest first.
     *
     * @return list<StageRequest>
     */
    public function byRequester(int $userId, int $limit, int $offset): array
    {
        $rows = $this->db->fetchAll(
            self::SELECT . ' WHERE r.requested_by = ? ORDER BY r.id DESC LIMIT ? OFFSET ?',
            [$userId, $limit, $offset]
        );

        return array_map([StageRequest::class, 'fromRow'], $rows);
    }

    public function countByRequester(int $userId): int
    {
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM stage_requests WHERE requested_by = ?', [$userId]);
    }

    /**
     * The decline a new request for this stage must answer (D108, D122): the
     * plant's latest decided request for the stage, when that was a decline.
     *
     * Null when no request for the stage was ever decided, or when the latest
     * decision was an approval (the plant has been moved back down since).
     * Withdrawn and closed requests are not decisions and are passed over; a
     * suggestion about ICPS never counts. A plant has one open stage request
     * at a time, so the highest id is the latest decision.
     */
    public function lastDeclined(int $plantId, Stage $to): ?StageRequest
    {
        $row = $this->db->fetchOne(
            self::SELECT . " WHERE r.plant_id = ? AND r.kind = 'stage' AND r.to_stage = ?
                AND r.status IN ('approved', 'declined') ORDER BY r.id DESC LIMIT 1",
            [$plantId, $to->value]
        );
        if ($row === null) {
            return null;
        }
        $latest = StageRequest::fromRow($row);

        return $latest->status === RequestStatus::Declined ? $latest : null;
    }

    /**
     * Every open request that has this person's first approval and still
     * waits for its second (D86), oldest first.
     *
     * @return list<StageRequest>
     */
    public function openFirstApprovedBy(int $userId): array
    {
        $rows = $this->db->fetchAll(self::SELECT . " WHERE r.first_approved_by = ? AND r.status = 'open' ORDER BY r.id", [$userId]);

        return array_map([StageRequest::class, 'fromRow'], $rows);
    }

    /**
     * Add an open request.
     *
     * @param array<string, mixed> $evidence the evidence summary as it stands now
     */
    public function add(int $plantId, Stage $from, Stage $to, string $reason, ?string $changedSince, array $evidence, int $userId): int
    {
        return $this->db->insert('stage_requests', [
            'plant_id'       => $plantId,
            'from_stage'     => $from->value,
            'to_stage'       => $to->value,
            'reason'         => $reason,
            'changed_since'  => $changedSince,
            'evidence_asked' => json_encode($evidence, JSON_THROW_ON_ERROR),
            'requested_by'   => $userId,
            'created_at'     => Clock::now(),
        ]);
    }

    /**
     * Add an open suggestion about a plant's ICPS designation (D100).
     *
     * @param Stage                $from     the plant's stage now
     * @param string               $action   Plants\IcpsService::SET or CLEAR
     * @param array<string, mixed> $evidence the evidence summary as it stands now
     */
    public function addIcps(int $plantId, Stage $from, string $action, ?string $name, ?string $note, string $reason, array $evidence, int $userId): int
    {
        return $this->db->insert('stage_requests', [
            'plant_id'       => $plantId,
            'kind'           => RequestKind::Icps->value,
            'from_stage'     => $from->value,
            // The stage the plant has once the suggestion is approved (D102, D115).
            'to_stage'       => Stage::RegisteredCultivar->value,
            'icps_action'    => $action,
            'icps_name'      => $name,
            'icps_note'      => $note,
            'reason'         => $reason,
            'evidence_asked' => json_encode($evidence, JSON_THROW_ON_ERROR),
            'requested_by'   => $userId,
            'created_at'     => Clock::now(),
        ]);
    }

    /**
     * Close a request with a reviewer's decision, keeping the evidence
     * summary as it stood when they decided (D107).
     *
     * @param RequestStatus        $status   Approved or Declined
     * @param array<string, mixed> $evidence the evidence summary as it stands now
     */
    public function decide(int $id, RequestStatus $status, int $userId, string $note, array $evidence): void
    {
        $this->db->updateById('stage_requests', $id, [
            'status'           => $status->value,
            'decided_by'       => $userId,
            'decided_at'       => Clock::now(),
            'decision_note'    => $note,
            'evidence_decided' => json_encode($evidence, JSON_THROW_ON_ERROR),
        ]);
    }

    /** Keep the first of two approvals (D86). The request stays open. */
    public function approveFirst(int $id, int $userId, string $note): void
    {
        $this->db->updateById('stage_requests', $id, [
            'first_approved_by' => $userId,
            'first_approved_at' => Clock::now(),
            'first_note'        => $note,
        ]);
    }

    /** Empty the first approval: the Moderator who gave it took it back (D110). */
    public function clearFirstApproval(int $id): void
    {
        $this->db->updateById('stage_requests', $id, [
            'first_approved_by' => null,
            'first_approved_at' => null,
            'first_note'        => null,
        ]);
    }

    /** Close a request without a decision (withdrawn, or closed by the site); who and when are kept for every kind of closing. */
    public function close(int $id, RequestStatus $status, int $userId, ?string $note): void
    {
        $this->db->updateById('stage_requests', $id, [
            'status'        => $status->value,
            'decided_by'    => $userId,
            'decided_at'    => Clock::now(),
            'decision_note' => $note,
        ]);
    }
}
