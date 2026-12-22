<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Core\RecordCode;

/**
 * One species share recorded without a variety, with what its plant's name
 * says about the variety (D195): a row of Admin > Varieties from names.
 *
 * A row is a **proposal** when the name names exactly one variety, for the
 * whole share, and that variety can be set; the Admin ticks or strikes it. Otherwise it is
 * **unclear** (problem() says why) and is shown for the Admin to settle on
 * the plant's own form.
 */
final class VarietyMatchRow
{
    /**
     * @param int                $plantId
     * @param string             $plantName the plant's name as stored
     * @param int                $ownerId   who added the plant (plants.created_by)
     * @param SpeciesShare       $share     the share without a variety
     * @param list<VarietyMatch> $matches   what VarietyMatcher found, at least one
     * @param PlantMakeup        $makeup    the plant's whole makeup
     */
    public function __construct(
        public readonly int $plantId,
        public readonly string $plantName,
        public readonly int $ownerId,
        public readonly SpeciesShare $share,
        public readonly array $matches,
        public readonly PlantMakeup $makeup
    ) {
    }

    /** SARR-000017 */
    public function plantCode(): string
    {
        return RecordCode::format(Plant::CODE_PREFIX, $this->plantId);
    }

    /** The plant's page. */
    public function plantPath(): string
    {
        return '/plants/' . $this->plantCode();
    }

    /** True when the Admin can tick this row: one variety, and nothing in the way. */
    public function isProposal(): bool
    {
        return $this->problem() === null;
    }

    /** The one match of a proposal. */
    public function match(): VarietyMatch
    {
        return $this->matches[0];
    }

    /** The name a proposal is known by in the form and in the strikes: "<plant>:<species>:<variety>". */
    public function key(): string
    {
        return self::keyOf($this->plantId, $this->share->species->id, $this->match()->variety->id);
    }

    public static function keyOf(int $plantId, int $speciesId, int $varietyId): string
    {
        return $plantId . ':' . $speciesId . ':' . $varietyId;
    }

    /** Why no variety can be proposed for this share, or null when one can. */
    public function problem(): ?string
    {
        if (count($this->matches) > 1) {
            $names = array_map(static fn (VarietyMatch $match): string => $match->variety->name, $this->matches);

            return 'The name names more than one variety of ' . $this->share->species->name . ': ' . implode(', ', $names) . '.';
        }
        $match = $this->matches[0];
        if (!$match->coversShare()) {
            return sprintf(
                'The name gives var. %s to one side of a cross only: at most %s%% of the plant, and its %s share is %s%%. If that is right, split the share.',
                $match->variety->name,
                PlantMakeup::formatPercent($match->spokenFor),
                $this->share->species->name,
                PlantMakeup::formatPercent($this->share->percent)
            );
        }
        $variety = $match->variety;
        foreach ($this->makeup->shares as $other) {
            if ($other->species->id === $this->share->species->id && $other->variety?->id === $variety->id) {
                return 'The plant already has a share of ' . $other->name() . '.';
            }
        }

        return null;
    }

    /**
     * The plant's makeup with this row's variety set on its share: the same
     * class, shares and percentages.
     */
    public function makeupWithVariety(): PlantMakeup
    {
        $shares = [];
        foreach ($this->makeup->shares as $one) {
            $shares[] = $one->slot() === $this->share->slot()
                ? new SpeciesShare($one->species, $one->percent, $this->match()->variety)
                : $one;
        }

        return new PlantMakeup($this->makeup->class, $shares);
    }
}
