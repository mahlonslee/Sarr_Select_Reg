<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Crosses\DirectionalCross;
use SarrSelectReg\Crosses\DirectionalCrossRepository;

/**
 * What the records say about the generation of a cross or a plant, for the
 * suggestion on its edit form (D230). Only reads; a hint never sets anything.
 *
 * From the parents, and only when they are linked to plant records:
 *
 * - An F1 selfed, or crossed with an F1 from the same two parents, gives an
 *   F2; an F2 in the same way an F3, and so on.
 * - An F1 of two species crossed with a plant recorded as its parent, or with
 *   a pure plant of one of its two species, gives a BC1 to that other plant.
 *   Within one species only the recorded parent counts: every plant of the
 *   species would be a "pure plant" of it.
 *
 * From the reciprocal cross: its generation, with the side swapped.
 *
 * Anything else gives no hint. Neither does a parent whose record was
 * removed, or a value that is recorded already.
 */
final class GenerationHints
{
    public function __construct(
        private readonly PlantRepository $plants,
        private readonly DirectionalCrossRepository $crosses,
        private readonly PlantMakeupService $makeups
    ) {
    }

    /** @return list<GenerationHint> from the parents first, then from the reciprocal; never the same value twice */
    public function forCross(DirectionalCross $cross): array
    {
        $pod = $this->linkedPlant($cross->podParentPlantId);
        $hints = [
            $this->fromParents($pod, $cross->isSelf ? $pod : $this->linkedPlant($cross->pollenParentPlantId)),
            $this->fromReciprocal($cross),
        ];

        return self::worthSaying($hints, $cross->generation);
    }

    /** @return list<GenerationHint> none for a plant from a Growout, whose generation is its cross's */
    public function forPlant(Plant $plant): array
    {
        if ($plant->isFromGrowout()) {
            return [];
        }
        $hint = $this->fromParents(
            $this->linkedPlant($plant->ownPodParentPlantId),
            $this->linkedPlant($plant->ownPollenParentPlantId)
        );

        return self::worthSaying([$hint], $plant->generation);
    }

    private function fromParents(?Plant $pod, ?Plant $pollen): ?GenerationHint
    {
        if ($pod === null || $pollen === null) {
            return null;
        }

        return self::fromSelfing($pod, $pollen)
            ?? $this->fromBackcross($pod, $pollen, 'pollen')
            ?? $this->fromBackcross($pollen, $pod, 'pod');
    }

    /** A self, or two plants of one generation from the same two parents. */
    private static function fromSelfing(Plant $pod, Plant $pollen): ?GenerationHint
    {
        $generation = $pod->generation?->generation;
        $next = $generation?->afterSelfing();
        if ($generation === null || $next === null) {
            return null;
        }

        $why = match (true) {
            $pod->id === $pollen->id => self::nameOf($pod) . " is an {$generation->label()}, and this is its self",
            $pollen->generation?->generation === $generation && self::haveSameParents($pod, $pollen)
                => 'Both parents are ' . $generation->label() . ' plants from the same two parents',
            default => null,
        };

        return $why === null
            ? null
            : new GenerationHint(new RecordedGeneration($next), "{$why}, so this looks like an {$next->label()}.");
    }

    /**
     * An F1 crossed back to one of its parents, or to one of its species.
     *
     * @param Plant  $offspring the parent that may be the F1
     * @param Plant  $other     the other parent, which the cross may go back to
     * @param string $otherSide the side $other stands on, 'pod' or 'pollen'
     */
    private function fromBackcross(Plant $offspring, Plant $other, string $otherSide): ?GenerationHint
    {
        if ($offspring->generation?->generation !== Generation::F1) {
            return null;
        }

        if (in_array($other->id, [$offspring->podParentPlantId(), $offspring->pollenParentPlantId()], true)) {
            $why = self::nameOf($offspring) . ' is an F1 with ' . self::nameOf($other) . ' as a parent';
        } else {
            $species = $this->sharedSpecies($offspring, $other);
            if ($species === null) {
                return null;
            }
            $why = self::nameOf($offspring) . ' is an F1 with ' . $species . ' in it, and '
                . self::nameOf($other) . ' is pure ' . $species;
        }
        $suggested = new RecordedGeneration(Generation::Backcross1, $otherSide);

        return new GenerationHint($suggested, "{$why}, so this looks like a {$suggested->phrase()}.");
    }

    /** The species $pure is a pure plant of, when it is one of the two species of $hybrid; else null. */
    private function sharedSpecies(Plant $hybrid, Plant $pure): ?string
    {
        $makeups = $this->makeups->ofPlants([$hybrid->id, $pure->id]);
        $pureMakeup = $makeups[$pure->id] ?? null;
        $hybridSpecies = ($makeups[$hybrid->id] ?? null)?->speciesIds() ?? [];
        if ($pureMakeup?->class !== HybridClass::PureSpecies || count($pureMakeup->speciesIds()) !== 1 || count($hybridSpecies) !== 2) {
            return null;
        }

        return in_array($pureMakeup->speciesIds()[0], $hybridSpecies, true) ? $pureMakeup->shares[0]->species->name : null;
    }

    private function fromReciprocal(DirectionalCross $cross): ?GenerationHint
    {
        $reciprocal = $cross->reciprocalId === null ? null : $this->crosses->find($cross->reciprocalId);
        if ($reciprocal?->generation === null) {
            return null;
        }
        $suggested = $reciprocal->generation->forReciprocal();
        $here = $suggested->backcrossTo === null ? 'the same' : $suggested->phrase();

        return new GenerationHint(
            $suggested,
            "The reciprocal, {$reciprocal->code()}, is recorded as {$reciprocal->generation->phrase()}. For this cross that would be {$here}."
        );
    }

    /** Plants picked from the same cross, or whose two parents are linked to the same two records, either way round. */
    private static function haveSameParents(Plant $one, Plant $other): bool
    {
        if ($one->directionalCrossId !== null && $one->directionalCrossId === $other->directionalCrossId) {
            return true;
        }
        $parentsOf = static function (Plant $plant): array {
            $ids = [$plant->podParentPlantId(), $plant->pollenParentPlantId()];
            sort($ids);

            return $ids;
        };

        return !in_array(null, $parentsOf($one), true) && $parentsOf($one) === $parentsOf($other);
    }

    /**
     * The hints that say something new: not what is recorded, and each value once.
     *
     * @param list<GenerationHint|null> $hints
     * @return list<GenerationHint>
     */
    private static function worthSaying(array $hints, ?RecordedGeneration $recorded): array
    {
        $kept = [];
        foreach ($hints as $hint) {
            if ($hint === null || $hint->suggested->equals($recorded)) {
                continue;
            }
            if ($kept === [] || !$hint->suggested->equals($kept[0]->suggested)) {
                $kept[] = $hint;
            }
        }

        return $kept;
    }

    private function linkedPlant(?int $id): ?Plant
    {
        $plant = $id === null ? null : $this->plants->find($id);

        return $plant === null || $plant->isRemoved() ? null : $plant;
    }

    private static function nameOf(Plant $plant): string
    {
        return $plant->name ?? $plant->code();
    }
}
