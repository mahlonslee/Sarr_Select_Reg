<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Core\Text;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Users\User;

/**
 * Rules for the other names of a plant (D227, the accepted design "Other
 * names"): the names it is also known by, beside the one chosen for it.
 *
 * - Each has a kind (OtherNameKind) and may have a short note. It is stored
 *   without quotation marks, as every name is (D166). The page says "Also
 *   known as", never "synonym", which means something else for a cultivar.
 * - They are edited on the plant's Edit form, so whoever may edit the plant
 *   may add, change and take off names (D19), and a Moderator or Admin on
 *   someone else's plant gives one reason for the whole form (D61).
 *   PlantService asks both; it calls read() with its other checks and save()
 *   inside its transaction.
 * - A plant has each name once, and never its own name as an other name: when
 *   it is renamed to one of its other names, that one is taken off the list.
 * - Renaming a plant offers to keep the old name as an earlier name (D227,
 *   which amends D30). A change of marks, capitals or spaces only is not a
 *   rename.
 * - Another plant may have the same name; the person saving is told (D20).
 *   Other names do not count for the rule that a name is used once from
 *   Cultivar upward (CultivarNameRule, D105); a reviewer sees the clash.
 * - A merge gives the record that is kept the names of the one merged away
 *   (D229, which amends D30); PlantRemovalService calls takeOver().
 * - A name taken off is deleted; the plant's history keeps what it said.
 */
final class PlantOtherNameService
{
    private const ENTITY = 'plant';

    /** The most other names the form saves for one plant; a plant that has more keeps them. */
    public const MAX_NAMES = 20;

    public const NOTE_MAX = 100;

    /** Empty rows the form shows after the names a plant has. */
    private const EMPTY_ROWS = 2;

    public function __construct(
        private readonly PlantOtherNameRepository $names,
        private readonly PlantRepository $plants,
        private readonly ChangeLog $changeLog
    ) {
    }

    /** @return list<PlantOtherName> in the order they were added */
    public function of(int $plantId): array
    {
        return $this->names->of($plantId);
    }

    /**
     * The other names of several plants at once, in one query.
     *
     * @param list<int> $plantIds
     * @return array<int, list<PlantOtherName>> plant id => names; a plant without one is left out
     */
    public function ofPlants(array $plantIds): array
    {
        return $this->names->ofPlants($plantIds);
    }

    /**
     * The other names the plant will have after its edit form is saved.
     *
     * @param array<string, mixed> $input  other_names[n][name|kind|note], or none for "leave them as they are";
     *                                     keep_old_name, ticked to keep the name the plant has now if it changes
     * @param Plant                $plant  the plant as it is before the edit
     * @param string|null          $newKey PlantName::key() of the name it is about to have
     * @return list<PlantOtherName>
     * @throws ValidationException with errors under other_names.row.<n>.name|kind|note and other_names
     */
    public function read(array $input, Plant $plant, ?string $newKey): array
    {
        $current = $this->names->of($plant->id);
        $raw = $input['other_names'] ?? null;
        $names = is_array($raw) ? self::fromRows($raw, $current, $newKey) : $current;

        $oldKey = PlantName::key($plant->name);
        if (!empty($input['keep_old_name']) && $plant->name !== null && $oldKey !== $newKey) {
            $names = self::with($names, new PlantOtherName((string) PlantName::plain($plant->name), OtherNameKind::Earlier));
        }

        return array_values(array_filter($names, static fn (PlantOtherName $name): bool => $name->key() !== $newKey));
    }

    /**
     * Make the plant's other names these, logging each one added, changed or
     * taken off. Call it inside the transaction of the edit.
     *
     * @param list<PlantOtherName> $names
     * @return bool true when anything changed
     */
    public function save(User $actor, int $plantId, array $names): bool
    {
        $before = self::byKey($this->names->of($plantId));
        $after = self::byKey($names);
        $changed = false;

        foreach ($before as $key => $old) {
            if (!isset($after[$key])) {
                $this->names->delete($plantId, $old->key());
                $this->log($actor, 'edit', $plantId, $old, null);
                $changed = true;
            }
        }
        foreach ($after as $key => $new) {
            $old = $before[$key] ?? null;
            if ($old === null) {
                $this->names->create($plantId, $new, $actor->id);
            } elseif (self::inWords($old) !== self::inWords($new)) {
                $this->names->update($plantId, $new);
            } else {
                continue;
            }
            $this->log($actor, 'edit', $plantId, $old, $new);
            $changed = true;
        }

        return $changed;
    }

    /**
     * Give the record a merge keeps the names of the one merged away, its own
     * name first, each as an earlier name. A name the kept record goes by
     * already is passed over. A name without a note says which record it was
     * of. MAX_NAMES is not asked here: a merge must not lose a name. Call it
     * inside the transaction of the merge.
     */
    public function takeOver(User $actor, Plant $from, Plant $kept): void
    {
        $names = $this->names->of($from->id);
        if ($from->name !== null) {
            array_unshift($names, new PlantOtherName((string) PlantName::plain($from->name), OtherNameKind::Earlier));
        }
        $has = self::byKey($this->names->of($kept->id));
        foreach ($names as $name) {
            $key = '=' . $name->key();
            if (isset($has[$key]) || $name->key() === PlantName::key($kept->name)) {
                continue;
            }
            $taken = new PlantOtherName($name->name, OtherNameKind::Earlier, $name->note ?? "name of {$from->code()}");
            $this->names->create($kept->id, $taken, $actor->id);
            $this->log($actor, 'merge', $kept->id, null, $taken, 'records merged');
            $has[$key] = $taken;
        }
    }

    /**
     * For the plants a search listed: the other names that hold the search
     * text, for those whose own name does not, so the list can say why the
     * plant is there.
     *
     * @param list<Plant> $plants
     * @param string|null $searchKey PlantListFilter::searchKey()
     * @return array<int, list<string>> plant id => names; the others are left out
     */
    public function foundBy(array $plants, ?string $searchKey): array
    {
        if ($searchKey === null || $searchKey === '') {
            return [];
        }
        $ids = [];
        foreach ($plants as $plant) {
            if (!str_contains((string) PlantName::key($plant->name), $searchKey)) {
                $ids[] = $plant->id;
            }
        }

        return $this->names->containing($ids, $searchKey);
    }

    /**
     * The other plants that go by one of this plant's names, where one of the
     * two has it as an other name. Two plants with the same main name are not
     * among them: that is PlantService::sameNamed().
     *
     * @return list<PlantNameClash> by plant
     */
    public function clashesOf(Plant $plant): array
    {
        $own = [];
        $mainKey = PlantName::key($plant->name);
        if ($mainKey !== null) {
            $own['=' . $mainKey] = (string) PlantName::plain($plant->name);
        }
        foreach ($this->names->of($plant->id) as $name) {
            $own['=' . $name->key()] = $name->name;
        }
        $keys = array_map(static fn (string $key): string => substr($key, 1), array_keys($own));

        $found = array_values(array_filter(
            $this->names->plantsWithNames($keys, $plant->id),
            static fn (array $row): bool => $row['is_other_name'] || $row['name_key'] !== $mainKey
        ));
        $others = $this->plants->findAll(array_values(array_unique(array_column($found, 'plant_id'))));

        return array_map(
            static fn (array $row): PlantNameClash => new PlantNameClash($own['=' . $row['name_key']], $others[$row['plant_id']], $row['is_other_name']),
            $found
        );
    }

    /**
     * The form values of a plant's other names (the opposite of read()).
     *
     * @param list<PlantOtherName> $names
     * @return list<array{name: string, kind: string, note: string}>
     */
    public static function toFormInput(array $names): array
    {
        return array_map(
            static fn (PlantOtherName $name): array => ['name' => $name->name, 'kind' => $name->kind->value, 'note' => (string) $name->note],
            $names
        );
    }

    /** How many rows the form shows for a plant with this many other names. */
    public static function rowCount(int $filled): int
    {
        return max($filled, min($filled + self::EMPTY_ROWS, self::MAX_NAMES));
    }

    /**
     * The names in the form's rows. A row whose name is empty is no name, so
     * emptying it takes the name off.
     *
     * @param array<mixed>         $raw
     * @param list<PlantOtherName> $current the names the plant has now
     * @return list<PlantOtherName>
     * @throws ValidationException
     */
    private static function fromRows(array $raw, array $current, ?string $newKey): array
    {
        $had = self::byKey($current);
        $names = [];
        $errors = [];
        foreach (array_values(array_filter($raw, 'is_array')) as $n => $row) {
            $text = static fn (string $part): string => is_string($row[$part] ?? null) ? $row[$part] : '';
            $name = PlantName::clean($text('name'));
            $note = Text::oneLine($text('note'));
            $kind = OtherNameKind::tryFrom($text('kind'));
            $at = "other_names.row.$n";
            if ($name === '') {
                if ($note !== '') {
                    $errors["$at.name"] = 'Type the name this note is about, or empty the note.';
                }
                continue;
            }
            $key = '=' . PlantName::key($name);
            if (mb_strlen($name) > PlantService::NAME_MAX) {
                $errors["$at.name"] = 'A name can be at most ' . PlantService::NAME_MAX . ' characters.';
            } elseif (isset($names[$key])) {
                $errors["$at.name"] = "\u{201C}{$name}\u{201D} is in the list twice.";
            } elseif ($key === '=' . $newKey && !isset($had[$key])) {
                $errors["$at.name"] = "\u{201C}{$name}\u{201D} is the plant's own name already.";
            }
            if ($kind === null) {
                $errors["$at.kind"] = 'Choose what kind of name it is.';
            }
            if (mb_strlen($note) > self::NOTE_MAX) {
                $errors["$at.note"] = 'A note can be at most ' . self::NOTE_MAX . ' characters.';
            }
            $names[$key] = new PlantOtherName($name, $kind ?? OtherNameKind::Earlier, $note === '' ? null : $note);
        }
        if (count($names) > max(self::MAX_NAMES, count($current))) {
            $errors['other_names'] = 'A plant can have at most ' . self::MAX_NAMES . ' other names.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return array_values($names);
    }

    /**
     * The list with this name added at its end, or as it is when it has the name.
     *
     * @param list<PlantOtherName> $names
     * @return list<PlantOtherName>
     */
    private static function with(array $names, PlantOtherName $name): array
    {
        return isset(self::byKey($names)['=' . $name->key()]) ? $names : [...$names, $name];
    }

    /**
     * The names by their key, each key after a "=", so that a name of digits
     * alone ("195") stays text as an array key.
     *
     * @param list<PlantOtherName> $names
     * @return array<string, PlantOtherName>
     */
    private static function byKey(array $names): array
    {
        $byKey = [];
        foreach ($names as $name) {
            $byKey['=' . $name->key()] = $name;
        }

        return $byKey;
    }

    private function log(User $actor, string $action, int $plantId, ?PlantOtherName $old, ?PlantOtherName $new, ?string $note = null): void
    {
        $this->changeLog->record($actor->id, $action, self::ENTITY, $plantId, 'other_name', self::inWords($old), self::inWords($new), $note);
    }

    /** "Evedine (different spelling)", as the change log keeps it. */
    private static function inWords(?PlantOtherName $name): ?string
    {
        return $name === null ? null : "{$name->name} ({$name->about()})";
    }
}
