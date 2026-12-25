<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

/**
 * Reads a plant's name for the variety of a species share recorded without
 * one (D195). No database: it is given the variety list, and then a name and
 * a makeup at a time. It only proposes; an Admin decides on the page
 * (VarietyMatchService).
 *
 * How a name is read:
 *
 * - The name is cut into words (letters only; capitals do not matter). A
 *   variety is found where its name, one of its ALIASES, or a word others
 *   use for it ("Burkii" for Rosea, ClassificationNames::varietyWords(),
 *   D228) stands as whole words.
 * - Strongest is the species right before it, with "var.", "ssp." and the
 *   like (MARKERS) allowed between: "Flava Rubricorpora", "S. flava var.
 *   rubricorpora" (VarietyMatchStrength::WithSpecies). Next is a marker
 *   without the species, "var. rubricorpora" (AfterMarker); last the word
 *   alone, "Cuprea Gold" (WordAlone).
 * - Words count as "right before" only when nothing but spaces, full stops
 *   or quotation marks stand between them: "Rubra × Rubra" is a cross, not
 *   Rubra var. Rubra.
 * - A variety named like its species (Flava var. Flava, Purpurea var.
 *   Purpurea...) is never found from the word alone, since the word is the
 *   species: "Flava Flava" or "var. flava" is needed.
 * - A word that is a variety of another species in the same makeup ("Cuprea"
 *   in an Alata × Flava hybrid) is found only with its species before it.
 * - A word right after another species' name belongs to that species: the
 *   "Ornata" of "Oreophila Ornata x Flava Kimber" is not Flava's (D205).
 * - Only the strongest way the name names a share's variety counts. When that
 *   names more than one variety of the species, the name is unclear and no
 *   variety is proposed for the share (VarietyMatchRow).
 * - Each match says how much of the plant the words can speak for
 *   (CrossedName): "Ornata" in "Flava Goldie x Flava Ornata" is one parent, at
 *   most half. When that is less than the share, another plant in the cross
 *   brings the species too, and no variety is proposed (VarietyMatchRow, D205).
 *
 * Retired varieties are never proposed.
 */
final class VarietyMatcher
{
    /** Words that may stand between a species and its variety, or before a variety alone. */
    public const MARKERS = ['var', 'v', 'variety', 'ssp', 'subsp', 'subspecies'];

    /**
     * Other words growers write for a variety, by its key (lower case). The
     * variety's own name is always read; these are read as well.
     */
    public const ALIASES = [
        'flava_atropurpurea'   => ['atro'],
        'flava_rugelii'        => ['rugelli'],
        'minor_okefenokeensis' => ['oke', 'okee', 'okefenokee', 'okeefenokee', 'okeefenokeensis'],
    ];

    /** What may stand between two words that belong together. */
    private const JOINING_GAP = '/^[\s.\'"‘’“”]*$/u';

    /**
     * Each active variety's ways of being written, as lists of lower-case words.
     *
     * @var array<int, list<array{variety: Variety, words: list<string>}>> species id => forms
     */
    private array $forms = [];

    /** @var array<int, list<string>> species id => the lower-case words of its name */
    private array $speciesWords = [];

    /**
     * @param list<Variety> $varieties the variety list; retired ones are left out here
     * @param list<Species> $species   the species list, to know another species' name; retired ones are left out here
     * @param array<int, list<string>> $otherWords variety id => words others use for it; one that is a species' name
     *                                 or a variety's own is left out, because it says something else already
     */
    public function __construct(array $varieties, array $species, array $otherWords = [])
    {
        $taken = array_map(static fn (Species|Variety $one): string => mb_strtolower($one->name), [...$varieties, ...$species]);
        foreach ($species as $one) {
            if ($one->isActive) {
                $this->speciesWords[$one->id] = self::words($one->name);
            }
        }
        foreach ($varieties as $variety) {
            if (!$variety->isActive) {
                continue;
            }
            $aliases = self::ALIASES[$variety->key ?? ''] ?? [];
            $names = [$variety->name, ...$aliases, ...array_diff($otherWords[$variety->id] ?? [], $aliases, $taken)];
            foreach ($names as $name) {
                $this->forms[$variety->speciesId][] = ['variety' => $variety, 'words' => self::words($name)];
            }
        }
    }

    /** True when the species has a variety in use, so its shares can be read for one. */
    public function hasVarieties(int $speciesId): bool
    {
        return isset($this->forms[$speciesId]);
    }

    /**
     * The varieties the name names for one share recorded without a variety:
     * one VarietyMatch per variety, all of the strongest kind found. Empty
     * when the name names none (or the share has a variety already).
     *
     * @param PlantMakeup $makeup the plant's whole makeup, for the other species in it
     * @return list<VarietyMatch>
     */
    public function matchesFor(string $name, SpeciesShare $share, PlantMakeup $makeup): array
    {
        if ($share->variety !== null || !$this->hasVarieties($share->species->id)) {
            return [];
        }
        preg_match_all('/\p{L}+/u', $name, $found, PREG_OFFSET_CAPTURE);
        $tokens = array_map(static fn (array $word): array => ['word' => mb_strtolower($word[0]), 'at' => $word[1], 'text' => $word[0]], $found[0]);

        $speciesWords = self::words($share->species->name);
        $otherForms = $this->formsOfOtherSpecies($share->species->id, $makeup);

        $crossed = CrossedName::of($name);

        $matches = [];
        $places = [];
        foreach ($this->forms[$share->species->id] as $form) {
            $isLikeSpecies = $form['words'] === $speciesWords;
            foreach (self::placesOf($form['words'], $tokens, $name) as $first) {
                $last = $first + count($form['words']) - 1;
                [$start, $sawMarker] = self::markersBefore($first, $tokens, $name);
                $speciesStart = self::wordsEndingAt($speciesWords, $start - 1, $tokens, $name);

                if ($speciesStart !== null) {
                    $strength = VarietyMatchStrength::WithSpecies;
                    $start = $speciesStart;
                } elseif (($isLikeSpecies && !$sawMarker) || in_array($form['words'], $otherForms, true)) {
                    // The species' own word alone is the species, not its variety; a word
                    // shared with another species of the makeup could be either's.
                    continue;
                } elseif ($this->followsAnotherSpecies($share->species->id, $start - 1, $tokens, $name)) {
                    continue;
                } else {
                    $strength = $sawMarker ? VarietyMatchStrength::AfterMarker : VarietyMatchStrength::WordAlone;
                }
                $evidence = substr($name, $tokens[$start]['at'], $tokens[$last]['at'] + strlen($tokens[$last]['text']) - $tokens[$start]['at']);
                $matches[] = ['variety' => $form['variety'], 'strength' => $strength, 'evidence' => $evidence];
                $places[$form['variety']->id][] = $tokens[$first]['at'];
            }
        }

        // Every place a variety is named counts towards what it speaks for, the weaker ones too:
        // in "Maxima x Flava Maxima" both parents are var. Maxima.
        return array_map(
            static fn (array $match): VarietyMatch => new VarietyMatch(
                $share,
                $match['variety'],
                $match['strength'],
                $match['evidence'],
                $crossed->percentSpokenFor($places[$match['variety']->id])
            ),
            self::strongestPerVariety($matches)
        );
    }

    /**
     * The matches of the strongest kind found, the first of each variety.
     *
     * @param list<array{variety: Variety, strength: VarietyMatchStrength, evidence: string}> $matches
     * @return list<array{variety: Variety, strength: VarietyMatchStrength, evidence: string}>
     */
    private static function strongestPerVariety(array $matches): array
    {
        if ($matches === []) {
            return [];
        }
        $best = min(array_map(static fn (array $match): int => $match['strength']->value, $matches));
        $kept = [];
        foreach ($matches as $match) {
            if ($match['strength']->value === $best) {
                $kept[$match['variety']->id] ??= $match;
            }
        }

        return array_values($kept);
    }

    /**
     * True when another species' name stands right before the token after
     * $last, so the word there describes that species.
     *
     * @param list<array{word: string, at: int, text: string}> $tokens
     */
    private function followsAnotherSpecies(int $speciesId, int $last, array $tokens, string $name): bool
    {
        foreach ($this->speciesWords as $otherId => $words) {
            if ($otherId !== $speciesId && self::wordsEndingAt($words, $last, $tokens, $name) !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * The word lists of the varieties of the makeup's other species, to tell
     * a word that could belong to either ("cuprea") from one that cannot.
     *
     * @return list<list<string>>
     */
    private function formsOfOtherSpecies(int $speciesId, PlantMakeup $makeup): array
    {
        $words = [];
        foreach (array_unique($makeup->speciesIds()) as $otherId) {
            if ($otherId === $speciesId) {
                continue;
            }
            foreach ($this->forms[$otherId] ?? [] as $form) {
                $words[] = $form['words'];
            }
        }

        return $words;
    }

    /**
     * Where a run of words stands in the name, joined only by spaces and the
     * like: the index of its first token, for each place.
     *
     * @param list<string>                                        $words
     * @param list<array{word: string, at: int, text: string}>    $tokens
     * @return list<int>
     */
    private static function placesOf(array $words, array $tokens, string $name): array
    {
        $places = [];
        $length = count($words);
        for ($first = 0; $first + $length <= count($tokens); $first++) {
            if (array_column(array_slice($tokens, $first, $length), 'word') === $words && self::joined($first, $first + $length - 1, $tokens, $name)) {
                $places[] = $first;
            }
        }

        return $places;
    }

    /**
     * The markers ("var.", "ssp.") right before a token: the index the run
     * starts at with them, and whether there were any.
     *
     * @param list<array{word: string, at: int, text: string}> $tokens
     * @return array{0: int, 1: bool}
     */
    private static function markersBefore(int $first, array $tokens, string $name): array
    {
        $start = $first;
        while ($start > 0 && in_array($tokens[$start - 1]['word'], self::MARKERS, true) && self::joined($start - 1, $start, $tokens, $name)) {
            $start--;
        }

        return [$start, $start !== $first];
    }

    /**
     * Where a run of words starts when it ends at token $last and is joined
     * to the token after it; null when it does not stand there.
     *
     * @param list<string>                                     $words
     * @param list<array{word: string, at: int, text: string}> $tokens
     */
    private static function wordsEndingAt(array $words, int $last, array $tokens, string $name): ?int
    {
        $first = $last - count($words) + 1;
        if ($words === [] || $first < 0 || $last + 1 >= count($tokens)) {
            return null;
        }
        $run = array_column(array_slice($tokens, $first, count($words)), 'word');

        return $run === $words && self::joined($first, $last + 1, $tokens, $name) ? $first : null;
    }

    /**
     * True when only spaces, full stops or quotation marks stand between the
     * tokens $from and $to.
     *
     * @param list<array{word: string, at: int, text: string}> $tokens
     */
    private static function joined(int $from, int $to, array $tokens, string $name): bool
    {
        for ($i = $from; $i < $to; $i++) {
            $end = $tokens[$i]['at'] + strlen($tokens[$i]['text']);
            if (preg_match(self::JOINING_GAP, substr($name, $end, $tokens[$i + 1]['at'] - $end)) !== 1) {
                return false;
            }
        }

        return true;
    }

    /** @return list<string> the lower-case words of a text */
    private static function words(string $text): array
    {
        preg_match_all('/\p{L}+/u', mb_strtolower($text), $found);

        return $found[0];
    }
}
