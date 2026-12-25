<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

/**
 * One other name of a plant (D227): the name without quotation marks, what
 * kind of name it is, and a short note when there is one. A plant has each
 * name once, so within a plant a name is known by its key().
 */
final class PlantOtherName
{
    public function __construct(
        public readonly string $name,
        public readonly OtherNameKind $kind,
        public readonly ?string $note = null
    ) {
    }

    /** @param array<string, mixed> $row a row of plant_other_names */
    public static function fromRow(array $row): self
    {
        return new self(
            (string) $row['name'],
            OtherNameKind::from((string) $row['kind']),
            $row['note'] === null ? null : (string) $row['note']
        );
    }

    /** The form names are compared in, the same as the plant's own name (PlantName::key()). */
    public function key(): string
    {
        return (string) PlantName::key($this->name);
    }

    /** What is said about the name: "label name" or "label name, sold by Bog Nursery". */
    public function about(): string
    {
        return $this->kind->shortLabel() . ($this->note === null ? '' : ', ' . $this->note);
    }
}
