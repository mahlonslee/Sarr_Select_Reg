<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

/**
 * One trait that can be recorded on a plant, such as "Lidless": a choice of
 * the system list "Plant traits" (Fields\OptionList::TRAITS), which an Admin
 * keeps under Admin > Dropdown lists.
 *
 * ("Trait" alone is a word PHP keeps for itself, so the class is PlantTrait.)
 */
final class PlantTrait
{
    /**
     * @param int  $id       the choice's id in option_items
     * @param bool                  $isActive    false once retired: kept on plants that have it, not offered to others
     * @param TraitInheritance|null $inheritance how it is inherited, as an Admin set it (null only on a database without 0046's values)
     */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly bool $isActive,
        public readonly ?TraitInheritance $inheritance = null
    ) {
    }
}
