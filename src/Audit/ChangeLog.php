<?php

declare(strict_types=1);

namespace SarrSelectReg\Audit;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\Database;

/**
 * Writes the audit trail: who changed what, and when (table change_log).
 *
 * Services call this for every change to an account or a shared record, so
 * any change can later be explained. Rows are never deleted, and edited in
 * one case only: forgetAccountDetails(), when an account's personal details
 * are deleted (D186). Reading the log is Audit\ChangeLogReader.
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

    /** The fields of an account whose values are personal details, which forgetAccountDetails() empties. */
    public const ACCOUNT_DETAIL_FIELDS = ['display_name', 'email', 'location', 'growing_zone'];

    /**
     * Empty the old and new values the log holds of one account's personal
     * details (its earlier names, email addresses, where it grows and its
     * zone), when the site deletes them from the account itself (D186).
     * Without this, "your email address is deleted" would not be true.
     *
     * This is the one edit of a change-log row. The rows stay, with who,
     * what, which field and when: only the values go.
     */
    public function forgetAccountDetails(int $userId): void
    {
        $fields = implode(', ', array_fill(0, count(self::ACCOUNT_DETAIL_FIELDS), '?'));
        $this->db->run(
            "UPDATE change_log SET old_value = NULL, new_value = NULL
              WHERE entity_type = 'user' AND entity_id = ? AND field IN ($fields)",
            array_merge([$userId], self::ACCOUNT_DETAIL_FIELDS)
        );
    }
}
