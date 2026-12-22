<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

/**
 * A plant's name read as the cross it writes, to tell how much of the plant
 * a word in it can speak for (D205). No database; used by VarietyMatcher.
 *
 * In "Flava Goldie x Flava Ornata" the word "Ornata" describes one parent, so
 * it speaks for at most half of the plant. In "(Flava Ornata x Leucophylla) x
 * Leucophylla" it speaks for a quarter, and in "Flava Ornata (A x B)" for all
 * of it, because it stands outside the cross.
 *
 * How a name is read:
 *
 * - A cross sign is "×", or "x" standing as a word of its own. "xMoorei" and
 *   "×Moorei" are names of hybrids, not crosses.
 * - Round and square brackets group. A missing bracket is forgiven.
 * - A sign with nothing on one side is no cross: "x (A x B)" is "(A x B)".
 *   The genus alone ("S. x moorei") counts as nothing.
 * - Several signs on one level are read left to right: "A x B x C" is
 *   "(A x B) x C".
 * - "Flava Ornata x Self" is the one parent twice.
 */
final class CrossedName
{
    /** A bracket, a cross sign, a word, a number or a question mark. */
    private const PIECES = '/[()\[\]]|×(?!\p{L})|(?<![\p{L}\p{N}])[xX](?![\p{L}\p{N}])|\p{L}+|\p{N}+|\?/u';

    /** The genus, which names no plant on its own. */
    private const GENUS = ['s', 'sarracenia'];

    private const SELF = ['self', 'selfed'];

    /**
     * @param array<int, string>          $words  the words of this plant itself: byte place in the name => the word, lower case
     * @param list<self>                  $groups the bracketed parts beside them
     * @param array{0: self, 1: self}|null $parents the two sides, when this is a cross; it then has no words of its own
     */
    private function __construct(
        private readonly array $words,
        private readonly array $groups,
        private readonly ?array $parents = null
    ) {
    }

    public static function of(string $name): self
    {
        preg_match_all(self::PIECES, $name, $found, PREG_OFFSET_CAPTURE);
        $at = 0;
        $read = self::read($found[0], $at);
        // A closing bracket too many ends a level early: read on, beside what was read.
        while ($at < count($found[0])) {
            $read = new self([], [$read, self::read($found[0], $at)]);
        }

        return $read;
    }

    /** True when the name writes a cross anywhere in it. */
    public function hasCross(): bool
    {
        if ($this->parents !== null) {
            return true;
        }
        foreach ($this->groups as $group) {
            if ($group->hasCross()) {
                return true;
            }
        }

        return false;
    }

    /**
     * The most of the plant, in percent, that the words at these places can
     * speak for: 100 when one stands outside every cross, 50 for one of two
     * parents, 25 for one of four grandparents, added up over the parents.
     *
     * @param list<int> $places byte places of words in the name
     */
    public function percentSpokenFor(array $places): float
    {
        if ($this->parents !== null) {
            [$pod, $pollen] = $this->parents;
            $ofPod = $pod->percentSpokenFor($places);

            return $pollen->isSelf() ? $ofPod : ($ofPod + $pollen->percentSpokenFor($places)) / 2;
        }
        if (array_intersect(array_keys($this->words), $places) !== []) {
            return 100.0;
        }

        return max([0.0, ...array_map(static fn (self $group): float => $group->percentSpokenFor($places), $this->groups)]);
    }

    /**
     * Read one level: up to its closing bracket, or the end.
     *
     * @param list<array{0: string, 1: int}> $pieces
     * @param int                            $at     the piece to read next; moved past the level
     */
    private static function read(array $pieces, int &$at): self
    {
        $sides = [];
        [$words, $groups] = [[], []];
        while ($at < count($pieces)) {
            [$piece, $place] = $pieces[$at++];
            if ($piece === ')' || $piece === ']') {
                break;
            }
            if ($piece === '(' || $piece === '[') {
                $groups[] = self::read($pieces, $at);
            } elseif (in_array($piece, ['×', 'x', 'X'], true)) {
                $sides[] = new self($words, $groups);
                [$words, $groups] = [[], []];
            } else {
                $words[$place] = mb_strtolower($piece);
            }
        }
        $sides[] = new self($words, $groups);

        $plants = array_values(array_filter($sides, static fn (self $side): bool => !$side->isNothing()));
        $read = array_shift($plants) ?? new self([], []);
        foreach ($plants as $next) {
            $read = new self([], [], [$read, $next]);
        }

        return $read;
    }

    /** True for an empty side, or the genus alone. */
    private function isNothing(): bool
    {
        return $this->parents === null && $this->groups === [] && array_diff($this->words, self::GENUS) === [];
    }

    private function isSelf(): bool
    {
        return $this->groups === [] && count($this->words) === 1 && array_intersect($this->words, self::SELF) !== [];
    }
}
