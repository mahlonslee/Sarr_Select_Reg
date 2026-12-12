<?php

declare(strict_types=1);

namespace SarrSelectReg\Audit;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\Database;

/**
 * Writes the audit trail: who changed what, and when (table change_log).
 *
 * Services call this for every change to an account or a shared record, so
 * any change can later be explained. Rows are never edited or deleted.
 * Reading the log is Audit\ChangeLogReader.
 */
final class ChangeLog
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * Record one change.
     *
     * @param int|null    $userId     who made the change (null = command-line tool)
     * @param string      $action     what kind of change: 'create', 'edit', 'role', 'block', ...
     * @param string      $entityType kind of record: 'user', 'plant', ...
     * @param int         $entityId   the record's id
     * @param string|null $field      the field changed, when one field changed
     * @param string|null $note       free text, e.g. the reason for a block
     */
    public function record(
        ?int $userId,
        string $action,
        string $entityType,
        int $entityId,
        ?string $field = null,
        ?string $oldValue = null,
        ?string $newValue = null,
        ?string $note = null
    ): void {
        $this->db->insert('change_log', [
            'user_id'     => $userId,
            'action'      => $action,
            'entity_type' => $entityType,
            'entity_id'   => $entityId,
            'field'       => $field,
            'old_value'   => $oldValue,
            'new_value'   => $newValue,
            'note'        => $note,
            'created_at'  => Clock::now(),
        ]);
    }
}
