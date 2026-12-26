<?php

declare(strict_types=1);

namespace SarrSelectReg\Crosses;

use SarrSelectReg\Cultivars\Cultivar;
use SarrSelectReg\Plants\Plant;

/**
 * One record a search found, as a line of text: its code, what kind of
 * record it is, a short label (a plant's name, a cross's parents, a cultivar's name) and its
 * address. The search suggestions send a list of these to the browser,
 * and /crosses links the Seed Crosses and Growouts an ID search finds.
 *
 * Every part is something every visitor may see on the record's own page
 * (D171): nothing here depends on who is asking.
 */
final class RecordMatch
{
    public function __construct(
        public readonly string $code,
        public readonly string $kind,
        public readonly string $label,
        public readonly string $path
    ) {
    }

    /**
     * A plant: its name, or its parents when it has no name.
     *
     * @param list<string> $foundBy the other names it was found by, when its own name did not match (D227)
     */
    public static function ofPlant(Plant $plant, array $foundBy = []): self
    {
        $label = $plant->name ?? $plant->parentsTitle() ?? 'No name yet';
        if ($foundBy !== []) {
            $label .= ' ' . self::foundByWords($foundBy);
        }

        return new self($plant->code(), 'Plant', $label, $plant->path());
    }

    /**
     * Why a search lists a plant whose name does not hold the text:
     * '(found by its other name "Evedine")'. The Plants list says it in the same words.
     *
     * @param list<string> $names
     */
    public static function foundByWords(array $names): string
    {
        return '(found by its other ' . (count($names) === 1 ? 'name' : 'names') . " \u{201C}" . implode("\u{201D}, \u{201C}", $names) . "\u{201D})";
    }

    /** A cultivar: its name, with the name the ICPS has when that is another. */
    public static function ofCultivar(Cultivar $cultivar): self
    {
        $label = $cultivar->quotedName() . ($cultivar->icpsNameDiffers() ? " (ICPS: {$cultivar->icpsName})" : '');

        return new self($cultivar->code(), 'Cultivar', $label, $cultivar->path());
    }

    public static function ofDirectionalCross(DirectionalCross $cross): self
    {
        return new self($cross->code(), 'Directional Cross', $cross->title(), $cross->path());
    }

    /** A Seed Cross, labelled with the parents of its Directional Cross. */
    public static function ofSeedCross(SeedCross $seedCross, DirectionalCross $cross): self
    {
        return new self($seedCross->code(), 'Seed Cross', $cross->title(), $seedCross->path());
    }

    /** A Growout, labelled with the parents of its Directional Cross. */
    public static function ofGrowout(Growout $growout, DirectionalCross $cross): self
    {
        return new self($growout->code(), 'Growout', $cross->title(), $growout->path());
    }

    /**
     * The match as the suggestions send it, with the address already made
     * into one the browser can open (View::url()).
     *
     * @return array{code: string, kind: string, label: string, url: string}
     */
    public function toArray(string $url): array
    {
        return ['code' => $this->code, 'kind' => $this->kind, 'label' => $this->label, 'url' => $url];
    }
}
