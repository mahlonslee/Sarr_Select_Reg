<?php

declare(strict_types=1);

namespace SarrSelectReg\GrowerSheets;

use SarrSelectReg\Collections\CopyReceipt;
use SarrSelectReg\Core\PartialDate;
use SarrSelectReg\Import\SheetMakeup;
use SarrSelectReg\Plants\Generation;
use SarrSelectReg\Plants\HybridClass;
use SarrSelectReg\Plants\TraitState;

/**
 * Reads one cell the way growers write such things. Every method gives null
 * for a cell it is not sure of; nothing is guessed. RowReader then keeps the
 * cell's words in the note and says so.
 */
final class CellReader
{
    private const MONTHS = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6,
        'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12];

    private const CLASS_WORDS = [
        'pure' => HybridClass::PureSpecies, 'species' => HybridClass::PureSpecies,
        'sh' => HybridClass::SimpleHybrid, 'simple hybrid' => HybridClass::SimpleHybrid, 'simple' => HybridClass::SimpleHybrid,
        'ch' => HybridClass::ComplexHybrid, 'complex' => HybridClass::ComplexHybrid,
    ];

    /**
     * What a trait cell may say. Not here: 1, which one grower writes for
     * "yes" and another for one copy of the gene; and "yes" itself, which
     * does not say how many copies.
     */
    private const TRAIT_WORDS = [
        'homozygous' => TraitState::Shows, 'homo' => TraitState::Shows, '200%' => TraitState::Shows, '2' => TraitState::Shows,
        'heterozygous' => TraitState::Carrier, 'het' => TraitState::Carrier, 'het.' => TraitState::Carrier, '100%' => TraitState::Carrier, '100% het' => TraitState::Carrier,
        '66%' => TraitState::Possible66, '66% het' => TraitState::Possible66, '0.66' => TraitState::Possible66,
        '50%' => TraitState::Possible50, '50% het' => TraitState::Possible50, '0.5' => TraitState::Possible50,
        '25%' => TraitState::Possible25, '25% het' => TraitState::Possible25, '0.25' => TraitState::Possible25,
        'no' => TraitState::NotPresent, 'none' => TraitState::NotPresent, '0' => TraitState::NotPresent, '0%' => TraitState::NotPresent,
        '?' => TraitState::Unsure, 'unsure' => TraitState::Unsure,
    ];

    private const DAY_MONTH_YEAR = '/\A(\d{1,2})([\/.\-])(\d{1,2})\2(\d{4}|\d{2})\z/';

    /**
     * A date: "2024", "2024-04", "2024-04-05", "4/5/2024", "4/5/24", "4/2024",
     * "Apr 2024", "Apr 5, 2024", "5 April 2024", each with "c." or "about" before it.
     *
     * @param bool $dayFirst how "4/5/2024" is read when it could be either; with points ("4.5.2024") the day is always first
     */
    public static function date(string $text, bool $dayFirst): ?PartialDate
    {
        $approximate = false;
        $text = (string) preg_replace('/\A(?:c\.|ca\.?|circa|about|approx\.?|~)\s*/i', '', trim($text), 1, $prefixes);
        if ($prefixes === 1) {
            $approximate = true;
        }
        // A date and time, as some programs write a date.
        $text = (string) preg_replace('/\A(\d{4}-\d{2}-\d{2})[ T]\d{2}:\d{2}(?::\d{2})?\z/', '$1', $text);

        [$year, $month, $day] = self::dateParts($text, $dayFirst);
        if ($year === '') {
            return null;
        }
        try {
            return PartialDate::fromInput($year, $month, $day, $approximate);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    /**
     * Do these date cells show that the day comes first? True when one has a
     * first number above 12, as in "25/4/2024".
     *
     * @param list<string> $cells
     */
    public static function showsDayFirst(array $cells): bool
    {
        foreach ($cells as $cell) {
            if (preg_match(self::DAY_MONTH_YEAR, $cell, $parts) === 1 && (int) $parts[1] > 12) {
                return true;
            }
        }

        return false;
    }

    /** "Pure", "SH", "Complex hybrid", or the site's own words for a class. */
    public static function hybridClass(string $text): ?HybridClass
    {
        $words = self::words($text);
        foreach (HybridClass::cases() as $class) {
            if ($words === self::words($class->label())) {
                return $class;
            }
        }

        return self::CLASS_WORDS[$words] ?? null;
    }

    /**
     * "F1", "f 2", "BC1", "Backcross 2", or the site's own words for a
     * generation (D230). A later one than the site tells apart ("F6", "BC4") is
     * "F4 or later" or "Backcross 3 or later". A backcross without its number
     * is not guessed to be the first.
     */
    public static function generation(string $text): ?Generation
    {
        $words = self::words($text);
        foreach (Generation::cases() as $generation) {
            if (in_array($words, [self::words($generation->label()), self::words($generation->shortLabel())], true)) {
                return $generation;
            }
        }
        if (preg_match('/\A(f|bc|backcross) ?([1-9])\z/', $words, $parts) !== 1) {
            return null;
        }
        $number = (int) $parts[2];

        return $parts[1] === 'f'
            ? Generation::tryFrom('f' . $number) ?? Generation::F4OrLater
            : Generation::tryFrom('bc' . $number) ?? Generation::Backcross3OrLater;
    }

    /**
     * A species share in percent. "50%" and "50" are 50; a number up to 1
     * without a percent sign is a part of the whole, so "0.5" is 50 and "1" is 100.
     */
    public static function share(string $text): ?float
    {
        $number = str_replace(',', '.', rtrim($text, "% \t"));
        if (preg_match('/\A\d+(?:\.\d+)?(?:E-\d+)?\z/i', $number) !== 1) {
            return null;
        }
        $isPart = !str_contains($text, '%') && (float) $number <= 1;
        $percent = round((float) $number * ($isPart ? 100 : 1), 2);

        return $percent <= 100 ? $percent : null;
    }

    /** A trait's state, in the site's own words or a grower's usual ones (TRAIT_WORDS). */
    public static function traitState(string $text): ?TraitState
    {
        $words = self::words(SheetMakeup::number($text));
        foreach (TraitState::cases() as $state) {
            if ($words === self::words($state->label())) {
                return $state;
            }
        }

        return self::TRAIT_WORDS[$words] ?? null;
    }

    /** A whole number the collection record accepts. */
    public static function number(string $text): ?int
    {
        $isNumber = preg_match('/\A\d{1,4}(?:\.0+)?\z/', $text) === 1;

        return $isNumber && (int) $text >= 1 && (int) $text <= CopyReceipt::NUMBER_MAX ? (int) $text : null;
    }

    /**
     * One of the "Received as" choices, by its words; a plural is the same ("Divisions").
     *
     * @param array<string, string> $choices key => label (Collections\ReceivedAs::choices())
     * @return string|null the choice's key
     */
    public static function receivedAs(string $text, array $choices): ?string
    {
        $singular = static fn (string $words): string => rtrim(self::words($words), 's');
        foreach ($choices as $key => $label) {
            if (in_array($singular($text), [$singular($label), $singular($key)], true)) {
                return $key;
            }
        }

        return $text === '?' && isset($choices['unsure']) ? 'unsure' : null;
    }

    /** @return array{0: string, 1: string, 2: string} year, month and day; '' for a part not given, three times '' when it is no date */
    private static function dateParts(string $text, bool $dayFirst): array
    {
        if (preg_match('/\A(\d{4})(?:[\/.\-](\d{1,2})(?:[\/.\-](\d{1,2}))?)?\z/', $text, $parts) === 1) {
            return [$parts[1], $parts[2] ?? '', $parts[3] ?? ''];
        }
        if (preg_match('/\A(\d{1,2})[\/.\-](\d{4})\z/', $text, $parts) === 1) {
            return [$parts[2], $parts[1], ''];
        }
        if (preg_match(self::DAY_MONTH_YEAR, $text, $parts) === 1) {
            [, $first, $sign, $second, $year] = $parts;
            $isDayFirst = (int) $first > 12 || ((int) $second <= 12 && ($dayFirst || $sign === '.'));

            return [self::fullYear($year), $isDayFirst ? $second : $first, $isDayFirst ? $first : $second];
        }
        // "5 April 2024", "5-Apr-24", then "April 5, 2024" and "April 2024".
        if (preg_match('/\A(\d{1,2})[ \-]([a-z]{3,9})\.?,?[ \-](\d{4}|\d{2})\z/i', $text, $parts) === 1) {
            return self::withMonth(self::fullYear($parts[3]), $parts[2], $parts[1]);
        }
        if (preg_match('/\A([a-z]{3,9})\.?(?: (\d{1,2})(?:st|nd|rd|th)?)?,? (\d{4})\z/i', $text, $parts) === 1) {
            return self::withMonth($parts[3], $parts[1], $parts[2]);
        }

        return ['', '', ''];
    }

    /** @return array{0: string, 1: string, 2: string} */
    private static function withMonth(string $year, string $monthName, string $day): array
    {
        $name = strtolower($monthName);
        $month = self::MONTHS[substr($name, 0, 3)] ?? null;
        $isMonth = $month !== null && (strlen($name) === 3 || $name === 'sept'
            || $name === strtolower(date('F', (int) mktime(0, 0, 0, $month, 1))));

        return $isMonth ? [$year, (string) $month, $day] : ['', '', ''];
    }

    /** "24" is 2024 and "98" is 1998: two digits are never more than a year ahead. */
    private static function fullYear(string $year): string
    {
        if (strlen($year) === 4) {
            return $year;
        }

        return (string) ((int) $year + (2000 + (int) $year <= (int) gmdate('Y') + 1 ? 2000 : 1900));
    }

    private static function words(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', mb_strtolower($text)));
    }
}
