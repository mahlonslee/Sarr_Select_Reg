<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\Text;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Users\User;

/**
 * Rules for the other names of species, varieties and hybrids (D228, the
 * accepted design "Other names"):
 *
 * - They belong to Admins, as the species and variety lists do. Everyone reads
 *   them: on Browse by classification, on About, on the page of a plant whose
 *   makeup a hybrid name fits, and over the Plants list when a search text is
 *   one of them.
 * - Each says who uses the name, because sources do not agree. The same name
 *   may be there once for each source.
 * - A name is of a species or a variety, or of the hybrid of two different
 *   species. It never changes a plant's name, class or makeup.
 * - A name removed is deleted; the change log keeps what it said.
 */
final class ClassificationNameService
{
    private const ENTITY = 'classification_name';

    public const NAME_MAX = 100;
    public const SOURCE_MAX = 200;
    public const NOTE_MAX = 200;

    public function __construct(
        private readonly Database $db,
        private readonly ClassificationNameRepository $names,
        private readonly PlantMakeupService $makeups,
        private readonly ChangeLog $changeLog
    ) {
    }

    /** Every name on record, in the order they were added. */
    public function all(): ClassificationNames
    {
        $species = $this->makeups->allSpecies();
        $varieties = $this->makeups->allVarieties();
        $places = array_flip(array_map(static fn (Species $one): int => $one->id, $species));

        $names = [];
        foreach ($this->names->all() as $row) {
            $item = ClassificationItem::withId((int) $row['item_id'], $species, $varieties);
            $with = $row['with_item_id'] === null ? null : ClassificationItem::withId((int) $row['with_item_id'], $species, $varieties);
            if ($item === null || ($row['with_item_id'] !== null && $with === null)) {
                continue; // the integrity check reports it
            }
            if ($with !== null && $places[$with->species->id] < $places[$item->species->id]) {
                [$item, $with] = [$with, $item]; // in the order of the species list, as the pairs are written
            }
            $names[] = new ClassificationName(
                (int) $row['id'],
                (string) $row['name'],
                (string) $row['source'],
                $row['note'] === null ? null : (string) $row['note'],
                $item,
                $with
            );
        }

        return new ClassificationNames($names);
    }

    /** @throws HttpException 404 */
    public function find(int $id): ClassificationName
    {
        foreach ($this->all()->names as $name) {
            if ($name->id === $id) {
                return $name;
            }
        }

        throw HttpException::notFound('That name is not on record.');
    }

    /**
     * @param array<string, string> $input name, item, with, source, note
     * @throws ValidationException|HttpException
     */
    public function add(User $admin, array $input): void
    {
        self::guardAdmin($admin);
        $this->db->transaction(function () use ($admin, $input): void {
            $id = $this->names->create($this->validated($input, null), $admin->id);
            $this->changeLog->record($admin->id, 'create', self::ENTITY, $id, 'name', null, self::inWords($this->find($id)));
        });
    }

    /**
     * @param array<string, string> $input as for add()
     * @return bool true when anything changed
     * @throws ValidationException|HttpException
     */
    public function update(User $admin, int $id, array $input): bool
    {
        self::guardAdmin($admin);

        return $this->db->transaction(function () use ($admin, $id, $input): bool {
            $before = self::inWords($this->find($id));
            $this->names->update($id, $this->validated($input, $id));
            $after = self::inWords($this->find($id));
            if ($after === $before) {
                return false;
            }
            $this->changeLog->record($admin->id, 'edit', self::ENTITY, $id, 'name', $before, $after);

            return true;
        });
    }

    /** @throws HttpException */
    public function remove(User $admin, int $id): void
    {
        self::guardAdmin($admin);
        $this->db->transaction(function () use ($admin, $id): void {
            $name = $this->find($id);
            $this->names->delete($id);
            $this->changeLog->record($admin->id, 'delete', self::ENTITY, $id, 'name', self::inWords($name), null);
        });
    }

    /**
     * The form values of a name on record (the opposite of validated()).
     *
     * @return array<string, string>
     */
    public static function toFormInput(ClassificationName $name): array
    {
        return [
            'name'   => $name->name,
            'item'   => (string) $name->item->id(),
            'with'   => $name->with === null ? '' : (string) $name->with->id(),
            'source' => $name->source,
            'note'   => (string) $name->note,
        ];
    }

    /**
     * The species and varieties a name can be of, each species followed by its varieties.
     *
     * @return list<ClassificationItem>
     */
    public function choices(): array
    {
        $varieties = $this->makeups->allVarieties();
        $choices = [];
        foreach ($this->makeups->allSpecies() as $species) {
            if ($species->becameVariety()) {
                continue;
            }
            $choices[] = new ClassificationItem($species);
            foreach ($varieties as $variety) {
                if ($variety->speciesId === $species->id) {
                    $choices[] = new ClassificationItem($species, $variety);
                }
            }
        }

        return $choices;
    }

    /**
     * @param array<string, string> $input
     * @return array<string, string|int|null> the table columns
     * @throws ValidationException
     */
    private function validated(array $input, ?int $exceptId): array
    {
        $errors = [];
        // Not NameMarks::strip(): a source's own marks are part of what it says; keyOf() ignores them.
        $name = Text::oneLine($input['name'] ?? '');
        $source = Text::oneLine($input['source'] ?? '');
        $note = Text::oneLine($input['note'] ?? '');
        if (ClassificationName::keyOf($name) === '') {
            $errors['name'] = 'Type the name, such as "Sarracenia × moorei".';
        } elseif (mb_strlen($name) > self::NAME_MAX) {
            $errors['name'] = 'The name can be at most ' . self::NAME_MAX . ' characters.';
        }
        if ($source === '' || mb_strlen($source) > self::SOURCE_MAX) {
            $errors['source'] = 'Say who uses this name (up to ' . self::SOURCE_MAX . ' characters).';
        } elseif (str_starts_with($source, ',')) {
            $errors['source'] = 'Start with who uses the name; the part before the first comma is shown on the pages.';
        }
        if (mb_strlen($note) > self::NOTE_MAX) {
            $errors['note'] = 'The note can be at most ' . self::NOTE_MAX . ' characters.';
        }

        $item = $this->choice($input['item'] ?? '');
        $with = $this->choice($input['with'] ?? '');
        if ($item === null) {
            $errors['item'] = 'Choose the species or variety.';
        } elseif ($with === null && ($input['with'] ?? '') !== '') {
            $errors['with'] = 'Choose a species or variety from the list, or leave it empty.';
        } elseif ($with !== null && $with->species->id === $item->species->id) {
            $errors['with'] = 'A hybrid name is for two different species.';
        }
        if ($errors !== [] || $item === null) {
            throw new ValidationException($errors);
        }

        $ids = $with === null ? [$item->id(), null] : [min($item->id(), $with->id()), max($item->id(), $with->id())];
        if ($this->names->isTaken(ClassificationName::keyOf($name), $ids[0], $ids[1], $source, $exceptId)) {
            throw new ValidationException(['name' => 'This name is on record already, for the same plants and from the same source.']);
        }

        return [
            'name'         => $name,
            'name_key'     => ClassificationName::keyOf($name),
            'item_id'      => $ids[0],
            'with_item_id' => $ids[1],
            'source'       => $source,
            'note'         => $note === '' ? null : $note,
        ];
    }

    private function choice(string $id): ?ClassificationItem
    {
        return ctype_digit($id)
            ? ClassificationItem::withId((int) $id, $this->makeups->allSpecies(), $this->makeups->allVarieties())
            : null;
    }

    /** "Sarracenia jonesii = Rubra var. Jonesii (Kew, …; a species)", as the change log keeps it. */
    private static function inWords(ClassificationName $name): string
    {
        return "{$name->name} = {$name->meaning()} ({$name->source}" . ($name->note === null ? '' : "; {$name->note}") . ')';
    }

    private static function guardAdmin(User $actor): void
    {
        if (!$actor->isAdmin()) {
            throw HttpException::forbidden('Only Admins can change the other names of species, varieties and hybrids.');
        }
    }
}
