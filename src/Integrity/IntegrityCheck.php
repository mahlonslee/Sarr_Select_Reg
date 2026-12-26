<?php

declare(strict_types=1);

namespace SarrSelectReg\Integrity;

use PDO;
use Pdo\Sqlite;
use SarrSelectReg\Backups\SnapshotDatabase;
use SarrSelectReg\Core\RecordCode;
use SarrSelectReg\Crosses\ParentName;
use SarrSelectReg\Cultivars\Cultivar;
use SarrSelectReg\Cultivars\CultivarLink;
use SarrSelectReg\Fields\RecordType;
use SarrSelectReg\Photos\PhotoSubject;
use SarrSelectReg\Plants\ClassificationName;
use SarrSelectReg\Plants\Generation;
use SarrSelectReg\Plants\HybridClass;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\PlantMakeup;
use SarrSelectReg\Plants\PlantName;
use SarrSelectReg\Plants\Species;
use SarrSelectReg\Plants\Stage;

/**
 * A report-only check of the data: links between records that do not hold,
 * values the code does not know, and photo rows and photo files that do not
 * match (D161 point 13; REVIEW_QUEUE_PLAN.md item 2.2). Run by
 * tools/check-integrity.php.
 *
 * The database is opened READ-ONLY (D161 point 13 allows this one tool to
 * open the real database that way; everything else goes through
 * tools\migrate.php). Nothing here writes to the database or the photo
 * folder, and nothing is repaired: each check only returns what it found.
 *
 * A new check is one more private method returning an IntegrityFinding,
 * added to the list in run().
 */
final class IntegrityCheck
{
    /**
     * The table each kind of record is kept in, for the links that are not
     * REFERENCES (photos.entity_type / entity_id and field_values.record_id
     * point at a row of a table named by another column).
     */
    private const TABLES = [
        'directional_cross' => 'directional_crosses',
        'seed_cross'        => 'seed_crosses',
        'growout'           => 'growouts',
        'plant'             => 'plants',
        'grower_copy'       => 'grower_copies',
        'report'            => 'reports',
    ];

    /** The columns that hold a value of Plants\Stage, as table => columns. */
    private const STAGE_COLUMNS = [
        'plants'              => ['stage'],
        'plant_stage_history' => ['from_stage', 'to_stage'],
        'stage_requests'      => ['from_stage', 'to_stage'],
    ];

    private function __construct(
        private readonly Sqlite $db,
        private readonly SnapshotDatabase $snapshot,
        private readonly string $photoFolder,
    ) {
    }

    /**
     * Open a database file read-only, with the folder its photo files are in.
     *
     * @throws \RuntimeException when the file does not exist
     * @throws \PDOException     when it is not a database
     */
    public static function open(string $databasePath, string $photoFolder): self
    {
        if (!is_file($databasePath)) {
            // Opening a missing file read-only fails anyway; say it plainly.
            throw new \RuntimeException('No database file at ' . $databasePath);
        }
        $db = new Sqlite('sqlite:' . $databasePath, null, null, [
            Sqlite::ATTR_OPEN_FLAGS      => Sqlite::OPEN_READONLY,
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);

        return new self($db, SnapshotDatabase::open($databasePath), rtrim($photoFolder, '/\\'));
    }

    /**
     * Every check, in the order they are printed.
     *
     * @return list<IntegrityFinding>
     */
    public function run(): array
    {
        return [
            new IntegrityFinding('The database file (SQLite integrity check)', $this->snapshot->integrityProblems()),
            new IntegrityFinding('Links between records (every REFERENCES column)', $this->snapshot->brokenLinks()),
            $this->stageValues(),
            $this->generationValues(),
            $this->plantNames(),
            $this->otherNames(),
            $this->classificationNames(),
            $this->cultivars(),
            $this->cultivarPlants(),
            $this->photoSubjects(),
            $this->photoClones(),
            $this->mainPhotos(),
            $this->photoVoteCounts(),
            $this->fieldValues(),
            $this->makeupShares(),
            $this->makeupClasses(),
            $this->makeupTotals(),
            $this->traitSpecies(),
            ...$this->photoFiles(),
        ];
    }

    // ---- Values the code does not know --------------------------------------

    /** Stage columns holding a value that is not one of Plants\Stage. */
    private function stageValues(): IntegrityFinding
    {
        $known = array_map(static fn (Stage $stage): string => $stage->value, Stage::cases());
        $problems = [];

        foreach (self::STAGE_COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                $rows = $this->rows("SELECT id, $column AS value FROM $table WHERE $column NOT IN (" . $this->marks($known) . ") ORDER BY id", $known);
                foreach ($rows as $row) {
                    $problems[] = sprintf("%s row %d: %s is '%s', not a known stage", $table, $row['id'], $column, $row['value']);
                }
            }
        }

        return new IntegrityFinding('Stage values (Plants\Stage)', $problems);
    }

    /** Generations that are not one of Plants\Generation, on crosses and plants (D230). */
    private function generationValues(): IntegrityFinding
    {
        $title = 'Generations (Plants\Generation)';
        if ($this->rows("SELECT 1 FROM pragma_table_info('plants') WHERE name = 'generation'") === []) {
            return new IntegrityFinding($title, ['migration 0057 is not applied yet: run tools\\migrate.php first']);
        }
        $known = array_map(static fn (Generation $generation): string => $generation->value, Generation::cases());
        $problems = [];
        foreach (['directional_crosses', 'plants'] as $table) {
            foreach ($this->rows("SELECT id, generation FROM $table WHERE generation NOT IN (" . $this->marks($known) . ') ORDER BY id', $known) as $row) {
                $problems[] = sprintf("%s row %d: generation is '%s', not a known generation", $table, $row['id'], $row['generation']);
            }
        }

        return new IntegrityFinding($title, $problems);
    }

    /** Plants whose stored name or name_key is not the one Plants\PlantName gives for their stage (PlantNameCheck). */
    private function plantNames(): IntegrityFinding
    {
        return PlantNameCheck::finding($this->rows('SELECT ' . PlantNameCheck::COLUMNS . ' FROM plants ORDER BY id'));
    }

    /** Other names of plants that hold quotation marks, or whose name_key is not the one of their name (D227). */
    private function otherNames(): IntegrityFinding
    {
        $title = 'Other names of plants';
        if (!$this->tableExists('plant_other_names')) {
            return new IntegrityFinding($title, ['migration 0054 is not applied yet: run tools\\migrate.php first']);
        }
        $problems = [];
        foreach ($this->rows('SELECT plant_id, name, name_key FROM plant_other_names ORDER BY plant_id, id') as $row) {
            $where = RecordCode::format(Plant::CODE_PREFIX, (int) $row['plant_id']) . ": other name '{$row['name']}'";
            if (PlantName::plain($row['name']) !== $row['name']) {
                $problems[] = "$where has quotation marks or loose spaces";
            }
            if (PlantName::key($row['name']) !== $row['name_key']) {
                $problems[] = "$where: its name_key is '{$row['name_key']}', not '" . PlantName::key($row['name']) . "'";
            }
        }

        return new IntegrityFinding($title, $problems);
    }

    /**
     * Other names of species, varieties and hybrids whose name_key is not the
     * one of their name, or that name something that is no species or variety,
     * so that no page shows them (D228).
     */
    private function classificationNames(): IntegrityFinding
    {
        $title = 'Other names of species and hybrids';
        if (!$this->tableExists('classification_names')) {
            return new IntegrityFinding($title, ['migration 0055 is not applied yet: run tools\\migrate.php first']);
        }
        $listed = array_column($this->rows(
            "SELECT i.id FROM option_items i JOIN option_lists l ON l.id = i.list_id WHERE l.system_key IN ('species', 'varieties')"
        ), 'id');
        $problems = [];
        foreach ($this->rows('SELECT id, name, name_key, item_id, with_item_id FROM classification_names ORDER BY id') as $row) {
            $where = "name {$row['id']}, '{$row['name']}'";
            $key = ClassificationName::keyOf($row['name']);
            if ($key !== $row['name_key']) {
                $problems[] = "$where: its name_key is '{$row['name_key']}', not '$key'";
            }
            foreach (array_filter([$row['item_id'], $row['with_item_id']]) as $itemId) {
                if (!in_array($itemId, $listed, true)) {
                    $problems[] = "$where: choice $itemId is no species or variety";
                }
            }
        }

        return new IntegrityFinding($title, $problems);
    }

    /** Cultivar records whose compared names are not those of their names (D246). */
    private function cultivars(): IntegrityFinding
    {
        $title = 'Cultivar records and their name keys';
        if (!$this->tableExists('cultivars')) {
            return new IntegrityFinding($title, ['migration 0065 is not applied yet: run tools\\check-cultivar-move.php first']);
        }
        $problems = [];
        foreach ($this->rows('SELECT id, name, name_key, icps_name, icps_name_key FROM cultivars ORDER BY id') as $row) {
            $where = RecordCode::format(Cultivar::CODE_PREFIX, (int) $row['id']) . " '{$row['name']}'";
            if (PlantName::plain($row['name']) !== $row['name']) {
                $problems[] = "$where: its name has quotation marks or loose spaces";
            }
            foreach (['name' => PlantName::key($row['name']), 'icps_name' => $row['icps_name'] === null ? null : ParentName::key($row['icps_name'])] as $column => $key) {
                if ($row[$column . '_key'] !== $key) {
                    $problems[] = "$where: its {$column}_key is '" . $row[$column . '_key'] . "', not '$key'";
                }
            }
        }

        return new IntegrityFinding($title, $problems);
    }

    /**
     * Plants that are not in step with their cultivar (D247): from Cultivar
     * upward a plant is the confirmed plant of the cultivar with its clone
     * name, below it no plant is. Removed plants may differ.
     */
    private function cultivarPlants(): IntegrityFinding
    {
        $title = 'Plants and their cultivar';
        if (!$this->tableExists('cultivars')) {
            return new IntegrityFinding($title, ['migration 0065 is not applied yet: run tools\\check-cultivar-move.php first']);
        }
        $rows = $this->rows(
            'SELECT p.id, p.stage, p.clone_name, p.cultivar_link, c.id AS cultivar_id, c.name, c.name_key
               FROM plants p
               LEFT JOIN cultivars c ON c.id = p.cultivar_id
              WHERE p.deleted_at IS NULL
              ORDER BY p.id'
        );
        $problems = [];
        foreach ($rows as $row) {
            $stage = Stage::tryFrom((string) $row['stage']);
            if ($stage === null) {
                continue; // the stage check reports it
            }
            $where = RecordCode::format(Plant::CODE_PREFIX, (int) $row['id']) . " ({$stage->label()})";
            $isConfirmed = $row['cultivar_link'] === CultivarLink::Confirmed->value;
            $needsCultivar = $stage->rank() >= Stage::Cultivar->rank();
            if ($needsCultivar !== $isConfirmed) {
                $problems[] = $where . ($isConfirmed ? ' is confirmed as a cultivar, but is below Cultivar' : ' is not the confirmed plant of a cultivar');
            } elseif ($isConfirmed && PlantName::key($row['clone_name']) !== $row['name_key']) {
                $problems[] = "$where: its clone name is '{$row['clone_name']}', but its cultivar "
                    . RecordCode::format(Cultivar::CODE_PREFIX, (int) $row['cultivar_id']) . " is '{$row['name']}'";
            }
        }

        return new IntegrityFinding($title, $problems);
    }

    // ---- Links that are not REFERENCES ---------------------------------------

    /** Photos attached to a kind of record that does not exist, or to a missing record. */
    private function photoSubjects(): IntegrityFinding
    {
        $kinds = array_map(static fn (PhotoSubject $subject): string => $subject->value, PhotoSubject::cases());
        $problems = $this->missingTargets('photos', 'entity_type', 'entity_id', $kinds, 'photo');

        return new IntegrityFinding('Photos and the record each is attached to', $problems);
    }

    /** A photo's clone must be a clone of the collection record the photo belongs to. */
    private function photoClones(): IntegrityFinding
    {
        $rows = $this->rows(
            "SELECT ph.id, ph.clone_id, cl.grower_copy_id AS clone_copy, ph.entity_id AS photo_copy
               FROM photos ph
               JOIN grower_copy_clones cl ON cl.id = ph.clone_id
              WHERE ph.entity_type = 'grower_copy' AND cl.grower_copy_id <> ph.entity_id
              ORDER BY ph.id"
        );
        $problems = [];
        foreach ($rows as $row) {
            $problems[] = sprintf(
                'photo %d is on collection record %d but names clone %d, which belongs to collection record %d',
                $row['id'], $row['photo_copy'], $row['clone_id'], $row['clone_copy']
            );
        }

        return new IntegrityFinding('Photos and their clone', $problems);
    }

    /**
     * A plant's pinned main photo (plants.main_photo_id) must be one of that
     * plant's photos (of one of its collection records, or of a report on
     * one) and must not be taken down.
     */
    private function mainPhotos(): IntegrityFinding
    {
        $rows = $this->rows(
            "SELECT p.id, p.main_photo_id, ph.removed_at,
                    COALESCE(gc.plant_id, rgc.plant_id) AS photo_plant
               FROM plants p
               JOIN photos ph ON ph.id = p.main_photo_id
               LEFT JOIN grower_copies gc ON ph.entity_type = 'grower_copy' AND gc.id = ph.entity_id
               LEFT JOIN reports r ON ph.entity_type = 'report' AND r.id = ph.entity_id
               LEFT JOIN grower_copies rgc ON rgc.id = r.grower_copy_id
              ORDER BY p.id"
        );
        $problems = [];
        foreach ($rows as $row) {
            if ($row['photo_plant'] === null || (int) $row['photo_plant'] !== (int) $row['id']) {
                $problems[] = sprintf('plant %d: its main photo %d is not one of its own photos', $row['id'], $row['main_photo_id']);
            }
            if ($row['removed_at'] !== null) {
                $problems[] = sprintf('plant %d: its main photo %d was taken down', $row['id'], $row['main_photo_id']);
            }
        }

        return new IntegrityFinding('Main photos of plants', $problems);
    }

    /** photos.vote_count (0043) must equal the photo's rows in photo_votes. */
    private function photoVoteCounts(): IntegrityFinding
    {
        $rows = $this->rows(
            'SELECT ph.id, ph.vote_count, COUNT(v.photo_id) AS votes
               FROM photos ph
               LEFT JOIN photo_votes v ON v.photo_id = ph.id
              GROUP BY ph.id
             HAVING ph.vote_count <> COUNT(v.photo_id)
              ORDER BY ph.id'
        );
        $problems = [];
        foreach ($rows as $row) {
            $problems[] = sprintf('photo %d: its number of votes says %d, but it has %d', $row['id'], $row['vote_count'], $row['votes']);
        }

        return new IntegrityFinding('Photo vote numbers', $problems);
    }

    /** Custom-field values whose record does not exist. */
    private function fieldValues(): IntegrityFinding
    {
        $kinds = array_map(static fn (RecordType $type): string => $type->value, RecordType::cases());
        $problems = [];

        $unknown = $this->rows(
            sprintf('SELECT id, record_type FROM field_definitions WHERE record_type NOT IN (%s) ORDER BY id', $this->marks($kinds)),
            $kinds
        );
        foreach ($unknown as $row) {
            $problems[] = sprintf("custom field %d is for '%s', not a known kind of record", $row['id'], $row['record_type']);
        }

        foreach ($kinds as $kind) {
            $table = self::TABLES[$kind] ?? null;
            if ($table === null) {
                $problems[] = "the check does not know the table of '$kind' records: add it to IntegrityCheck::TABLES";
                continue;
            }
            $rows = $this->rows(
                "SELECT v.id, v.record_id FROM field_values v
                   JOIN field_definitions f ON f.id = v.field_id
                  WHERE f.record_type = ? AND v.record_id NOT IN (SELECT id FROM $table)
                  ORDER BY v.id",
                [$kind]
            );
            foreach ($rows as $row) {
                $problems[] = sprintf('custom-field value %d belongs to %s %d, which does not exist', $row['id'], $kind, $row['record_id']);
            }
        }

        return new IntegrityFinding('Custom-field values and their record', $problems);
    }

    // ---- Makeup and traits (D193) ----------------------------------------------

    /**
     * Species shares whose species is not a choice of the species list, whose
     * variety is not a choice of the variety list or belongs to another
     * species, or that still sit on one of the six forms that became
     * varieties in 0051 (Plants\Species::FORMS_MOVED_TO_VARIETIES).
     */
    private function makeupShares(): IntegrityFinding
    {
        $title = 'Species shares, their species and their variety';
        if (!$this->tableExists('trait_species')) {
            return new IntegrityFinding($title, ['migration 0051 is not applied yet: run tools\\migrate.php first']);
        }
        $problems = [];
        $rows = $this->rows(
            "SELECT s.plant_id, s.species_item_id, s.variety_item_id,
                    sl.system_key AS species_list, si.system_key AS species_key,
                    vl.system_key AS variety_list, v.parent_item_id AS variety_species
               FROM plant_species_shares s
               LEFT JOIN option_items si ON si.id = s.species_item_id
               LEFT JOIN option_lists sl ON sl.id = si.list_id
               LEFT JOIN option_items v ON v.id = s.variety_item_id
               LEFT JOIN option_lists vl ON vl.id = v.list_id
              ORDER BY s.plant_id, s.species_item_id"
        );
        foreach ($rows as $row) {
            $where = sprintf('plant %d, share of choice %d', $row['plant_id'], $row['species_item_id']);
            if ($row['species_list'] !== 'species') {
                $problems[] = "$where: that choice is not in the species list";
            } elseif (isset(Species::FORMS_MOVED_TO_VARIETIES[(string) $row['species_key']])) {
                $problems[] = "$where: '{$row['species_key']}' became a variety in 0051, so no share should be on it";
            }
            if ($row['variety_item_id'] === null) {
                continue;
            }
            if ($row['variety_list'] !== 'varieties') {
                $problems[] = sprintf('%s: variety %d is not in the variety list', $where, $row['variety_item_id']);
            } elseif ((int) $row['variety_species'] !== (int) $row['species_item_id']) {
                $problems[] = sprintf('%s: variety %d belongs to another species', $where, $row['variety_item_id']);
            }
        }

        return new IntegrityFinding($title, $problems);
    }

    /**
     * Plants whose hybrid class and species shares contradict each other
     * (HybridClass::contradiction(), the warning of the plant form, D205). A
     * grower may leave one so on purpose; it is listed to be looked at.
     * Removed plants are left out.
     */
    private function makeupClasses(): IntegrityFinding
    {
        $rows = $this->rows(
            'SELECT p.id, p.hybrid_class, i.label AS species, SUM(s.percent) AS percent
               FROM plants p
               JOIN plant_species_shares s ON s.plant_id = p.id
               JOIN option_items i ON i.id = s.species_item_id
              WHERE p.deleted_at IS NULL AND p.hybrid_class IS NOT NULL
              GROUP BY p.id, s.species_item_id
              ORDER BY p.id, i.sort_order, i.id'
        );
        $plants = [];
        foreach ($rows as $row) {
            $plants[(int) $row['id']]['class'] = (string) $row['hybrid_class'];
            $plants[(int) $row['id']]['shares'][(string) $row['species']] = (float) $row['percent'];
        }

        $problems = [];
        foreach ($plants as $id => ['class' => $class, 'shares' => $shares]) {
            $contradiction = HybridClass::tryFrom($class)?->contradiction(array_map('strval', array_keys($shares)), array_sum($shares));
            if ($contradiction !== null) {
                $problems[] = RecordCode::format(Plant::CODE_PREFIX, $id) . ': ' . $contradiction;
            }
        }

        return new IntegrityFinding('Hybrid class against the species shares', $problems);
    }

    /** Plants whose species shares add up to more than 100, which the form refuses (PlantMakeupService::read()). Removed plants are left out. */
    private function makeupTotals(): IntegrityFinding
    {
        $rows = $this->rows(
            'SELECT s.plant_id, ROUND(SUM(s.percent), 2) AS total
               FROM plant_species_shares s
               JOIN plants p ON p.id = s.plant_id
              WHERE p.deleted_at IS NULL
              GROUP BY s.plant_id
             HAVING ROUND(SUM(s.percent), 2) > 100
              ORDER BY s.plant_id'
        );

        return new IntegrityFinding('Species shares add up to 100 at most', array_map(
            static fn (array $row): string => sprintf(
                '%s: its shares add up to %s%%',
                RecordCode::format(Plant::CODE_PREFIX, (int) $row['plant_id']),
                PlantMakeup::formatPercent((float) $row['total'])
            ),
            $rows
        ));
    }

    /** trait_species rows whose trait is not in the trait list or whose species is not in the species list. */
    private function traitSpecies(): IntegrityFinding
    {
        $title = 'The species of each trait';
        if (!$this->tableExists('trait_species')) {
            return new IntegrityFinding($title, ['migration 0051 is not applied yet: run tools\\migrate.php first']);
        }
        $rows = $this->rows(
            "SELECT ts.trait_item_id, ts.species_item_id, tl.system_key AS trait_list, sl.system_key AS species_list
               FROM trait_species ts
               LEFT JOIN option_items t ON t.id = ts.trait_item_id
               LEFT JOIN option_lists tl ON tl.id = t.list_id
               LEFT JOIN option_items s ON s.id = ts.species_item_id
               LEFT JOIN option_lists sl ON sl.id = s.list_id
              ORDER BY ts.trait_item_id, ts.species_item_id"
        );
        $problems = [];
        foreach ($rows as $row) {
            if ($row['trait_list'] !== 'traits') {
                $problems[] = sprintf('trait_species: choice %d is not in the trait list', $row['trait_item_id']);
            }
            if ($row['species_list'] !== 'species') {
                $problems[] = sprintf('trait_species: trait %d names choice %d, which is not in the species list', $row['trait_item_id'], $row['species_item_id']);
            }
        }

        return new IntegrityFinding($title, $problems);
    }

    private function tableExists(string $table): bool
    {
        return $this->rows("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = ?", [$table]) !== [];
    }

    // ---- Photo files ---------------------------------------------------------

    /**
     * Photo rows whose files are missing, and files in the photo folder that
     * no row names or that belong to a photo taken down. Each photo is
     * <name>.jpg and <name>_thumb.jpg (Photos\PhotoStorage).
     *
     * @return array{0: IntegrityFinding, 1: IntegrityFinding}
     */
    private function photoFiles(): array
    {
        $onDisk = [];
        if (is_dir($this->photoFolder)) {
            foreach (scandir($this->photoFolder) ?: [] as $file) {
                if (is_file($this->photoFolder . '/' . $file)) {
                    $onDisk[$file] = true;
                }
            }
        }

        // A photo that was taken down keeps its row, but its files are
        // deleted (D50, migration 0020): it should have none.
        $missing = [];
        $leftOver = [];
        $named = [];
        foreach ($this->rows('SELECT id, file_name, removed_at FROM photos ORDER BY id') as $row) {
            foreach ([$row['file_name'] . '.jpg', $row['file_name'] . '_thumb.jpg'] as $file) {
                $named[$file] = true;
                if ($row['removed_at'] === null && !isset($onDisk[$file])) {
                    $missing[] = sprintf('photo %d: file %s is missing', $row['id'], $file);
                }
                if ($row['removed_at'] !== null && isset($onDisk[$file])) {
                    $leftOver[] = sprintf('file %s: photo %d was taken down, but the file is still there', $file, $row['id']);
                }
            }
        }

        $unlisted = [];
        foreach (array_keys($onDisk) as $file) {
            if (!isset($named[$file])) {
                $unlisted[] = "file $file: no photo row names it";
            }
        }
        $unlisted = [...$unlisted, ...$leftOver];

        if (!is_dir($this->photoFolder)) {
            array_unshift($missing, 'the photo folder does not exist: ' . $this->photoFolder);
        }

        return [
            new IntegrityFinding('Photo rows have their files', $missing),
            new IntegrityFinding('Files in the photo folder belong to a photo', $unlisted),
        ];
    }

    // ---- Helpers -------------------------------------------------------------

    /**
     * Rows of $table whose ($typeColumn, $idColumn) pair names a kind not in
     * $kinds, or a record that does not exist.
     *
     * @param list<string> $kinds
     * @return list<string>
     */
    private function missingTargets(string $table, string $typeColumn, string $idColumn, array $kinds, string $what): array
    {
        $problems = [];

        $unknown = $this->rows(
            sprintf('SELECT id, %s AS kind FROM %s WHERE %s NOT IN (%s) ORDER BY id', $typeColumn, $table, $typeColumn, $this->marks($kinds)),
            $kinds
        );
        foreach ($unknown as $row) {
            $problems[] = sprintf("%s %d is attached to '%s', not a known kind of record", $what, $row['id'], $row['kind']);
        }

        foreach ($kinds as $kind) {
            $target = self::TABLES[$kind];
            $rows = $this->rows(
                "SELECT id, $idColumn AS target FROM $table WHERE $typeColumn = ? AND $idColumn NOT IN (SELECT id FROM $target) ORDER BY id",
                [$kind]
            );
            foreach ($rows as $row) {
                $problems[] = sprintf('%s %d is attached to %s %d, which does not exist', $what, $row['id'], $kind, $row['target']);
            }
        }

        return $problems;
    }

    /**
     * "?, ?, ?" for a list of values.
     *
     * @param list<string> $values
     */
    private function marks(array $values): string
    {
        return implode(', ', array_fill(0, count($values), '?'));
    }

    /**
     * Table and column names in these queries come from this class's own
     * constants, never from input; values are bound as placeholders.
     *
     * @param list<string> $params
     * @return list<array<string, mixed>>
     */
    private function rows(string $sql, array $params = []): array
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);

        return $statement->fetchAll();
    }
}
