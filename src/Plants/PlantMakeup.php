<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

/**
 * A plant's makeup: its hybrid class and its share of each species (D159).
 *
 * Both are optional, and either can be recorded without the other. The shares
 * may total less than 100; the rest is "Unknown". The rules that keep a
 * makeup sound (never more than 100, a pure species has one species) are in
 * PlantMakeupService::read(); this class only holds a makeup and puts it into
 * words and into the parts of the bar.
 */
final class PlantMakeup
{
    /**
     * The species and variety keys (option_items.system_key) that have a
     * colour of their own in the bar: --species-<key> in both themes of
     * site.css, checked by tests/Pages/ThemeContrastTest.php. The Purpurea and
     * Rubra forms were species until 0051 and are varieties since (D193); they
     * keep their shades (SpeciesShare::colour()).
     */
    public const SPECIES_COLOURS = [
        'alata', 'flava', 'leucophylla', 'minor', 'psittacina',
        'purpurea', 'purpurea_purpurea', 'purpurea_venosa', 'purpurea_montana', 'purpurea_rosea',
        'rubra', 'rubra_jonesii', 'alabamensis', 'rubra_alabamensis', 'oreophila',
    ];

    /** The plain colour of a species with no colour of its own (--species-other). */
    public const OTHER_COLOUR = 'other';

    /**
     * The short name of each species in the short line, by its key
     * (option_items.system_key), as the owner gave them (D160, item 14;
     * docs/FILL_IN_WORDS.md section 4). A species with no key, or a key not
     * here, shows its full label. The six forms retired by 0051 keep theirs,
     * for a plant that may still have one; as varieties their short names are
     * Variety::SHORT_NAMES.
     */
    public const SHORT_NAMES = [
        'alata'             => 'Alata',
        'flava'             => 'Flava',
        'leucophylla'       => 'Leuco.',
        'minor'             => 'Minor',
        'psittacina'        => 'Psitt.',
        'purpurea'          => 'Purp.',
        'purpurea_purpurea' => 'P. Purpurea',
        'purpurea_venosa'   => 'P. Venosa',
        'purpurea_montana'  => 'P. Montana',
        'purpurea_rosea'    => 'P. Rosea',
        'rubra'             => 'Rubra',
        'rubra_jonesii'     => 'R. Jonesii',
        'alabamensis'       => 'R. Alabamensis',
        'oreophila'         => 'Oreo.',
    ];

    /** The gap between two parts of the bar, in hundredths of its length. */
    private const BAR_GAP = 0.6;

    /**
     * @param list<SpeciesShare> $shares in the order of the species list, then of the variety list (no variety first)
     */
    public function __construct(
        public readonly ?HybridClass $class,
        public readonly array $shares
    ) {
    }

    /** Nothing recorded: no class and no share. */
    public function isEmpty(): bool
    {
        return $this->class === null && $this->shares === [];
    }

    /**
     * The species in the shares, each once, in list order: two varieties of
     * one species are one species.
     *
     * @return list<int>
     */
    public function speciesIds(): array
    {
        return array_values(array_unique(array_map(static fn (SpeciesShare $share): int => $share->species->id, $this->shares)));
    }

    /**
     * How the class contradicts the species in the shares, as a sentence, or
     * null when it does not or one of them is not recorded
     * (HybridClass::contradiction()). A warning only: the class stays as the
     * grower chose it (D159, D205).
     */
    public function classContradiction(): ?string
    {
        if ($this->class === null || $this->shares === []) {
            return null;
        }
        $names = [];
        foreach ($this->shares as $share) {
            $names[$share->species->id] = $share->species->name;
        }

        return $this->class->contradiction(array_values($names), $this->total());
    }

    /** The shares added up, rounded as they are stored (two decimals). */
    public function total(): float
    {
        return round(array_sum(array_map(static fn (SpeciesShare $share): float => $share->percent, $this->shares)), 2);
    }

    /** What the shares leave of 100, or 0.0 when no share is recorded at all. */
    public function unknownPercent(): float
    {
        return $this->shares === [] ? 0.0 : max(0.0, round(100 - $this->total(), 2));
    }

    /**
     * The makeup in one line: "Two-species hybrid: Flava 50%, Purpurea var. Venosa 50%".
     * With only a class, "Pure Species"; with only shares, the shares; the
     * part of 100 the shares leave reads "Unknown 25%". Empty for an empty makeup.
     */
    public function line(): string
    {
        $parts = array_map(static fn (SpeciesShare $share): string => $share->label(), $this->shares);
        if ($this->unknownPercent() > 0) {
            $parts[] = 'Unknown ' . self::formatPercent($this->unknownPercent()) . '%';
        }
        $shares = implode(', ', $parts);

        return match (true) {
            $this->class === null => $shares,
            $shares === ''        => $this->class->label(),
            default               => $this->class->label() . ': ' . $shares,
        };
    }

    /**
     * The coloured parts of the bar, left to right, on a bar 100 long: where
     * each starts, how long it is drawn (a thin gap is left after it), and
     * which colour it takes (SpeciesShare::colour()). A species keeps its colour
     * on every plant and whatever the list's order. The unknown part is not
     * drawn: the bar's own background shows there.
     *
     * @return list<array{x: float, width: float, colour: string}> colour: a key of SPECIES_COLOURS, or OTHER_COLOUR
     */
    public function barParts(): array
    {
        $parts = [];
        $start = 0.0;
        foreach ($this->shares as $share) {
            $parts[] = [
                'x'      => round($start, 2),
                // A very small share is still drawn as a sliver.
                'width'  => round(max($share->percent - self::BAR_GAP, self::BAR_GAP / 2), 2),
                'colour' => $share->colour(),
            ];
            $start += $share->percent;
        }

        return $parts;
    }

    /**
     * The shares in short, for the Makeup column of the Plants list:
     * "Flava 50, P. Venosa 50", and "Unknown 25" for what the shares leave of
     * 100. Each share goes by its short name (SpeciesShare::shortName()). The class is not
     * here: the list shows it as a pill. Empty when no share is recorded.
     */
    public function shortLine(): string
    {
        $parts = array_map(
            static fn (SpeciesShare $share): string => $share->shortName() . ' ' . self::formatPercent($share->percent),
            $this->shares
        );
        if ($this->unknownPercent() > 0) {
            $parts[] = 'Unknown ' . self::formatPercent($this->unknownPercent());
        }

        return implode(', ', $parts);
    }

    /** "Leucophylla" → "Leuco.", by the species' key (SHORT_NAMES); its full label when it has no short name. */
    public static function shortName(Species $species): string
    {
        return self::SHORT_NAMES[$species->key ?? ''] ?? $species->name;
    }

    /** A share without needless zeros: 50, 12.5, 33.33. */
    public static function formatPercent(float $percent): string
    {
        return rtrim(rtrim(number_format($percent, 2, '.', ''), '0'), '.');
    }
}
