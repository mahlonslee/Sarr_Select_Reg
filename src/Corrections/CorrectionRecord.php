<?php

declare(strict_types=1);

namespace SarrSelectReg\Corrections;

use SarrSelectReg\Crosses\DirectionalCross;
use SarrSelectReg\Crosses\Growout;
use SarrSelectReg\Crosses\SeedCross;
use SarrSelectReg\Plants\Plant;

/**
 * The record a suggestion is about, read by CorrectionFields::find(): what
 * the rules need to know of it whatever its kind (who added it, whether it
 * was removed), and the record itself for its edit rule and its values.
 */
final class CorrectionRecord
{
    public function __construct(
        public readonly CorrectionTarget $target,
        public readonly int $id,
        /** The member who added the record: its "creator" in D161 point 14. */
        public readonly int $createdBy,
        /** Only a plant can be removed or merged (D94); a removed record takes no suggestion. */
        public readonly bool $isRemoved,
        public readonly Plant|DirectionalCross|SeedCross|Growout $record
    ) {
    }

    /** The record's public ID: 'SARR-000017'. */
    public function code(): string
    {
        return $this->target->codeOf($this->id);
    }

    public function path(): string
    {
        return $this->target->pathOf($this->id);
    }

    /** The record's kind, ID and, for a plant that was not removed, its name: 'Plant SARR-000017 · Big Red'. */
    public function label(): string
    {
        $name = $this->record instanceof Plant && !$this->isRemoved ? $this->record->name : null;

        return $this->target->label() . ' ' . $this->code() . ($name !== null && $name !== '' ? ' · ' . $name : '');
    }

    /**
     * Who last changed the record and when, if that was after $since (UTC);
     * null when it has not changed since. For "Changed since by <name>" on a
     * suggestion's page (D162 (9a)).
     *
     * @return array{name: string, at: string}|null
     */
    public function changedAfter(string $since): ?array
    {
        $at = $this->record->updatedAt;
        if ($at === null || $at <= $since) {
            return null;
        }

        return ['name' => (string) $this->record->updatedByName, 'at' => $at];
    }
}
