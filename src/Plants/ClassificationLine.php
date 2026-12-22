<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

/**
 * A plant's place in the classification (D194), as the line under its name
 * on its page: "Pure Species › Purpurea › var. Venosa". Each step links to
 * the Plants list narrowed to it, the same lists "Browse by classification"
 * links to. No database: it reads the plant's makeup only.
 *
 *   Pure Species    the class, its species, then its variety or varieties
 *                   ("var. Venosa, var. Montana" for an intergrade, D193)
 *   Two-species hybrid
 *                   the class, then its two species: "Flava × Leucophylla"
 *                   (not a link: the list has no filter for two species)
 *   Complex Hybrid  the class alone
 *
 * A plant with no class recorded has no line; one whose shares do not fit
 * its class (a Pure Species with two species) stops at the class.
 */
final class ClassificationLine
{
    /**
     * The steps of the line, left to right; each step one or more links.
     *
     * @return list<list<array{label: string, query: array<string, string>|null}>>
     */
    public static function of(PlantMakeup $makeup): array
    {
        if ($makeup->class === null) {
            return [];
        }
        $classQuery = ['class' => $makeup->class->value];
        $steps = [[['label' => $makeup->class->label(), 'query' => $classQuery]]];

        $species = self::speciesOf($makeup);
        if ($makeup->class === HybridClass::PureSpecies && count($species) === 1) {
            $one = $species[0];
            $speciesQuery = $classQuery + ['species' => (string) $one->id];
            $steps[] = [['label' => $one->name, 'query' => $speciesQuery]];

            $varieties = [];
            foreach ($makeup->shares as $share) {
                if ($share->variety !== null) {
                    $varieties[] = [
                        'label' => $share->variety->inName(),
                        'query' => $speciesQuery + ['variety' => (string) $share->variety->id],
                    ];
                }
            }
            if ($varieties !== []) {
                $steps[] = $varieties;
            }
        } elseif ($makeup->class === HybridClass::SimpleHybrid && count($species) === 2) {
            $steps[] = [['label' => $species[0]->name . ' × ' . $species[1]->name, 'query' => null]];
        }

        return $steps;
    }

    /**
     * The species of the shares, each once, in the shares' order (the species list's).
     *
     * @return list<Species>
     */
    private static function speciesOf(PlantMakeup $makeup): array
    {
        $species = [];
        foreach ($makeup->shares as $share) {
            $species[$share->species->id] ??= $share->species;
        }

        return array_values($species);
    }
}
