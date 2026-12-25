<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

/**
 * Every other name of a species, a variety or a hybrid on record (D228), and
 * the questions the pages ask of them. No database: built by
 * ClassificationNameService::all().
 */
final class ClassificationNames
{
    /** @param list<ClassificationName> $names */
    public function __construct(public readonly array $names)
    {
    }

    /**
     * What others call this species or variety, a line for each source.
     *
     * @return list<ClassificationName>
     */
    public function of(int $itemId): array
    {
        return $this->where(static fn (ClassificationName $name): bool => $name->with === null && $name->item->id() === $itemId);
    }

    /**
     * The names of the hybrids of these two species, whatever varieties a
     * source ties them to.
     *
     * @return list<ClassificationName>
     */
    public function ofPair(int $speciesId, int $otherSpeciesId): array
    {
        $pair = [min($speciesId, $otherSpeciesId), max($speciesId, $otherSpeciesId)];

        return $this->where(static function (ClassificationName $name) use ($pair): bool {
            if ($name->with === null) {
                return false;
            }
            $ids = [$name->item->species->id, $name->with->species->id];

            return [min($ids), max($ids)] === $pair;
        });
    }

    /**
     * The names of a species and of its varieties, those of one species or
     * variety together, for About.
     *
     * @return array<string, list<ClassificationName>> what they mean ("Rubra var. Jonesii") => the names
     */
    public function ofSpecies(int $speciesId): array
    {
        return self::byMeaning($this->where(
            static fn (ClassificationName $name): bool => $name->with === null && $name->item->species->id === $speciesId
        ));
    }

    /** @return array<string, list<ClassificationName>> the names of hybrids, by what they mean ("Flava × Leucophylla") */
    public function hybrids(): array
    {
        return self::byMeaning($this->where(static fn (ClassificationName $name): bool => $name->with !== null));
    }

    /**
     * ofPair() in words, for Browse by classification: "Sarracenia × moorei
     * (Kew; Barry Rice)". A name a source ties to a variety says which:
     * "for Leucophylla × Purpurea var. Rosea: Sarracenia × mitchelliana (Barry Rice)".
     *
     * @return list<string>
     */
    public function pairLines(int $speciesId, int $otherSpeciesId): array
    {
        $lines = [];
        foreach (self::byMeaning($this->ofPair($speciesId, $otherSpeciesId)) as $meaning => $names) {
            $hasVariety = $names[0]->item->variety !== null || $names[0]->with?->variety !== null;
            $lines[] = ($hasVariety ? "for {$meaning}: " : '') . self::inWords($names);
        }

        return $lines;
    }

    /**
     * The hybrid names of a plant with this makeup: exactly two species whose
     * shares come to 100. The proportions do not matter, because a hybrid name
     * also covers later generations and backcrosses (botanical code, Art.
     * H.4). Names tied to the plant's exact varieties go before those for the
     * species; only the closest are returned.
     *
     * @return list<ClassificationName>
     */
    public function ofMakeup(PlantMakeup $makeup): array
    {
        $speciesIds = $makeup->speciesIds();
        if (count($speciesIds) !== 2 || $makeup->total() !== 100.0) {
            return [];
        }
        $closest = [];
        foreach ($this->ofPair($speciesIds[0], $speciesIds[1]) as $name) {
            $varieties = 0;
            foreach ([$name->item, $name->with] as $parent) {
                if ($parent?->variety === null) {
                    continue;
                }
                if (!self::isWhollyOf($makeup, $parent)) {
                    continue 2;
                }
                $varieties++;
            }
            $closest[$varieties][] = $name;
        }

        return $closest === [] ? [] : $closest[max(array_keys($closest))];
    }

    /**
     * What a search text is another name for, once for each meaning: the text
     * is the whole name or its last words ("Burkii", "Purpurea Burkii"),
     * compared by ClassificationName::keyOf().
     *
     * @return array<string, list<ClassificationName>> what the text means => the names it was found by
     */
    public function named(string $query): array
    {
        $key = ClassificationName::keyOf($query);
        if ($key === '') {
            return [];
        }
        // "xmoorei", all in small letters: the x may be the hybrid sign or the word's first letter.
        $keys = preg_match('/^x\p{L}/u', $key) === 1 ? [$key, mb_substr($key, 1)] : [$key];

        $found = [];
        foreach ($this->names as $name) {
            foreach ($keys as $one) {
                if ($name->key() === $one || str_ends_with($name->key(), ' ' . $one)) {
                    $found[] = $name;
                    break;
                }
            }
        }

        return self::byMeaning($found);
    }

    /**
     * The words that stand for a variety in a plant's name beside its own: the
     * last word of each of its other names ("burkii" for Purpurea var. Rosea),
     * in small letters, for VarietyMatcher.
     *
     * @return array<int, list<string>> variety id => words
     */
    public function varietyWords(): array
    {
        $words = [];
        foreach ($this->names as $name) {
            $variety = $name->with === null ? $name->item->variety : null;
            if ($variety === null) {
                continue;
            }
            $all = explode(' ', $name->key());
            $words[$variety->id][] = end($all);
        }

        return array_map(static fn (array $list): array => array_values(array_unique($list)), $words);
    }

    /**
     * Names said once each, with who uses them: "Sarracenia × moorei (Kew; Barry Rice)".
     *
     * @param list<ClassificationName> $names
     */
    public static function inWords(array $names): string
    {
        $sources = [];
        foreach ($names as $name) {
            $sources[$name->name][] = $name->shortSource();
        }

        return implode(', ', array_map(
            static fn (string $name, array $by): string => $name . ' (' . implode('; ', array_unique($by)) . ')',
            array_keys($sources),
            $sources
        ));
    }

    /**
     * @param list<ClassificationName> $names
     * @return array<string, list<ClassificationName>>
     */
    private static function byMeaning(array $names): array
    {
        $groups = [];
        foreach ($names as $name) {
            $groups[$name->meaning()][] = $name;
        }

        return $groups;
    }

    /** True when every share of the item's species in the makeup is of the item's variety. */
    private static function isWhollyOf(PlantMakeup $makeup, ClassificationItem $item): bool
    {
        foreach ($makeup->shares as $share) {
            if ($share->species->id === $item->species->id && $share->variety?->id !== $item->variety?->id) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param callable(ClassificationName): bool $matches
     * @return list<ClassificationName>
     */
    private function where(callable $matches): array
    {
        return array_values(array_filter($this->names, $matches));
    }
}
