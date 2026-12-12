<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

/**
 * What is known of a plant for one trait (D159, answer d).
 *
 * The seven choices are fixed here, as the hybrid classes are in HybridClass,
 * because the header pill depends on knowing which is which. The values are
 * what plant_traits.state stores (and its CHECK lists, 0046). A trait with no
 * state on a plant reads "Not recorded" (NOT_RECORDED).
 *
 * Each choice's words carry the share of the trait's gene it stands for, as
 * the owner counts it (D163, item 9): 200% homozygous, 100% heterozygous,
 * 66%, 50% or 25% possibly heterozygous, 0% not present. "Not present" is a
 * finding ("looked into: it does not have it"), not the same as "Not
 * recorded" (nothing said).
 */
enum TraitState: string
{
    case Shows = 'shows';
    case Carrier = 'carrier';
    case Possible66 = 'possible_66';
    case Possible50 = 'possible_50';
    case Possible25 = 'possible_25';
    case NotPresent = 'not_present';
    case Unsure = 'unsure';

    /** What a page and the form say for a trait with no state. */
    public const NOT_RECORDED = 'Not recorded';

    /** The words shown on pages, in the form and in the change log: the owner's (D160, item 9; D163; D164). */
    public function label(): string
    {
        return match ($this) {
            self::Shows      => 'Homozygous (200%)',
            self::Carrier    => 'Heterozygous (Het., 100%)',
            self::Possible66 => '66% pHet.',
            self::Possible50 => '50% pHet.',
            self::Possible25 => '25% pHet.',
            self::NotPresent => 'Not present (0%)',
            self::Unsure     => '? (Unsure)',
        };
    }

    /**
     * The words of the header pill for a trait in this state, or null when
     * the state earns no pill: "Anthocyanin-free" for a plant that shows the
     * trait, "Lidless Het." for a carrier (the "Het." of its label). A possible carrier, "Not
     * present" and "Unsure" are in the Traits card only, so the header never
     * states a chance as a fact, nor lists what a plant lacks.
     */
    public function pillLabel(string $traitName): ?string
    {
        return match ($this) {
            self::Shows   => $traitName,
            self::Carrier => $traitName . ' Het.',
            default       => null,
        };
    }
}
