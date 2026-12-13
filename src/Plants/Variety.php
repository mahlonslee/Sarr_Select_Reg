<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

/**
 * One variety of a species, such as Venosa of Purpurea: a choice of the
 * system list "Sarracenia varieties" (Fields\OptionList::VARIETIES), which
 * depends on the species list. It is recorded on a species share of a
 * plant's makeup (D193), so a hybrid can hold two varieties of one species.
 *
 * Shown plain in a dropdown ("Venosa") and with "var." inside a name
 * ("Purpurea var. Venosa"), as the owner wrote the list.
 */
final class Variety
{
    /**
     * The short name of a variety in the Plants list's short line, by its key,
     * where the owner gave one. A variety not here goes by the first letter of
     * its species and its own name (shortName()). The four Purpurea forms and
     * the two Rubra forms keep the short names they had as species (D160,
     * item 14).
     */
    public const SHORT_NAMES = [
        'purpurea_purpurea'    => 'P. Purpurea',
        'purpurea_venosa'      => 'P. Venosa',
        'purpurea_montana'     => 'P. Montana',
        'purpurea_rosea'       => 'P. Rosea',
        'rubra_jonesii'        => 'R. Jonesii',
        'rubra_alabamensis'    => 'R. Alabamensis',
        'minor_okefenokeensis' => 'M. Oke',
    ];

    /**
     * @param int         $id        the choice's id in option_items
     * @param int         $speciesId the species it belongs to (option_items.parent_item_id)
     * @param bool        $isActive  false once retired: kept on shares that have it, not offered to others
     * @param string|null $key       the choice's fixed key ('purpurea_venosa'); null for a variety an Admin added
     */
    public function __construct(
        public readonly int $id,
        public readonly int $speciesId,
        public readonly string $name,
        public readonly bool $isActive,
        public readonly ?string $key = null
    ) {
    }

    /** "var. Venosa", as it reads after its species. */
    public function inName(): string
    {
        return 'var. ' . $this->name;
    }

    /** "P. Venosa": SHORT_NAMES, else the species' first letter and the variety's name. */
    public function shortName(Species $species): string
    {
        return self::SHORT_NAMES[$this->key ?? ''] ?? mb_substr($species->name, 0, 1) . '. ' . $this->name;
    }
}
