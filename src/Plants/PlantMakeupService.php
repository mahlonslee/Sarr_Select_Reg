<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Users\User;

/**
 * Rules for a plant's makeup: its hybrid class and its species shares (D159,
 * answer c).
 *
 * - Everything is optional. The class is chosen, never worked out from the
 *   shares, and either can be recorded without the other.
 * - A share is a number above 0 and up to 100, with at most two decimals. An
 *   empty box or 0 means the plant has no share of that species.
 * - A plant's shares may total less than 100 (the rest shows as "Unknown"),
 *   never more.
 * - "Pure Species" cannot have two species in its shares. That is the only
 *   check between the class and the shares.
 * - A retired species stays on the plants that have it, and can be changed or
 *   taken off there, but is not offered for a plant that does not have it.
 * - Every change is in the plant's history with the old and the new value.
 *
 * Who may change a plant, and a Moderator's reason on someone else's record,
 * are PlantService's rules: it calls read() with its other checks and save()
 * inside its own transaction, as it does for custom fields.
 */
final class PlantMakeupService
{
    private const ENTITY = 'plant';

    /** A share as typed: "50", "12.5", "12,5", with at most two decimals. */
    private const PERCENT_PATTERN = '/^\d{1,3}([.,]\d{1,2})?$/';

    public function __construct(
        private readonly Database $db,
        private readonly PlantMakeupRepository $makeups,
        private readonly ChangeLog $changeLog
    ) {
    }

    /** The makeup on record for a plant; empty when nothing is recorded. */
    public function of(int $plantId): PlantMakeup
    {
        return self::makeup($this->makeups->species(), $this->makeups->classOf($plantId), $this->makeups->sharesOf($plantId));
    }

    /**
     * The makeups of several plants at once, for the Plants list: three
     * queries in all (the species list, the classes, the shares).
     *
     * @param list<int> $plantIds
     * @return array<int, PlantMakeup> plant id => its makeup (empty when nothing is recorded)
     */
    public function ofPlants(array $plantIds): array
    {
        $stored = $this->makeups->ofPlants($plantIds);
        $species = $plantIds === [] ? [] : $this->makeups->species();
        $makeups = [];
        foreach ($plantIds as $plantId) {
            $makeups[$plantId] = self::makeup($species, $stored['classes'][$plantId] ?? null, $stored['shares'][$plantId] ?? []);
        }

        return $makeups;
    }

    /**
     * Every species of the list, retired ones included, in the list's order:
     * the choices of the Plants list's species filter.
     *
     * @return list<Species>
     */
    public function allSpecies(): array
    {
        return $this->makeups->species();
    }

    /**
     * A makeup from what is stored: the shares in the order of the species list.
     *
     * @param list<Species>      $species  the whole species list
     * @param array<int, float>  $percents species id => percent
     */
    private static function makeup(array $species, ?string $class, array $percents): PlantMakeup
    {
        $shares = [];
        foreach ($species as $one) {
            if (isset($percents[$one->id])) {
                $shares[] = new SpeciesShare($one, $percents[$one->id]);
            }
        }

        return new PlantMakeup($class === null ? null : HybridClass::from($class), $shares);
    }

    /**
     * The species a form offers, in list order: every species in use, and a
     * retired one only when the plant already has a share of it.
     *
     * @param PlantMakeup $current the plant's makeup on record (empty for a new plant)
     * @return list<Species>
     */
    public function speciesOffered(PlantMakeup $current): array
    {
        $held = array_map(static fn (SpeciesShare $share): int => $share->species->id, $current->shares);

        return array_values(array_filter(
            $this->makeups->species(),
            static fn (Species $species): bool => $species->isActive || in_array($species->id, $held, true)
        ));
    }

    /**
     * A makeup as the form's values (the opposite of read()).
     *
     * @return array{class: string, share: array<int, string>} share: species id => percent as text
     */
    public static function toFormInput(PlantMakeup $makeup): array
    {
        $share = [];
        foreach ($makeup->shares as $held) {
            $share[$held->species->id] = PlantMakeup::formatPercent($held->percent);
        }

        return ['class' => $makeup->class?->value ?? '', 'share' => $share];
    }

    /**
     * Check a submitted makeup. Problems use the keys makeup.class,
     * makeup.share.<species id> and makeup.total, so they never clash with
     * the form's other fields.
     *
     * @param mixed       $raw     the submitted makeup[...] values: class, share[species id]
     * @param PlantMakeup $current the plant's makeup on record (empty for a new plant)
     * @throws ValidationException
     */
    public function read(mixed $raw, PlantMakeup $current): PlantMakeup
    {
        $raw = is_array($raw) ? $raw : [];
        $errors = [];

        $chosen = is_string($raw['class'] ?? null) ? trim($raw['class']) : '';
        $class = HybridClass::tryFrom($chosen);
        if ($chosen !== '' && $class === null) {
            $errors['makeup.class'] = 'Choose one of the classes in the list, or leave it empty.';
        }

        $typed = is_array($raw['share'] ?? null) ? $raw['share'] : [];
        $shares = [];
        // Only the species the form offered are read; anything else sent is ignored.
        foreach ($this->speciesOffered($current) as $species) {
            $text = is_string($typed[$species->id] ?? null) ? $typed[$species->id] : '';
            try {
                $percent = self::percentFrom($text);
            } catch (\InvalidArgumentException $error) {
                $errors['makeup.share.' . $species->id] = $error->getMessage();
                continue;
            }
            if ($percent !== null) {
                $shares[] = new SpeciesShare($species, $percent);
            }
        }

        $makeup = new PlantMakeup($class, $shares);
        if ($makeup->total() > 100) {
            $errors['makeup.total'] = 'The shares add up to ' . PlantMakeup::formatPercent($makeup->total())
                . '%. They may total less than 100 (the rest shows as "Unknown"), but not more.';
        }
        if ($class === HybridClass::PureSpecies && count($shares) > 1) {
            $errors['makeup.class'] = 'A pure species has one species in its shares. Choose a hybrid class, or keep one share.';
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return $makeup;
    }

    /**
     * Save a checked makeup (from read()) and log what changed: the class as
     * its words, each share as "50%". Runs inside the caller's transaction
     * when there is one.
     *
     * @return bool true when anything changed
     */
    public function save(User $actor, int $plantId, PlantMakeup $new): bool
    {
        return $this->db->transaction(function () use ($actor, $plantId, $new): bool {
            $old = $this->of($plantId);
            $changed = false;

            if ($new->class !== $old->class) {
                $this->makeups->saveClass($plantId, $new->class?->value);
                $this->log($actor, $plantId, 'hybrid_class', $old->class?->label(), $new->class?->label());
                $changed = true;
            }

            $before = self::bySpecies($old);
            $after = self::bySpecies($new);
            foreach ($before + $after as $speciesId => $either) {
                $was = isset($before[$speciesId]) ? $before[$speciesId]->percent : null;
                $now = isset($after[$speciesId]) ? $after[$speciesId]->percent : null;
                if ($was === $now) {
                    continue;
                }
                if ($now === null) {
                    $this->makeups->deleteShare($plantId, $speciesId);
                } else {
                    $this->makeups->saveShare($plantId, $speciesId, $now);
                }
                $this->log($actor, $plantId, 'species_share:' . $either->species->name, self::percentText($was), self::percentText($now));
                $changed = true;
            }

            return $changed;
        });
    }

    /**
     * A typed share as a number, or null for an empty box or 0 (no share).
     *
     * @throws \InvalidArgumentException with the message for the form
     */
    private static function percentFrom(string $text): ?float
    {
        // "50 %" is what a grower may well type.
        $text = trim(rtrim(trim($text), '%'));
        if ($text === '') {
            return null;
        }
        if (preg_match(self::PERCENT_PATTERN, $text) !== 1) {
            throw new \InvalidArgumentException('Type a number from 0 to 100, with at most two decimals, such as 50 or 12.5.');
        }
        $percent = (float) str_replace(',', '.', $text);
        if ($percent > 100) {
            throw new \InvalidArgumentException('A share cannot be more than 100.');
        }

        return $percent > 0 ? $percent : null;
    }

    /** @return array<int, SpeciesShare> species id => share */
    private static function bySpecies(PlantMakeup $makeup): array
    {
        $shares = [];
        foreach ($makeup->shares as $share) {
            $shares[$share->species->id] = $share;
        }

        return $shares;
    }

    private static function percentText(?float $percent): ?string
    {
        return $percent === null ? null : PlantMakeup::formatPercent($percent) . '%';
    }

    private function log(User $actor, int $plantId, string $field, ?string $old, ?string $new): void
    {
        $this->changeLog->record($actor->id, 'edit', self::ENTITY, $plantId, $field, $old, $new);
    }
}
