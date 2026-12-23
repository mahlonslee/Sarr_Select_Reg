<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Users\User;

/**
 * Rules for a plant's makeup: its hybrid class and its species shares (D159,
 * answer c), each share with its variety when known (D193).
 *
 * - Everything is optional. The class is chosen, never worked out from the
 *   shares, and either can be recorded without the other.
 * - The form sends the shares as rows: a species, a variety of that species
 *   or none, and a share. A share is a number above 0 and up to 100, with at
 *   most two decimals. A row with nothing in it is no share.
 * - A variety must belong to its row's species. A plant may hold one species
 *   twice with different varieties (Purpurea var. Venosa 25%, var. Montana
 *   25%), never the same species and variety twice.
 * - A plant's shares may total less than 100 (the rest shows as "Unknown"),
 *   never more.
 * - "Pure Species" cannot have two species in its shares; two varieties of
 *   one species are still one species. That is the only thing refused between
 *   the class and the shares; a hybrid class that contradicts them is saved,
 *   with a warning (PlantMakeup::classContradiction(), D205).
 * - A retired species or variety stays on the plants that have it, and can be
 *   changed or taken off there, but is not offered for a plant that does not
 *   have it.
 * - Every change is in the plant's history with the old and the new value,
 *   under the share's name ("species_share:Purpurea var. Venosa"). When only
 *   a share's variety changes (one share of a species goes and one of the
 *   same species and the same size comes), that is one row under the
 *   species: "species_share:Alata", "no variety" → "var. Nigropurpurea"
 *   (R3-11). A change of species, or of size, stays two rows.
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

    /** The fewest rows the form shows, and how many empty ones follow a plant's shares. */
    public const MIN_ROWS = 4;
    public const SPARE_ROWS = 2;

    /** The most rows read from one form; more is not a makeup. */
    private const MAX_ROWS = 40;

    public function __construct(
        private readonly Database $db,
        private readonly PlantMakeupRepository $makeups,
        private readonly ChangeLog $changeLog
    ) {
    }

    /** The makeup on record for a plant; empty when nothing is recorded. */
    public function of(int $plantId): PlantMakeup
    {
        return self::makeup($this->makeups->species(), $this->makeups->varieties(), $this->makeups->classOf($plantId), $this->makeups->sharesOf($plantId));
    }

    /**
     * The makeups of several plants at once, for the Plants list: four
     * queries in all (the species and variety lists, the classes, the shares).
     *
     * @param list<int> $plantIds
     * @return array<int, PlantMakeup> plant id => its makeup (empty when nothing is recorded)
     */
    public function ofPlants(array $plantIds): array
    {
        $stored = $this->makeups->ofPlants($plantIds);
        $species = $plantIds === [] ? [] : $this->makeups->species();
        $varieties = $plantIds === [] ? [] : $this->makeups->varieties();
        $makeups = [];
        foreach ($plantIds as $plantId) {
            $makeups[$plantId] = self::makeup($species, $varieties, $stored['classes'][$plantId] ?? null, $stored['shares'][$plantId] ?? []);
        }

        return $makeups;
    }

    /**
     * Every species of the list, retired ones included, in the list's order.
     *
     * @return list<Species>
     */
    public function allSpecies(): array
    {
        return $this->makeups->species();
    }

    /**
     * Every variety of the list, retired ones included, in the list's order.
     *
     * @return list<Variety>
     */
    public function allVarieties(): array
    {
        return $this->makeups->varieties();
    }

    /**
     * A makeup from what is stored: the shares in the order of the species
     * list, and within one species in the order of the variety list (no
     * variety first).
     *
     * @param list<Species>     $species   the whole species list
     * @param list<Variety>     $varieties the whole variety list
     * @param list<StoredShare> $stored
     */
    private static function makeup(array $species, array $varieties, ?string $class, array $stored): PlantMakeup
    {
        $varietyById = [];
        foreach ($varieties as $variety) {
            $varietyById[$variety->id] = $variety;
        }
        $shares = [];
        foreach ($species as $one) {
            foreach ($stored as $row) {
                if ($row->speciesId === $one->id) {
                    $shares[] = new SpeciesShare($one, $row->percent, $row->varietyId === null ? null : ($varietyById[$row->varietyId] ?? null));
                }
            }
        }

        return new PlantMakeup($class === null ? null : HybridClass::from($class), self::inListOrder($shares, $varieties));
    }

    /**
     * Shares in the order of the species list, then the variety list.
     *
     * @param list<SpeciesShare> $shares already in species order
     * @param list<Variety>      $varieties
     * @return list<SpeciesShare>
     */
    private static function inListOrder(array $shares, array $varieties): array
    {
        $place = [];
        foreach ($varieties as $index => $variety) {
            $place[$variety->id] = $index + 1;
        }
        $speciesPlace = [];
        foreach ($shares as $share) {
            $speciesPlace[$share->species->id] ??= count($speciesPlace);
        }
        usort($shares, static fn (SpeciesShare $a, SpeciesShare $b): int => [$speciesPlace[$a->species->id], $place[$a->variety?->id ?? 0] ?? 0]
            <=> [$speciesPlace[$b->species->id], $place[$b->variety?->id ?? 0] ?? 0]);

        return $shares;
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
     * The varieties a form offers, in list order: every variety in use, and a
     * retired one only when the plant already has a share with it.
     *
     * @param PlantMakeup $current the plant's makeup on record (empty for a new plant)
     * @return list<Variety>
     */
    public function varietiesOffered(PlantMakeup $current): array
    {
        $held = array_map(static fn (SpeciesShare $share): ?int => $share->variety?->id, $current->shares);

        return array_values(array_filter(
            $this->makeups->varieties(),
            static fn (Variety $variety): bool => $variety->isActive || in_array($variety->id, $held, true)
        ));
    }

    /**
     * A makeup as the form's values (the opposite of read()): one row per
     * share, then empty rows up to the form's count (rowCount()).
     *
     * @return array{class: string, rows: list<array{species: string, variety: string, percent: string}>}
     */
    public static function toFormInput(PlantMakeup $makeup): array
    {
        $rows = [];
        foreach ($makeup->shares as $held) {
            $rows[] = [
                'species' => (string) $held->species->id,
                'variety' => $held->variety === null ? '' : (string) $held->variety->id,
                'percent' => PlantMakeup::formatPercent($held->percent),
            ];
        }

        return ['class' => $makeup->class?->value ?? '', 'rows' => $rows];
    }

    /** How many rows the form shows for this many filled ones. */
    public static function rowCount(int $filled): int
    {
        return max(self::MIN_ROWS, $filled + self::SPARE_ROWS);
    }

    /**
     * Check a submitted makeup. Problems use the keys makeup.class,
     * makeup.row.<n>.species, makeup.row.<n>.variety, makeup.row.<n>.percent
     * and makeup.total, so they never clash with the form's other fields.
     *
     * @param mixed       $raw     the submitted makeup[...] values: class, rows[n][species|variety|percent]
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

        $species = [];
        foreach ($this->speciesOffered($current) as $one) {
            $species[(string) $one->id] = $one;
        }
        $varieties = [];
        foreach ($this->varietiesOffered($current) as $one) {
            $varieties[(string) $one->id] = $one;
        }

        $rows = is_array($raw['rows'] ?? null) ? array_slice($raw['rows'], 0, self::MAX_ROWS, true) : [];
        $shares = [];
        foreach ($rows as $n => $row) {
            $row = is_array($row) ? $row : [];
            $text = static fn (string $name): string => is_string($row[$name] ?? null) ? trim($row[$name]) : '';
            [$speciesId, $varietyId, $percentText] = [$text('species'), $text('variety'), $text('percent')];
            if ($speciesId === '' && $varietyId === '' && $percentText === '') {
                continue;
            }
            $key = 'makeup.row.' . $n . '.';

            $one = $species[$speciesId] ?? null;
            if ($one === null) {
                $errors[$key . 'species'] = $speciesId === ''
                    ? 'Choose the species of this share, or empty the row.'
                    : 'Choose one of the species in the list.';
                continue;
            }
            $variety = null;
            if ($varietyId !== '') {
                $variety = $varieties[$varietyId] ?? null;
                if ($variety === null || $variety->speciesId !== $one->id) {
                    $errors[$key . 'variety'] = 'Choose a variety of ' . $one->name . ', or "No variety recorded".';
                    continue;
                }
            }
            try {
                $percent = self::percentFrom($percentText);
            } catch (\InvalidArgumentException $error) {
                $errors[$key . 'percent'] = $error->getMessage();
                continue;
            }
            if ($percent === null) {
                $errors[$key . 'percent'] = 'Type this share, such as 50. To take a share off, choose no species.';
                continue;
            }
            $share = new SpeciesShare($one, $percent, $variety);
            if (isset($shares[$share->slot()])) {
                $errors[$key . 'species'] = $share->name() . ' is in another row too; put its whole share in one row.';
                continue;
            }
            $shares[$share->slot()] = $share;
        }

        $makeup = new PlantMakeup($class, self::inListOrder(self::inSpeciesOrder(array_values($shares)), $this->makeups->varieties()));
        if ($makeup->total() > 100) {
            $errors['makeup.total'] = 'The shares add up to ' . PlantMakeup::formatPercent($makeup->total())
                . '%. They may total less than 100 (the rest shows as "Unknown"), but not more.';
        }
        if ($class === HybridClass::PureSpecies && count($makeup->speciesIds()) > 1) {
            $errors['makeup.class'] = 'A pure species has one species in its shares. Choose a hybrid class, or keep one species.';
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return $makeup;
    }

    /**
     * Save a checked makeup (from read()) and log what changed: the class as
     * its words, each share as "50%" under its name. Runs inside the caller's
     * transaction when there is one.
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

            $before = self::bySlot($old);
            $after = self::bySlot($new);
            $varietyChanges = self::varietyChanges($before, $after);
            foreach ($before + $after as $slot => $either) {
                $was = isset($before[$slot]) ? $before[$slot]->percent : null;
                $now = isset($after[$slot]) ? $after[$slot]->percent : null;
                if ($was === $now) {
                    continue;
                }
                if ($now === null) {
                    $this->makeups->deleteShare($plantId, $either->species->id, $either->variety?->id);
                } else {
                    $this->makeups->saveShare($plantId, $either->species->id, $either->variety?->id, $now);
                }
                $changed = true;

                if (isset($varietyChanges[$slot])) {
                    // The share's old slot logs the one row of a change of variety.
                    $this->log($actor, $plantId, 'species_share:' . $either->species->name, self::varietyText($either), self::varietyText($after[$varietyChanges[$slot]]));
                } elseif (!in_array($slot, $varietyChanges, true)) {
                    $this->log($actor, $plantId, 'species_share:' . $either->name(), self::percentText($was), self::percentText($now));
                }
            }

            return $changed;
        });
    }

    /**
     * Shares in the order of the species list.
     *
     * @param list<SpeciesShare> $shares
     * @return list<SpeciesShare>
     */
    private function inSpeciesOrder(array $shares): array
    {
        $ordered = [];
        foreach ($this->makeups->species() as $one) {
            foreach ($shares as $share) {
                if ($share->species->id === $one->id) {
                    $ordered[] = $share;
                }
            }
        }

        return $ordered;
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

    /** @return array<string, SpeciesShare> SpeciesShare::slot() => share */
    private static function bySlot(PlantMakeup $makeup): array
    {
        $shares = [];
        foreach ($makeup->shares as $share) {
            $shares[$share->slot()] = $share;
        }

        return $shares;
    }

    /**
     * The shares whose variety alone changed (R3-11): for each species, when
     * exactly one of its shares goes and exactly one comes, of the same size,
     * the share that went => the share that came. Anything else (a change of
     * size, or two varieties of a species changed at once) is not paired,
     * and logs as shares taken off and added.
     *
     * @param array<string, SpeciesShare> $before slot => share, as on record
     * @param array<string, SpeciesShare> $after  slot => share, as saved
     * @return array<string, string> old slot => new slot
     */
    private static function varietyChanges(array $before, array $after): array
    {
        $gone = [];
        $come = [];
        foreach (array_diff_key($before, $after) as $slot => $share) {
            $gone[$share->species->id][] = $slot;
        }
        foreach (array_diff_key($after, $before) as $slot => $share) {
            $come[$share->species->id][] = $slot;
        }

        $pairs = [];
        foreach ($gone as $speciesId => $slots) {
            if (count($slots) !== 1 || count($come[$speciesId] ?? []) !== 1) {
                continue;
            }
            $oldSlot = $slots[0];
            $newSlot = $come[$speciesId][0];
            if ($before[$oldSlot]->percent === $after[$newSlot]->percent) {
                $pairs[$oldSlot] = $newSlot;
            }
        }

        return $pairs;
    }

    /** "var. Venosa", or "no variety", for the change log. */
    private static function varietyText(SpeciesShare $share): string
    {
        return $share->variety === null ? 'no variety' : $share->variety->inName();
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
