<?php

declare(strict_types=1);

namespace SarrSelectReg\Import;

/**
 * What happened to one plant of the sheet (or to refused rows) in a run of
 * the import, for the report: one line each.
 */
final class ImportOutcome
{
    /** Made in the database. */
    public const IMPORTED = 'IMPORTED';
    /** A dry run: would be made. */
    public const PLANNED = 'PLANNED';
    /** Left alone: the import ledger has it already. */
    public const SKIPPED = 'SKIPPED';
    /** The mapping had no rule for a value, or rows of one name disagree: nothing guessed, nothing made. */
    public const REFUSED = 'REFUSED';
    /** The site's own rules refused a value: nothing made. */
    public const FAILED = 'FAILED';

    /**
     * @param list<int> $rowNumbers the sheet rows this line is about
     */
    public function __construct(
        public readonly string $status,
        public readonly array $rowNumbers,
        public readonly ?PlannedPlant $plant,
        public readonly string $detail
    ) {
    }

    public static function refused(RowRefused $refusal): self
    {
        return new self(self::REFUSED, $refusal->rowNumbers(), null, $refusal->getMessage());
    }

    /** True for a line that makes the run fail (exit code 1). */
    public function isProblem(): bool
    {
        return $this->status === self::REFUSED || $this->status === self::FAILED;
    }
}
