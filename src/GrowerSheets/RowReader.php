<?php

declare(strict_types=1);

namespace SarrSelectReg\GrowerSheets;

use SarrSelectReg\Core\PartialDate;
use SarrSelectReg\Plants\PlantMakeup;

/**
 * Turns the rows of a member's sheet into ReadRows, by the columns the member
 * matched (SheetAnswers). Reads and writes no records.
 *
 * - Every plant is a direct entry at Individual Plant Record. It has parents
 *   when the row names both; otherwise it is "Not from a recorded cross".
 * - A cell that cannot be read as what its column is (CellReader), one of two
 *   parents alone, and a trait its species does not have are left out of
 *   their fields. Their words go in the note, each on its own line behind
 *   the column's heading, and a remark tells the member. Nothing is lost and
 *   nothing is guessed (D233).
 * - One "Note" column is the note as written; with several, each part stands
 *   behind its heading.
 */
final class RowReader
{
    /** @var list<string> */
    private array $summary = [];

    /** @var list<string> */
    private array $remarks = [];

    /** @var list<string> lines of the note for words that have no other place */
    private array $kept = [];

    /** @var array<string, string> the cells of the row being read */
    private array $cells = [];

    /**
     * @param array<string, string> $receivedAsChoices key => label (Collections\ReceivedAs::choices())
     * @param PartialDate           $today             the date of a note whose row gives none
     */
    public function __construct(
        private readonly SheetTable $table,
        private readonly SheetAnswers $answers,
        private readonly ColumnTargets $targets,
        private readonly array $receivedAsChoices,
        private readonly PartialDate $today
    ) {
    }

    /** @return list<ReadRow> every row of the sheet, in order */
    public function all(): array
    {
        return array_map($this->read(...), array_keys($this->table->rows));
    }

    private function read(int $number): ReadRow
    {
        $this->cells = $this->table->rows[$number];
        $this->summary = $this->remarks = $this->kept = [];

        $name = $this->cell(ColumnTargets::NAME);
        $plant = ['name' => $name, 'breeder_code' => $this->said('Breeder code', $this->cell(ColumnTargets::BREEDER_CODE)), 'grows_it' => true]
            + $this->parents() + $this->generation() + $this->makeupAndTraits();
        $custom = $this->customFields();
        [$receipt, $received] = $this->receipt();
        $note = $this->note();

        return new ReadRow(
            number: $number,
            name: $name,
            plant: $plant,
            custom: $custom,
            receipt: $receipt,
            noteDate: ($received ?? $this->today)->toFormArray(),
            note: $note,
            isSeed: ($receipt['received_as'] ?? '') === 'seed',
            summary: $this->summary,
            remarks: $this->remarks
        );
    }

    /** @return array<string, mixed> no_cross, or both parents */
    private function parents(): array
    {
        $pod = $this->cell(ColumnTargets::POD_PARENT);
        $pollen = $this->cell(ColumnTargets::POLLEN_PARENT);
        if ($pod !== '' && $pollen !== '') {
            $this->said('Parents', $pod . ' × ' . $pollen);

            return ['pod_parent' => $pod, 'pollen_parent' => $pollen];
        }
        foreach ([ColumnTargets::POD_PARENT, ColumnTargets::POLLEN_PARENT] as $target) {
            if ($this->cell($target) !== '') {
                $this->keep($target, 'the other parent is not given, and a cross needs both');
            }
        }

        return ['no_cross' => true];
    }

    /**
     * The generation (D230). Which parent a backcross goes back to is not
     * read: a sheet has no usual column for it.
     *
     * @return array{generation: string}
     */
    private function generation(): array
    {
        $text = $this->cell(ColumnTargets::GENERATION);
        $generation = $text === '' ? null : CellReader::generation($text);
        if ($generation !== null) {
            $this->said('Generation', $generation->label());
        } elseif ($text !== '') {
            $this->keep(ColumnTargets::GENERATION, 'it is not one of the generations (F1, F2, BC1 and so on)');
        }

        return ['generation' => $generation->value ?? ''];
    }

    /** @return array{makeup: array{class: string, rows: list<array<string, string>>}, traits: array<int, string>} */
    private function makeupAndTraits(): array
    {
        $class = null;
        if ($this->cell(ColumnTargets::HYBRID_CLASS) !== '') {
            $class = CellReader::hybridClass($this->cell(ColumnTargets::HYBRID_CLASS));
            $class === null
                ? $this->keep(ColumnTargets::HYBRID_CLASS, 'it is not one of the classes')
                : $this->said('Class', $class->label());
        }

        $rows = [];
        $speciesIds = [];
        foreach ($this->targets->species as $species) {
            $key = ColumnTargets::speciesKey($species);
            if ($this->cell($key) === '') {
                continue;
            }
            $percent = CellReader::share($this->cell($key));
            if ($percent === null) {
                $this->keep($key, 'it is not a share from 0 to 100%');
            } elseif ($percent > 0) {
                $words = PlantMakeup::formatPercent($percent);
                $rows[] = ['species' => (string) $species->id, 'variety' => '', 'percent' => $words];
                $speciesIds[] = $species->id;
                $this->said($species->name, $words . '%');
            }
        }

        $traits = [];
        foreach ($this->targets->traits as $trait) {
            $key = ColumnTargets::traitKey($trait);
            if ($this->cell($key) === '') {
                continue;
            }
            $state = CellReader::traitState($this->cell($key));
            if ($state === null) {
                $this->keep($key, 'it does not say Homozygous, Het., a percentage, No or "?"');
            } elseif (!$trait->appliesTo($speciesIds)) {
                $this->keep($key, 'the trait is not listed for the species of this plant');
            } else {
                $traits[$trait->id] = $state->value;
                $this->said($trait->name, $state->label());
            }
        }

        return ['makeup' => ['class' => $class->value ?? '', 'rows' => $rows], 'traits' => $traits];
    }

    /** @return array<string, string> field key => text */
    private function customFields(): array
    {
        $values = [];
        foreach ($this->answers->matches as $target) {
            $field = ColumnTargets::customFieldOf($target);
            if ($field !== null && $this->cell($target) !== '') {
                $values[$field] = $this->said((string) $this->targets->find($target)?->label, $this->cell($target));
            }
        }

        return $values;
    }

    /** @return array{0: array<string, mixed>, 1: ?PartialDate} the collection record's boxes, and the date received */
    private function receipt(): array
    {
        $from = $this->said('Received from', $this->cell(ColumnTargets::FROM_NAME));

        $dateText = $this->cell(ColumnTargets::DATE_RECEIVED);
        $date = $dateText === '' ? null : CellReader::date($dateText, $this->answers->dayFirst);
        if ($date !== null) {
            $this->said('Received', $date->format());
        } elseif ($dateText !== '') {
            $this->keep(ColumnTargets::DATE_RECEIVED, 'it could not be read as a date');
        }

        $asText = $this->cell(ColumnTargets::RECEIVED_AS);
        $as = $asText === '' ? null : CellReader::receivedAs($asText, $this->receivedAsChoices);
        if ($as !== null) {
            $this->said('Received as', $this->receivedAsChoices[$as]);
        } elseif ($asText !== '') {
            $this->keep(ColumnTargets::RECEIVED_AS, 'it is not one of the choices (' . implode(', ', $this->receivedAsChoices) . ')');
        }

        $countText = $this->cell(ColumnTargets::NUMBER_RECEIVED);
        $count = $countText === '' ? null : CellReader::number($countText);
        if ($count !== null) {
            $this->said('Number received', (string) $count);
        } elseif ($countText !== '') {
            $this->keep(ColumnTargets::NUMBER_RECEIVED, 'it is not a whole number from 1');
        }

        if ($from === '' && $date === null && $as === null && $count === null) {
            return [[], null];
        }

        return [[
            'acquired_date'   => $date?->toFormArray() ?? [],
            'from_name'       => $from,
            // A new record shows its holder (D40), and does not show the source until its holder says so (D159).
            'show_holder'     => '1',
            'received_as'     => $as ?? '',
            'number_received' => (string) $count,
        ], $date];
    }

    private function note(): string
    {
        $columns = $this->answers->columnsOf(ColumnTargets::NOTES);
        $lines = [];
        foreach ($columns as $column) {
            $text = $this->cells[$column] ?? '';
            if ($text !== '') {
                $lines[] = count($columns) === 1 ? $text : $this->table->headings[$column] . ': ' . $text;
            }
        }
        $note = implode("\n", [...$lines, ...$this->kept]);
        $this->said('Note', $note);

        return $note;
    }

    /** The cell of the column matched to a target; '' for an empty cell or no such column. */
    private function cell(string $target): string
    {
        $column = $this->answers->columnOf($target);

        return $column === null ? '' : ($this->cells[$column] ?? '');
    }

    /** Add a value to the summary, unless it is empty; returns it. */
    private function said(string $label, string $value): string
    {
        if ($value !== '') {
            $this->summary[] = $label . ': ' . $value;
        }

        return $value;
    }

    /** Keep the words of a cell in the note instead of its field, and say why. */
    private function keep(string $target, string $why): void
    {
        $heading = $this->table->headings[(string) $this->answers->columnOf($target)];
        $text = $this->cell($target);
        $this->kept[] = $heading . ' in the sheet: "' . $text . '"';
        $this->remarks[] = $heading . ' "' . $text . '" goes in the note: ' . $why . '.';
    }
}
