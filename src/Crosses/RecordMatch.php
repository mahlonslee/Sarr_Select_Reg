<?php

declare(strict_types=1);

namespace SarrSelectReg\Crosses;

use SarrSelectReg\Plants\Plant;

/**
 * One record a search found, as a line of text: its code, what kind of
 * record it is, a short label (a plant's name, a cross's parents) and its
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

    /** A plant: its name, or its parents when it has no name. */
    public static function ofPlant(Plant $plant): self
    {
        return new self($plant->code(), 'Plant', $plant->name ?? $plant->parentsTitle() ?? 'No name yet', $plant->path());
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
