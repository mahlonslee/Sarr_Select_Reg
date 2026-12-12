<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Core\NameMarks;
use SarrSelectReg\Crosses\ParentName;

/**
 * A plant's name in parts (DECISIONS D159, answer a), and the one place where
 * the full name is worked out.
 *
 * A plant has four optional parts: Species or hybrid, Variety, Clone name and
 * Breeder code. Its plain name, without quotation marks, is:
 *
 * - the name typed in "Full name", when there is one;
 * - otherwise the parts put together: "Sarracenia", the species or hybrid,
 *   the variety, then the clone name, each only when filled. The parts print
 *   as typed ("flava", "var. atropurpurea", "× moorei"); nothing is added,
 *   abbreviated or put in capitals;
 * - no name at all when nothing is typed and none of those three is filled.
 *
 * The name stored and shown is the plain name with quotation marks around the
 * clone name by the plant's stage (D166, forStage()): none below Cultivar,
 * single marks at Cultivar, double marks at Registered Cultivar. Typed marks
 * are never kept (Core\NameMarks), so the plain name is always the stored one
 * with its marks taken out (plain()), and name_key is worked out from it
 * (key()), the same at every stage.
 *
 * The breeder code is never part of the name. It is shown beside it and the
 * search finds it.
 *
 * Nothing here reads or writes the database.
 */
final class PlantName
{
    /** The genus every made name starts with. */
    public const GENUS = 'Sarracenia';

    /** The longest a single part can be. */
    public const PART_MAX = 60;

    /** The parts, as table column (and form field) => label, in the order they are shown. */
    public const PARTS = [
        'species_or_hybrid' => 'Species or hybrid',
        'variety'           => 'Variety',
        'clone_name'        => 'Clone name',
        'breeder_code'      => 'Breeder code',
    ];

    /** The lowest stage whose name puts the clone name in quotation marks. */
    public const MARKED_FROM = Stage::Cultivar;

    /**
     * A part as it is stored: quotation marks taken out (NameMarks), spaces
     * tidied, otherwise as typed. '"Hot Lips"' and 'Hot Lips' are the same
     * clone name. Used for the full name and for every part.
     */
    public static function clean(string $typed): string
    {
        return NameMarks::strip($typed);
    }

    /**
     * The plain name the parts make, or null when none of the three is filled.
     * Give the parts cleaned (cleanPart()).
     */
    public static function fromParts(string $speciesOrHybrid, string $variety, string $cloneName): ?string
    {
        $words = array_filter([$speciesOrHybrid, $variety, $cloneName], static fn (string $word): bool => $word !== '');

        return $words === [] ? null : implode(' ', [self::GENUS, ...$words]);
    }

    /**
     * The plain name: the typed one when there is one, otherwise the one the
     * parts make, otherwise null. Give everything cleaned.
     */
    public static function full(string $typed, string $speciesOrHybrid, string $variety, string $cloneName): ?string
    {
        return $typed !== '' ? $typed : self::fromParts($speciesOrHybrid, $variety, $cloneName);
    }

    /** A name without its quotation marks (NameMarks::strip()); null stays null. */
    public static function plain(?string $name): ?string
    {
        return $name === null ? null : NameMarks::strip($name);
    }

    /**
     * The compared form of a name (name_key): the plain name's
     * ParentName::key(), so 'Flava "Pastel"' and 'Flava Pastel' are one name
     * at every stage. Null for no name.
     */
    public static function key(?string $name): ?string
    {
        return $name === null ? null : ParentName::key(NameMarks::strip($name));
    }

    /**
     * The name to store and show at this stage (D166): the plain name, with
     * the clone name in single quotation marks at Cultivar and double ones at
     * Registered Cultivar. Below Cultivar, and when the clone name cannot be
     * placed (cloneRun()), it is the plain name as it is.
     *
     * @param bool $madeFromParts true when the name was made from the parts, so the clone name is its end
     */
    public static function forStage(?string $plain, ?string $cloneName, Stage $stage, bool $madeFromParts = false): ?string
    {
        if ($plain === null || $stage->rank() < self::MARKED_FROM->rank()) {
            return $plain;
        }
        $run = self::cloneRun($plain, (string) $cloneName, $madeFromParts);
        if ($run === null) {
            return $plain;
        }
        [$start, $length] = $run;
        $mark = $stage === Stage::RegisteredCultivar ? '"' : "'";

        return substr($plain, 0, $start) . $mark . substr($plain, $start, $length) . $mark . substr($plain, $start + $length);
    }

    /**
     * How many times the clone name is in the plain name as whole words,
     * capitals ignored (both are given with their spaces tidied).
     */
    public static function cloneCount(string $plain, string $cloneName): int
    {
        return $cloneName === '' ? 0 : count(self::cloneMatches($plain, $cloneName));
    }

    /**
     * Where the clone name is in the plain name, as [byte offset, byte length],
     * or null when it cannot be placed. In a made name the clone name is the
     * last part; in a typed name it must be there exactly once, as whole
     * words, so the site never guesses which words to mark (D166).
     *
     * @return array{0: int, 1: int}|null
     */
    public static function cloneRun(string $plain, string $cloneName, bool $madeFromParts): ?array
    {
        if ($cloneName === '') {
            return null;
        }
        $matches = self::cloneMatches($plain, $cloneName);
        if ($madeFromParts && $matches !== []) {
            $last = end($matches);

            return $last[1] + strlen($last[0]) === strlen($plain) ? [$last[1], strlen($last[0])] : null;
        }

        return count($matches) === 1 ? [$matches[0][1], strlen($matches[0][0])] : null;
    }

    /**
     * Every place the clone name stands as whole words in the name.
     *
     * @return list<array{0: string, 1: int}> the text as found and its byte offset
     */
    private static function cloneMatches(string $plain, string $cloneName): array
    {
        $pattern = '/(?<![\p{L}\p{N}])' . preg_quote($cloneName, '/') . '(?![\p{L}\p{N}])/iu';
        preg_match_all($pattern, $plain, $found, PREG_OFFSET_CAPTURE);

        return $found[0];
    }
}
