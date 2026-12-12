<?php

declare(strict_types=1);

namespace SarrSelectReg\Fields;

use SarrSelectReg\Core\PartialDate;

/**
 * Turns one custom field value from one shape into another, by input type:
 * from what a form submits to the normalised value (checking it), from the
 * normalised value to the database columns and back, and back to the form.
 *
 * The normalised shapes are listed in FieldValueService's class comment. This
 * class needs nothing from the database: the choices a dropdown may take are
 * given to fromForm() by the caller.
 */
final class FieldValueConverter
{
    /**
     * Check one submitted value. Returns the normalised value, or null when empty.
     *
     * @param list<OptionItem> $allowed choices this field may take
     * @throws \InvalidArgumentException with a message for the person
     */
    public static function fromForm(FieldDefinition $field, mixed $raw, array $allowed): mixed
    {
        $allowedIds = array_map(static fn (OptionItem $item): int => $item->id, $allowed);

        switch ($field->inputType) {
            case InputType::ShortText:
            case InputType::LongText:
                $text = is_string($raw) ? trim($raw) : '';
                $max = $field->inputType === InputType::ShortText ? InputType::SHORT_TEXT_MAX : InputType::LONG_TEXT_MAX;
                if (mb_strlen($text) > $max) {
                    throw new \InvalidArgumentException("{$field->label} can be at most $max characters.");
                }

                return $text === '' ? null : $text;

            case InputType::WholeNumber:
                $text = is_string($raw) ? trim($raw) : '';
                if ($text === '') {
                    return null;
                }
                if (!preg_match('/\A-?\d{1,12}\z/', $text)) {
                    throw new \InvalidArgumentException("{$field->label} must be a whole number.");
                }

                return (int) $text;

            case InputType::Decimal:
                $text = is_string($raw) ? str_replace(',', '.', trim($raw)) : '';
                if ($text === '') {
                    return null;
                }
                if (!preg_match('/\A-?\d{1,12}(\.\d{1,6})?\z/', $text)) {
                    throw new \InvalidArgumentException("{$field->label} must be a number, such as 12.5.");
                }

                return (float) $text;

            case InputType::YesNo:
                return match ($raw) {
                    'yes'   => true,
                    'no'    => false,
                    '', null => null,
                    default => throw new \InvalidArgumentException("Choose Yes or No for {$field->label}."),
                };

            case InputType::PartialDate:
                $parts = is_array($raw) ? $raw : [];
                // A hand-made request can send year[]=… and so on; each part must be plain text.
                foreach (['year', 'month', 'day'] as $part) {
                    if (isset($parts[$part]) && !is_string($parts[$part])) {
                        throw new \InvalidArgumentException("{$field->label}: enter the date as year, month and day.");
                    }
                }
                try {
                    return PartialDate::fromInput(
                        (string) ($parts['year'] ?? ''),
                        (string) ($parts['month'] ?? ''),
                        (string) ($parts['day'] ?? ''),
                        !empty($parts['approx'])
                    );
                } catch (\InvalidArgumentException $error) {
                    throw new \InvalidArgumentException($field->label . ': ' . $error->getMessage());
                }

            case InputType::Dropdown:
                $text = is_string($raw) ? trim($raw) : '';
                if ($text === '') {
                    return null;
                }
                if (!ctype_digit($text) || !in_array((int) $text, $allowedIds, true)) {
                    throw new \InvalidArgumentException("Choose one of the listed options for {$field->label}.");
                }

                return (int) $text;

            case InputType::MultiSelect:
                $chosen = [];
                foreach (is_array($raw) ? $raw : [] as $id) {
                    if (!is_string($id) || !ctype_digit($id) || !in_array((int) $id, $allowedIds, true)) {
                        throw new \InvalidArgumentException("Choose only listed options for {$field->label}.");
                    }
                    $chosen[] = (int) $id;
                }
                $chosen = array_values(array_unique($chosen));
                sort($chosen);

                return $chosen === [] ? null : $chosen;
        }
    }

    /**
     * One normalised value in the shape a form submits it (the opposite of fromForm()).
     *
     * @return string|array<string|int, string>
     */
    public static function toForm(FieldDefinition $field, mixed $value): string|array
    {
        return match ($field->inputType) {
            InputType::YesNo       => $value ? 'yes' : 'no',
            InputType::PartialDate => [
                'year'   => (string) $value->year,
                'month'  => (string) ($value->month ?? ''),
                'day'    => (string) ($value->day ?? ''),
                'approx' => $value->approximate ? '1' : '',
            ],
            InputType::MultiSelect => array_map('strval', $value),
            default                => (string) $value,
        };
    }

    /**
     * Database columns for one normalised value.
     *
     * @return array{value_text: ?string, value_number: int|float|null, value_option_id: ?int, value_approx: bool}
     */
    public static function toColumns(FieldDefinition $field, mixed $value): array
    {
        $columns = ['value_text' => null, 'value_number' => null, 'value_option_id' => null, 'value_approx' => false];

        switch ($field->inputType) {
            case InputType::WholeNumber:
            case InputType::Decimal:
                $columns['value_number'] = $value;
                break;
            case InputType::YesNo:
                $columns['value_text'] = $value ? 'yes' : 'no';
                break;
            case InputType::PartialDate:
                $columns['value_text'] = $value->toStored();
                $columns['value_approx'] = $value->approximate;
                break;
            case InputType::Dropdown:
                $columns['value_option_id'] = $value;
                break;
            case InputType::MultiSelect:
                break; // stored in field_value_options
            default:
                $columns['value_text'] = $value;
        }

        return $columns;
    }

    /**
     * The normalised value of one stored row (the opposite of toColumns()).
     *
     * @param array<string, mixed> $row from FieldValueRepository::forRecord()
     */
    public static function fromRow(FieldDefinition $field, array $row): mixed
    {
        return match ($field->inputType) {
            InputType::WholeNumber  => (int) $row['value_number'],
            InputType::Decimal      => (float) $row['value_number'],
            InputType::YesNo        => $row['value_text'] === 'yes',
            InputType::PartialDate  => PartialDate::fromStored((string) $row['value_text'], (bool) $row['value_approx']),
            InputType::Dropdown     => (int) $row['value_option_id'],
            InputType::MultiSelect  => $row['option_ids'],
            default                 => (string) $row['value_text'],
        };
    }

    /** True when two normalised values are the same. */
    public static function same(mixed $a, mixed $b): bool
    {
        if ($a instanceof PartialDate || $b instanceof PartialDate) {
            return $a instanceof PartialDate && $b instanceof PartialDate
                && $a->toStored() === $b->toStored() && $a->approximate === $b->approximate;
        }

        return $a === $b;
    }
}
