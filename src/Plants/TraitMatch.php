<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

/**
 * How the Plants list's trait filter reads a trait (D159, answer i): plants
 * that show it, plants recorded as carriers of it, or either; or plants
 * recorded as not having it at all ("Not present (0%)", D164).
 *
 * By default only the two states that earn a pill count (TraitState::Shows
 * and TraitState::Carrier): a possible carrier is a chance, not a fact, so
 * the filter lists it only when asked to, with "possible carriers too"
 * (D160, item 18), which widens "carries" to the 66%, 50% and 25% possible
 * carriers. "Not present" is listed only when asked for by itself, and
 * "Unsure" is never listed.
 * The values are what the address holds (?trait_is=shows).
 */
enum TraitMatch: string
{
    case Either = 'either';
    case Shows = 'shows';
    case Carries = 'carries';
    case CarriesOrPossible = 'carries_possible';
    case NotPresent = 'not_present';

    /** The words of the choice in the filter: "shows or carries". */
    public function label(): string
    {
        return match ($this) {
            self::Either            => 'shows or carries',
            self::Shows             => 'shows',
            self::Carries           => 'carries',
            self::CarriesOrPossible => 'carries (possible carriers too)',
            self::NotPresent        => 'not present (0%)',
        };
    }

    /**
     * The trait states this choice lists.
     *
     * @return list<TraitState>
     */
    public function states(): array
    {
        return match ($this) {
            self::Either            => [TraitState::Shows, TraitState::Carrier],
            self::Shows             => [TraitState::Shows],
            self::Carries           => [TraitState::Carrier],
            self::CarriesOrPossible => [
                TraitState::Carrier, TraitState::Possible66, TraitState::Possible50, TraitState::Possible25,
            ],
            self::NotPresent        => [TraitState::NotPresent],
        };
    }

    /** How the list's summary names it: "showing or carrying Lidless". */
    public function describe(string $traitName): string
    {
        return match ($this) {
            self::Either            => 'showing or carrying ' . $traitName,
            self::Shows             => 'showing ' . $traitName,
            self::Carries           => 'carrying ' . $traitName,
            self::CarriesOrPossible => 'carrying or possibly carrying ' . $traitName,
            self::NotPresent        => 'recorded as not having ' . $traitName,
        };
    }
}
