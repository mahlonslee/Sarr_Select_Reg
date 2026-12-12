<?php

declare(strict_types=1);

namespace SarrSelectReg\Growers;

use SarrSelectReg\Core\RecordCode;
use SarrSelectReg\Crosses\DirectionalCross;

/**
 * One record a member added, as a line of "Records added" on their page: its
 * kind, its public ID, a few words saying which record it is, and when it
 * was added.
 */
final class AddedRecord
{
    public function __construct(
        public readonly AddedKind $kind,
        public readonly int $id,
        /** A plant's name, or the parents of the cross ("pod × pollen"); null for a plant without a name. */
        public readonly ?string $description,
        /** When it was added, as stored (UTC). */
        public readonly string $createdAt
    ) {
    }

    /** @param array<string, mixed> $row a row from GrowerRepository::addedBy() */
    public static function fromRow(array $row): self
    {
        $kind = AddedKind::from((string) $row['kind']);

        return new self(
            $kind,
            (int) $row['id'],
            $kind === AddedKind::Plant ? self::textOrNull($row['plant_name']) : self::parents($row),
            (string) $row['created_at']
        );
    }

    /** The public ID, e.g. GO-000004. */
    public function code(): string
    {
        return RecordCode::format($this->kind->codePrefix(), $this->id);
    }

    /** The web address of the record's own page. */
    public function path(): string
    {
        return $this->kind->pathFolder() . $this->code();
    }

    /**
     * The parents of the row's Directional Cross, written as
     * DirectionalCross::title() writes them ("pod × pollen", "pod × Self").
     *
     * @param array<string, mixed> $row
     */
    private static function parents(array $row): ?string
    {
        if ($row['pod_parent'] === null) {
            return null;
        }

        return $row['pod_parent'] . ' × ' . ((bool) $row['is_self'] ? DirectionalCross::SELF_LABEL : $row['pollen_parent']);
    }

    private static function textOrNull(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }
}
