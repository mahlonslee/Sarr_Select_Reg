<?php

declare(strict_types=1);

namespace SarrSelectReg\GrowerSheets;

/**
 * What is to be done with a row: made as a new plant, left out, or added to
 * the member's collection as a plant the site has already. The form sends it,
 * and the draft keeps it, as text: "new", "skip" or "plant:123".
 */
final class RowChoice
{
    private const NEW = 'new';
    private const SKIP = 'skip';
    private const PLANT = 'plant:';

    private function __construct(public readonly string $value)
    {
    }

    public static function newPlant(): self
    {
        return new self(self::NEW);
    }

    public static function leaveOut(): self
    {
        return new self(self::SKIP);
    }

    public static function existing(int $plantId): self
    {
        return new self(self::PLANT . $plantId);
    }

    /** The choice a text stands for, or null when it is none. */
    public static function tryFrom(string $value): ?self
    {
        return preg_match('/\A(?:new|skip|plant:[1-9]\d{0,9})\z/', $value) === 1 ? new self($value) : null;
    }

    public function isNewPlant(): bool
    {
        return $this->value === self::NEW;
    }

    public function isLeftOut(): bool
    {
        return $this->value === self::SKIP;
    }

    /** The plant to add to the collection, or null for the other two choices. */
    public function existingPlantId(): ?int
    {
        return str_starts_with($this->value, self::PLANT) ? (int) substr($this->value, strlen(self::PLANT)) : null;
    }
}
