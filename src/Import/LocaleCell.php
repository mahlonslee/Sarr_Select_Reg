<?php

declare(strict_types=1);

namespace SarrSelectReg\Import;

/**
 * Where a cell of the column "Locale or Genetics" goes (IMPORT_PLAN.md
 * section 4a, approved by the owner 2026-12-10): a place to the plant's
 * custom text field "Wild locale", everything else, as typed, to the custom
 * text field "Lineage note". Nothing is reworded or guessed.
 *
 * The rule, and all of it:
 *
 * - "Locale: <place>" is a place; words before "Locale:" are a Lineage note.
 * - A whole cell in quotation marks (straight or curly) is a place.
 * - An empty cell, a cell holding only "?", and "Locale:" with nothing after
 *   it go nowhere (a "?" is kept in the note by SheetRowMapper).
 * - Anything else is a Lineage note, as typed.
 *
 * Seven cells of the owner's first sheet are a place mixed with other words
 * in a way the rule cannot sort; the owner approved how each is placed. They
 * are listed in LISTED, by the cell's text, so the same cell is placed the
 * same way whichever row it is on in a later sheet.
 */
final class LocaleCell
{
    /** The custom fields the parts go to, found on the site by these labels. */
    public const WILD_LOCALE = 'Wild locale';
    public const LINEAGE_NOTE = 'Lineage note';

    private const UNKNOWN = '?';
    private const MARK = 'Locale:';

    /**
     * The cells the rule cannot sort: the cell's text => [Wild locale, Lineage note]
     * (IMPORT_PLAN.md section 4a, "The cells the tool cannot sort by rule"; the
     * row of the owner's first sheet in each comment).
     */
    private const LISTED = [
        'Locale: Bulloch Co GA clone from Fred P'  => ['Bulloch Co GA', 'clone from Fred P'],          // row 92
        'Locale: George Co, MS MK A52a'            => ['George Co, MS', 'MK A52a'],                    // row 504
        "Bulloch, Co BV Damon's Clone"             => ['Bulloch Co', "BV Damon's Clone"],              // row 20
        'Wild collected plant from N. Florida'     => ['N. Florida', 'Wild collected plant'],          // row 112
        'Wilkerson Bog Plant'                      => ['Wilkerson Bog', 'Wilkerson Bog Plant'],        // row 461
        'Unknown clone/locale, from MW originally' => [null, 'Unknown clone/locale, from MW originally'], // row 248: no place in it
        '100% Flava Locale?'                       => [null, '100% Flava Locale?'],                    // row 160: the place is unknown
    ];

    /**
     * @param string|null $wildLocale  the place, or null
     * @param string|null $lineageNote the other words, as typed, or null
     * @param bool        $listed      true when the cell is one of LISTED, not sorted by the rule
     */
    private function __construct(
        public readonly ?string $wildLocale,
        public readonly ?string $lineageNote,
        public readonly bool $listed
    ) {
    }

    /** Sort one cell (already trimmed at its ends, as SheetRow gives it). */
    public static function read(string $cell): self
    {
        $listed = self::LISTED[self::oneSpaced($cell)] ?? null;
        if ($listed !== null) {
            return new self($listed[0], $listed[1], true);
        }
        if ($cell === '' || $cell === self::UNKNOWN) {
            return new self(null, null, false);
        }

        $at = mb_stripos($cell, self::MARK);
        if ($at !== false) {
            $before = trim(mb_substr($cell, 0, $at));
            $place = trim(mb_substr($cell, $at + mb_strlen(self::MARK)));

            return new self(self::orNull($place), self::orNull($before), false);
        }
        if (preg_match('/\A["“”](.+)["“”]\z/su', $cell, $quoted) === 1) {
            return new self(self::orNull(trim($quoted[1])), null, false);
        }

        return new self(null, $cell, false);
    }

    private static function orNull(string $text): ?string
    {
        return $text === '' ? null : $text;
    }

    /** Runs of spaces made one, so a cell typed with two spaces still matches its listed text. */
    private static function oneSpaced(string $text): string
    {
        return (string) preg_replace('/\s+/u', ' ', $text);
    }
}
