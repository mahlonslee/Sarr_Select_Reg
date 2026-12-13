<?php

declare(strict_types=1);

namespace SarrSelectReg\Fields;

/**
 * One dropdown list, as read from option_lists.
 *
 * Most lists are made by an Admin for custom fields. A list with a system key
 * is one the site's own code reads (found by that key, whatever its name): it
 * cannot be deleted or retired, and its choices are retired, never deleted
 * (OptionListService).
 */
final class OptionList
{
    /** The system key of the species list, read by Plants\PlantMakeupRepository. */
    public const SPECIES = 'species';

    /**
     * The system key of the variety list, which depends on the species list
     * (each variety under one species), read by Plants\PlantMakeupRepository (D193).
     */
    public const VARIETIES = 'varieties';

    /** The system key of the trait list, read by Plants\PlantTraitRepository. */
    public const TRAITS = 'traits';

    /** The system key of the "Received as" list, read by Collections\ReceivedAs (D160, item 21). */
    public const RECEIVED_AS = 'received_as';

    /**
     * The system lists whose choices are stored by their key, not their id:
     * each choice an Admin adds to one is given a key (OptionListService).
     */
    public const KEYED_CHOICES = [self::RECEIVED_AS];

    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly ?string $description,
        public readonly ?int $parentListId,
        public readonly bool $isActive,
        public readonly ?string $systemKey = null
    ) {
    }

    /** True for a list the site itself uses. */
    public function isSystem(): bool
    {
        return $this->systemKey !== null;
    }

    /** What the site uses a system list for, as a sentence for its Admin page; null for an ordinary list. */
    public function systemUse(): ?string
    {
        return match ($this->systemKey) {
            self::SPECIES => 'these are the species of the Makeup group on a plant\'s form and of the Makeup card on its page.',
            self::VARIETIES => 'these are the varieties of each species, offered after the species on each share of a plant\'s makeup. A share keeps its variety when its label is changed.',
            self::TRAITS  => 'these are the traits of the Traits group on a plant\'s form, of the Traits card on its page and of the trait pills beside its name. A plant\'s form offers the traits of the species in its makeup; a trait with no species ticked applies to all.',
            self::RECEIVED_AS => 'these are the choices of "Received as" on a collection record and its later receipts. A record keeps the choice it has when its label is changed.',
            default       => null,
        };
    }

    /** @param array<string, mixed> $row a row from option_lists */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            (string) $row['name'],
            $row['description'] !== null ? (string) $row['description'] : null,
            $row['parent_list_id'] !== null ? (int) $row['parent_list_id'] : null,
            (bool) $row['is_active'],
            isset($row['system_key']) ? (string) $row['system_key'] : null
        );
    }
}
