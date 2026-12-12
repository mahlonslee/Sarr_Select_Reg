<?php

declare(strict_types=1);

namespace SarrSelectReg\Core;

/**
 * How much of one section of a page is shown: the first batch, and one batch
 * more each time "Show more" is followed.
 *
 * For a page with several long sections (a plant's photos, reports, holders),
 * where Pagination would not do: each section grows on its own, and the page
 * keeps one address. The number of batches a section shows is in the address
 * under the section's name (?photos=3), so a link can be shared and the Back
 * button works. No number means the first batch.
 *
 * A repository counts the rows the viewer may see, then fetches limit() of
 * them; templates/partials/show-more.php draws the link. A number past the
 * end is treated as "all of it", so an old link still works after the
 * section has shrunk.
 */
final class ShowMore
{
    /** How many batches are shown, from 1 to as many as the section holds. */
    public readonly int $batches;

    /**
     * @param string $name             the section's name: its value in the address and its id on the page (a-z and _ only)
     * @param int    $batch            how many rows one batch holds
     * @param int    $requestedBatches the number in the address (see batchesFrom())
     * @param int    $total            how many rows the section has for this viewer
     */
    public function __construct(
        public readonly string $name,
        public readonly int $batch,
        int $requestedBatches,
        public readonly int $total
    ) {
        if (preg_match('/\A[a-z_]+\z/', $name) !== 1 || $batch < 1 || $total < 0) {
            throw new \InvalidArgumentException('A section needs a plain name, a batch of at least one row and a total that is not negative.');
        }

        $this->batches = min(max(1, $requestedBatches), max(1, (int) ceil($total / $batch)));
    }

    /**
     * The number of batches in an address (?photos=3). Anything that is not a
     * plain number gives 1, the same reading as a page number.
     */
    public static function batchesFrom(string $text): int
    {
        return Pagination::pageFrom($text);
    }

    /** How many rows to fetch (SQL LIMIT). */
    public function limit(): int
    {
        return $this->batches * $this->batch;
    }

    /** How many rows the page shows. */
    public function shown(): int
    {
        return min($this->total, $this->limit());
    }

    public function hasMore(): bool
    {
        return $this->shown() < $this->total;
    }

    /** How many rows the next "Show more" adds: a full batch, or what is left. */
    public function nextSize(): int
    {
        return min($this->batch, $this->total - $this->shown());
    }

    /**
     * The address values that keep these sections as they are now, for the
     * links of the same page: a section still at its first batch needs none.
     *
     * @return array<string, int> section name => batches
     */
    public static function query(self ...$sections): array
    {
        $query = [];
        foreach ($sections as $section) {
            if ($section->batches > 1) {
                $query[$section->name] = $section->batches;
            }
        }

        return $query;
    }
}
