<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Fields\OptionList;

/**
 * How a trait of the list "Plant traits" passes from parents to seedlings
 * (D163, item 9; IMPORT_PLAN.md section 9, questions 3 and 4).
 *
 * Every trait of that list carries one, set by an Admin under Admin > Dropdown
 * lists (OptionListService) and shown on a plant's Traits card with its
 * meaning. The values are what option_items.inheritance stores (and its CHECK
 * lists, 0046); a choice of any other list stores none.
 */
enum TraitInheritance: string
{
    case Recessive = 'recessive';
    case Dominant = 'dominant';
    case IncompletelyDominant = 'incompletely_dominant';

    /** The field's name in a form and in the change log. */
    public const FIELD = 'inheritance';

    /** The words shown in the Admin page, the Traits card and the change log. */
    public function label(): string
    {
        return match ($this) {
            self::Recessive            => 'Recessive',
            self::Dominant             => 'Dominant',
            self::IncompletelyDominant => 'Incompletely dominant',
        };
    }

    /** What the type means, in one line, for the Traits card. */
    public function meaning(): string
    {
        return match ($this) {
            self::Recessive            => 'the plant shows the trait only when it has it from both parents (Homozygous); a Heterozygous plant carries it without showing it.',
            self::Dominant             => 'the plant shows the trait when it has it from even one parent, so a Heterozygous plant shows it too.',
            self::IncompletelyDominant => 'a Heterozygous plant shows the trait in part; a Homozygous plant shows it fully.',
        };
    }

    /**
     * The type to store for a choice of $list, from what a form sent: the
     * chosen type's value for the trait list, null for any other list (which
     * keeps no type, whatever was sent).
     *
     * @throws ValidationException when the trait list's choice has no type, or an unknown one
     */
    public static function forList(OptionList $list, ?string $sent): ?string
    {
        if ($list->systemKey !== OptionList::TRAITS) {
            return null;
        }
        $type = self::tryFrom((string) $sent)
            ?? throw new ValidationException([self::FIELD => 'Choose how the trait is inherited: Recessive, Dominant or Incompletely dominant.']);

        return $type->value;
    }
}
