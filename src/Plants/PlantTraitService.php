<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Users\User;

/**
 * Rules for a plant's traits (D159, answer d).
 *
 * - Everything is optional: each trait of the list is one of the seven choices
 *   of TraitState, or not recorded.
 * - The traits are the choices of a list an Admin keeps. A retired trait
 *   stays on the plants that have it, and can be changed or taken off there,
 *   but is not offered for a plant that does not have it.
 * - A trait occurs in some species (PlantTrait::$speciesIds, D193). A trait
 *   can be newly recorded on a plant only when it occurs in a species of the
 *   plant's makeup, or the makeup has no species recorded. A trait already
 *   recorded is never refused or hidden for that reason, whatever the species.
 * - Nothing is worked out: a carrier is a carrier because someone said so.
 * - Every change is in the plant's history with the old and the new value in
 *   words.
 *
 * Who may change a plant, and a Moderator's reason on someone else's record,
 * are PlantService's rules: it calls read() with its other checks and save()
 * inside its own transaction, as it does for the makeup and custom fields.
 */
final class PlantTraitService
{
    private const ENTITY = 'plant';

    public function __construct(
        private readonly Database $db,
        private readonly PlantTraitRepository $traits,
        private readonly ChangeLog $changeLog
    ) {
    }

    /**
     * The traits of a plant: every trait in use, and a retired one only when
     * the plant has it recorded, each with what is recorded for it.
     */
    public function of(int $plantId): PlantTraits
    {
        return self::traitsFrom($this->traits->traits(), $this->traits->statesOf($plantId));
    }

    /**
     * The traits of several plants at once, for the Plants list: two queries
     * in all (the trait list, the states).
     *
     * @param list<int> $plantIds
     * @return array<int, PlantTraits> plant id => its traits, as of() gives them
     */
    public function ofPlants(array $plantIds): array
    {
        $stored = $this->traits->statesOfPlants($plantIds);
        $list = $plantIds === [] ? [] : $this->traits->traits();
        $traits = [];
        foreach ($plantIds as $plantId) {
            $traits[$plantId] = self::traitsFrom($list, $stored[$plantId] ?? []);
        }

        return $traits;
    }

    /**
     * Every trait of the list, retired ones included, in the list's order:
     * the choices of the Plants list's trait filter.
     *
     * @return list<PlantTrait>
     */
    public function allTraits(): array
    {
        return $this->traits->traits();
    }

    /**
     * A plant's traits from what is stored.
     *
     * @param list<PlantTrait>   $list   the whole trait list
     * @param array<int, string> $stored trait id => stored state
     */
    private static function traitsFrom(array $list, array $stored): PlantTraits
    {
        $applying = [];
        $states = [];
        foreach ($list as $trait) {
            if (isset($stored[$trait->id])) {
                $states[$trait->id] = TraitState::from($stored[$trait->id]);
            }
            if ($trait->isActive || isset($stored[$trait->id])) {
                $applying[] = $trait;
            }
        }

        return new PlantTraits($applying, $states);
    }

    /** The traits of a plant that does not exist yet: every trait in use, nothing recorded. */
    public function none(): PlantTraits
    {
        $inUse = array_filter($this->traits->traits(), static fn (PlantTrait $trait): bool => $trait->isActive);

        return new PlantTraits(array_values($inUse), []);
    }

    /**
     * A plant's traits as the form's values (the opposite of read()).
     *
     * @return array<int, string> trait id => the chosen state's value
     */
    public static function toFormInput(PlantTraits $traits): array
    {
        return array_map(static fn (TraitState $state): string => $state->value, $traits->states);
    }

    /**
     * Check the submitted traits. A problem uses the key traits.<trait id>,
     * so it never clashes with the form's other fields.
     *
     * @param mixed       $raw        the submitted traits[trait id] values: a state's value, or '' for "Not recorded"
     * @param PlantTraits $current    the plant's traits on record (none() for a new plant)
     * @param list<int>   $speciesIds the species of the makeup being saved with them (PlantMakeup::speciesIds())
     * @throws ValidationException
     */
    public function read(mixed $raw, PlantTraits $current, array $speciesIds = []): PlantTraits
    {
        $raw = is_array($raw) ? $raw : [];
        $errors = [];
        $states = [];

        // Only the traits the form offered are read; anything else sent is ignored.
        foreach ($current->traits as $trait) {
            $chosen = is_string($raw[$trait->id] ?? null) ? trim($raw[$trait->id]) : '';
            if ($chosen === '') {
                continue;
            }
            $state = TraitState::tryFrom($chosen);
            if ($state === null) {
                $errors['traits.' . $trait->id] = 'Choose one of the choices in the list, or leave it at "' . TraitState::NOT_RECORDED . '".';
                continue;
            }
            if ($current->stateOf($trait) === null && !$trait->appliesTo($speciesIds)) {
                $errors['traits.' . $trait->id] = $trait->name . ' is not currently listed for the species of this plant\'s makeup. Leave it at "'
                    . TraitState::NOT_RECORDED . '", or add the species first.';
                continue;
            }
            $states[$trait->id] = $state;
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return new PlantTraits($current->traits, $states);
    }

    /**
     * Save checked traits (from read()) and log what changed, each trait as
     * "trait:Lidless" with the old and the new choice in words. Runs inside
     * the caller's transaction when there is one.
     *
     * @return bool true when anything changed
     */
    public function save(User $actor, int $plantId, PlantTraits $new): bool
    {
        return $this->db->transaction(function () use ($actor, $plantId, $new): bool {
            $old = $this->of($plantId);
            $changed = false;

            // $new came from read() against these same traits, so every trait it holds is among them.
            foreach ($old->traits as $trait) {
                $was = $old->stateOf($trait);
                $now = $new->stateOf($trait);
                if ($was === $now) {
                    continue;
                }
                if ($now === null) {
                    $this->traits->deleteState($plantId, $trait->id);
                } else {
                    $this->traits->saveState($plantId, $trait->id, $now->value);
                }
                $this->changeLog->record($actor->id, 'edit', self::ENTITY, $plantId, 'trait:' . $trait->name, $was?->label(), $now?->label());
                $changed = true;
            }

            return $changed;
        });
    }
}
