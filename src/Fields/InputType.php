<?php

declare(strict_types=1);

namespace SarrSelectReg\Fields;

/**
 * The kinds of input a custom field can be. Stored in field_definitions.input_type.
 */
enum InputType: string
{
    case ShortText = 'short_text';
    case LongText = 'long_text';
    case WholeNumber = 'whole_number';
    case Decimal = 'decimal';
    case YesNo = 'yes_no';
    case PartialDate = 'partial_date';
    case Dropdown = 'dropdown';
    case MultiSelect = 'multi_select';

    /** Most characters a text value may have. */
    public const SHORT_TEXT_MAX = 200;
    public const LONG_TEXT_MAX = 5000;

    public function label(): string
    {
        return match ($this) {
            self::ShortText   => 'Short text (one line)',
            self::LongText    => 'Long text (several lines)',
            self::WholeNumber => 'Whole number (e.g. a count)',
            self::Decimal     => 'Decimal number (e.g. 12.5)',
            self::YesNo       => 'Yes / No',
            self::PartialDate => 'Date (year only is fine; can be approximate)',
            self::Dropdown    => 'Dropdown: pick one from a list',
            self::MultiSelect => 'Tick boxes: pick any number from a list',
        };
    }

    /** True for input types whose choices come from an option list. */
    public function usesOptionList(): bool
    {
        return $this === self::Dropdown || $this === self::MultiSelect;
    }
}
