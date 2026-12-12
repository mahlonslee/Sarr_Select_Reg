<?php

declare(strict_types=1);

namespace SarrSelectReg\Core;

/**
 * Quotation marks typed in a plant's name, taken out (DECISIONS D166).
 *
 * The site puts the marks around a clone name itself, from the plant's stage
 * (Plants\PlantName::forStage()), so marks typed by anyone, in a form or in
 * the owner's spreadsheet, are taken out by this one rule:
 *
 * 1. The marks are the straight " and ', and the curly “ ” „ ‘ ’.
 * 2. A ' or ’ between two letters or digits is an apostrophe and stays
 *    (Kimber's, Doreen’s), except straight after a lone hybrid sign x or ×
 *    that starts a word (x'Dragon Queen'), where it is a mark.
 * 3. Every other mark is taken out. One standing between two letters or
 *    digits becomes a space (x”Elvis → x Elvis), so the words stay apart;
 *    anywhere else it is simply removed.
 * 4. Spaces are tidied, as everywhere (Text::oneLine()).
 *
 * Each mark is judged alone, by the characters on either side of it in the
 * text as typed, so unmatched or mixed marks need no pairing. The one thing
 * the rule cannot tell is a possessive apostrophe at the end of a word
 * (Jones'): it is taken out.
 *
 * Nothing here reads or writes the database.
 */
final class NameMarks
{
    /** Every quotation mark the rule takes out. */
    private const MARKS = ['"', "'", "\u{201C}", "\u{201D}", "\u{201E}", "\u{2018}", "\u{2019}"];

    /** The marks that are an apostrophe when they stand inside a word. */
    private const APOSTROPHES = ["'", "\u{2019}"];

    /** The hybrid signs after which a ' starting a word is a mark, not an apostrophe. */
    private const HYBRID_SIGNS = ['x', 'X', "\u{00D7}"];

    /** The text with its quotation marks taken out by the rule above, spaces tidied. */
    public static function strip(string $text): string
    {
        $chars = mb_str_split($text);
        $kept = '';
        foreach ($chars as $i => $char) {
            if (!in_array($char, self::MARKS, true)) {
                $kept .= $char;
                continue;
            }
            $before = $chars[$i - 1] ?? '';
            $after = $chars[$i + 1] ?? '';
            $insideWord = self::isWordChar($before) && self::isWordChar($after);
            if ($insideWord && in_array($char, self::APOSTROPHES, true) && !self::isLoneHybridSign($chars, $i - 1)) {
                $kept .= $char;
            } elseif ($insideWord) {
                $kept .= ' ';
            }
        }

        return Text::oneLine($kept);
    }

    /** True when stripping would change the text (not counting spaces). */
    public static function has(string $text): bool
    {
        return self::strip($text) !== Text::oneLine($text);
    }

    private static function isWordChar(string $char): bool
    {
        return $char !== '' && preg_match('/^[\p{L}\p{N}]$/u', $char) === 1;
    }

    /**
     * Is the character at $at a hybrid sign standing alone at the start of a
     * word ("x" of x'Dragon, not of Max's)?
     *
     * @param list<string> $chars
     */
    private static function isLoneHybridSign(array $chars, int $at): bool
    {
        return in_array($chars[$at] ?? '', self::HYBRID_SIGNS, true) && !self::isWordChar($chars[$at - 1] ?? '');
    }
}
