<?php

declare(strict_types=1);

namespace SarrSelectReg\Collections;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\Database;

/**
 * SQL for the later receipts of a collection record (table copy_receipts).
 * Returns LaterReceipt objects; contains no rules.
 *
 * Receipts are listed by date, those with no date last, and in the order
 * they were added where the dates are the same. A date kept as a year alone
 * ('2025') sorts before the months of that year ('2025-03').
 */
final class LaterReceiptRepository
{
    /** A receipt with the name of the member it came from. */
    private const SELECT = 'SELECT r.*, fu.display_name AS from_user_name
        FROM copy_receipts r
        LEFT JOIN users fu ON fu.id = r.from_user_id';

    private const ORDER = ' ORDER BY (r.received_date IS NULL), r.received_date, r.id';

    public function __construct(private readonly Database $db)
    {
    }

    public function find(int $id): ?LaterReceipt
    {
        $row = $this->db->fetchOne(self::SELECT . ' WHERE r.id = ?', [$id]);

        return $row === null ? null : LaterReceipt::fromRow($row);
    }

    /** @return list<LaterReceipt> the later receipts of one collection record */
    public function forCopy(int $copyId): array
    {
        $rows = $this->db->fetchAll(self::SELECT . ' WHERE r.grower_copy_id = ?' . self::ORDER, [$copyId]);

        return array_map([LaterReceipt::class, 'fromRow'], $rows);
    }

    /**
     * The later receipts of several collection records at once, for the
     * table on a plant's page.
     *
     * @param list<int> $copyIds
     * @return array<int, list<LaterReceipt>> by collection record ID; a record with none is left out
     */
    public function forCopies(array $copyIds): array
    {
        if ($copyIds === []) {
            return [];
        }
        $placeholders = implode(', ', array_fill(0, count($copyIds), '?'));
        $rows = $this->db->fetchAll(self::SELECT . " WHERE r.grower_copy_id IN ($placeholders)" . self::ORDER, $copyIds);

        $byCopy = [];
        foreach ($rows as $row) {
            $receipt = LaterReceipt::fromRow($row);
            $byCopy[$receipt->growerCopyId][] = $receipt;
        }

        return $byCopy;
    }

    /** @param array<string, mixed> $columns */
    public function create(int $copyId, array $columns): int
    {
        return $this->db->insert('copy_receipts', ['grower_copy_id' => $copyId] + $columns + ['created_at' => Clock::now()]);
    }

    /** @param array<string, mixed> $changes column => new value */
    public function update(int $id, array $changes): void
    {
        $this->db->updateById('copy_receipts', $id, $changes + ['updated_at' => Clock::now()]);
    }

    /** Move every later receipt of one collection record to another (GrowerCopyMerger). */
    public function moveToCopy(int $fromCopyId, int $toCopyId): void
    {
        $this->db->run('UPDATE copy_receipts SET grower_copy_id = ? WHERE grower_copy_id = ?', [$toCopyId, $fromCopyId]);
    }

    public function delete(int $id): void
    {
        $this->db->run('DELETE FROM copy_receipts WHERE id = ?', [$id]);
    }
}
