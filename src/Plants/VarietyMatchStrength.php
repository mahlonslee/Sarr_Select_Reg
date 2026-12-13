<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

/**
 * How plainly a plant's name names a variety (D195), strongest first. The
 * Admin page sorts by it and says it in words; when a name names a share's
 * variety in more than one way, only the strongest way counts
 * (VarietyMatcher).
 */
enum VarietyMatchStrength: int
{
    /** The species, then the variety: "Flava Rubricorpora", "flava var. rubricorpora". */
    case WithSpecies = 1;

    /** "var." or "ssp." before the variety, without the species: "var. rubricorpora". */
    case AfterMarker = 2;

    /** The variety's word alone somewhere in the name: "Cuprea Gold". */
    case WordAlone = 3;

    /**
     * The group's name on the Admin page: the id of its heading and its value
     * in the address when more of its rows are shown (Core\ShowMore,
     * "?with_species=2"). Never changed, so a saved link keeps working.
     */
    public function sectionName(): string
    {
        return match ($this) {
            self::WithSpecies => 'with_species',
            self::AfterMarker => 'after_marker',
            self::WordAlone   => 'word_alone',
        };
    }

    /** The words shown on the Admin page and by the tool. */
    public function label(): string
    {
        return match ($this) {
            self::WithSpecies => 'Species and variety named together',
            self::AfterMarker => 'Named after "var." or "ssp."',
            self::WordAlone   => 'The word alone in the name',
        };
    }
}
