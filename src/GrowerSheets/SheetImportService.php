<?php

declare(strict_types=1);

namespace SarrSelectReg\GrowerSheets;

use SarrSelectReg\Collections\ReceivedAs;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\PartialDate;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Import\SheetSource;
use SarrSelectReg\Reports\ReportVisibility;
use SarrSelectReg\Users\User;

/**
 * Importing a spreadsheet of a member's own plants (D233 to D235):
 *
 * - A member imports for themselves only: every record is made in their name
 *   and put in their collection. Who may is ImportAccess.
 * - One import at a time. What was uploaded and answered waits in a draft
 *   (SheetDraftRepository) until the import is made, cancelled or expires.
 * - Matching the columns ends with a rehearsal: every row is really written,
 *   as a new plant, and all of it is undone. So the problems shown are the
 *   ones the site's own rules find, not a second set of rules.
 * - A row that may be a plant recorded already (PlantMatcher), or that has the
 *   name of a row above it, is left out unless the member chooses (D234).
 *   Seed is never the same plant as another record (D163, D165).
 * - The import makes all the chosen rows or none, and only what the member
 *   was shown on the confirm page (SheetPlan::mark()).
 */
final class SheetImportService
{
    public function __construct(
        private readonly Database $db,
        private readonly ImportAccess $access,
        private readonly SheetDraftRepository $drafts,
        private readonly ColumnTargets $targets,
        private readonly PlantNameRepository $plantNames,
        private readonly RowWriter $writer,
        private readonly ReceivedAs $receivedAs
    ) {
    }

    /** The member's import in progress, or null. Expired ones are deleted first. */
    public function draftOf(User $member): ?SheetDraft
    {
        $this->drafts->deleteExpired();

        return $this->drafts->find($member->id);
    }

    /**
     * Read an uploaded file and start an import with it, beginning with its largest sheet.
     *
     * @param list<array{name: string, path: string, error: int, size: int}> $uploads Core\Request::uploads()
     * @throws ValidationException under 'sheet'
     */
    public function upload(User $member, array $uploads): void
    {
        $this->access->require($member);
        $file = $uploads[0] ?? throw new ValidationException(['sheet' => 'Choose a file.']);
        if ($file['error'] !== UPLOAD_ERR_OK) {
            throw new ValidationException(['sheet' => in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                ? 'The file is too large.'
                : 'The file did not arrive whole. Please try again.']);
        }

        try {
            $tables = SheetFileReader::read($file['path']);
        } catch (UnreadableSheet $problem) {
            throw new ValidationException(['sheet' => $problem->getMessage()]);
        }
        $largest = array_reduce(
            $tables,
            static fn (SheetTable $a, SheetTable $b): SheetTable => count($b->rows) > count($a->rows) ? $b : $a,
            $tables[0]
        );
        $source = SheetSource::ofFile($file['path'], $largest->name);
        $name = mb_substr(mb_scrub($file['name']), 0, 100);

        $this->db->transaction(fn () => $this->drafts->start(
            $member->id,
            new SheetSource($source->fingerprint, $name === '' ? 'Spreadsheet' : $name, $largest->name),
            $tables
        ));
    }

    /** @throws ValidationException under 'sheet_name' */
    public function useSheet(User $member, SheetDraft $draft, string $sheetName): void
    {
        $this->access->require($member);
        if (SheetDraft::named($draft->tables, $sheetName) === null) {
            throw new ValidationException(['sheet_name' => 'Choose one of the sheets in the file.']);
        }
        $this->drafts->useSheet($member->id, $sheetName);
    }

    /**
     * Keep which column is what, and rehearse the import.
     *
     * @param array<mixed> $matches column => target key, as the form sent it; '' for a column left out
     * @throws ValidationException under 'match', 'match.<column>' and 'notes'
     */
    public function matchColumns(User $member, SheetDraft $draft, array $matches, bool $dayFirst, string $noteVisibility): void
    {
        $this->access->require($member);
        $errors = [];
        $matched = $this->matchedColumns($draft->table(), $matches, $errors);
        $visibility = ReportVisibility::tryFrom($noteVisibility);
        if ($visibility === null || $visibility === ReportVisibility::Draft) {
            $errors['notes'] = 'Say who can read the notes.';
        }
        if ($errors !== [] || $visibility === null) {
            throw new ValidationException($errors);
        }

        $answers = new SheetAnswers($matched, $dayFirst, $visibility);
        $problems = $this->rehearse($member, $draft->source, $this->rowsOf($draft->table(), $answers), $visibility);
        $this->drafts->saveAnswers($member->id, $answers, $problems);
    }

    /**
     * Every row with what the check finds now. Null while the columns are not
     * matched, or when an Admin has since retired something a column was
     * matched to: then they are matched again. Only reads.
     */
    public function planOf(User $member, SheetDraft $draft): ?SheetPlan
    {
        if ($draft->answers === null || !$this->allOnOffer($draft->answers->matches)) {
            return null;
        }

        $matcher = new PlantMatcher($this->plantNames->all($member->id));
        $firstWithName = [];
        $checked = [];
        foreach ($this->rowsOf($draft->table(), $draft->answers) as $row) {
            $name = PlantMatcher::compared($row->name);
            $isComparable = $name !== '' && !$row->isSeed;
            $checked[] = new CheckedRow(
                $row,
                $draft->problems[$row->number] ?? null,
                $this->writer->importedBefore($draft->source, $row),
                $isComparable ? $matcher->matching($row->name) : [],
                $isComparable ? ($firstWithName[$name] ?? null) : null,
                $draft->choices[$row->number] ?? null
            );
            if ($isComparable) {
                $firstWithName[$name] ??= $row->number;
            }
        }

        return new SheetPlan($checked);
    }

    /**
     * Keep what the member chose for the rows.
     *
     * @param array<mixed> $choices row number => RowChoice value, as the form sent it
     * @throws ValidationException under 'choice.<row number>'
     */
    public function choose(User $member, SheetPlan $plan, array $choices): void
    {
        $this->access->require($member);
        $errors = [];
        $kept = [];
        $addedByRow = [];
        foreach ($plan->rows as $row) {
            $number = $row->row->number;
            $chosen = $choices[$number] ?? null;
            if (!$row->canBeImported() || $chosen === null) {
                continue;
            }
            if (!is_string($chosen) || !isset($row->options()[$chosen])) {
                $errors['choice.' . $number] = 'Choose one from the list.';
                continue;
            }
            $kept[$number] = $chosen;
            $plantId = RowChoice::tryFrom($chosen)?->existingPlantId();
            if ($plantId !== null && isset($addedByRow[$plantId])) {
                $errors['choice.' . $number] = 'Row ' . $addedByRow[$plantId] . ' adds this plant already, and a plant is in a collection once. Leave one of the two out.';
            } elseif ($plantId !== null) {
                $addedByRow[$plantId] = $number;
            }
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $this->drafts->saveChoices($member->id, $kept);
    }

    /**
     * Make every chosen row, or none, and end the import.
     *
     * @param string $mark SheetPlan::mark() of the plan the member confirmed
     * @return SheetPlan what was made
     * @throws RowNotImported when the site's rules refuse a row, or what would be made is no longer what was confirmed
     */
    public function import(User $member, string $mark): SheetPlan
    {
        $this->access->require($member);

        return $this->db->transaction(function () use ($member, $mark): SheetPlan {
            // Read again here: a second press of the button finds no draft, and nothing is made twice.
            $draft = $this->drafts->find($member->id);
            $plan = $draft === null ? null : $this->planOf($member, $draft);
            if ($draft?->answers === null || $plan === null) {
                throw new RowNotImported('There is no import to confirm. If you pressed the button twice, the plants are in your collection.');
            }
            if (!hash_equals($plan->mark(), $mark)) {
                throw new RowNotImported('Something changed since you looked. Please check the rows again; nothing was imported.');
            }
            foreach ($plan->toImport() as $row) {
                try {
                    $this->writer->write($member, $row->row, $row->choice, $draft->source, $draft->answers->noteVisibility);
                } catch (ValidationException $refused) {
                    throw new RowNotImported('Nothing was imported. Row ' . $row->row->number . ': ' . implode(' ', $refused->errors()), 0, $refused);
                }
            }
            $this->drafts->delete($member->id);

            return $plan;
        });
    }

    public function cancel(User $member): void
    {
        $this->access->require($member);
        $this->drafts->delete($member->id);
    }

    /**
     * Write every row as a new plant, note which ones the site's rules refuse, and undo it all.
     *
     * @param list<ReadRow> $rows
     * @return array<int, string> row number => why it cannot be imported
     */
    private function rehearse(User $member, SheetSource $source, array $rows, ReportVisibility $visibility): array
    {
        try {
            return $this->db->transaction(function () use ($member, $source, $rows, $visibility): never {
                $problems = [];
                foreach ($rows as $row) {
                    if ($row->name === '') {
                        $problems[$row->number] = 'The row has no plant name.';
                        continue;
                    }
                    if ($this->writer->importedBefore($source, $row) !== null) {
                        continue;
                    }
                    try {
                        $this->writer->write($member, $row, RowChoice::newPlant(), $source, $visibility);
                    } catch (ValidationException $refused) {
                        $problems[$row->number] = implode(' ', $refused->errors());
                    }
                }
                throw new RehearsalOver($problems);
            });
        } catch (RehearsalOver $over) {
            return $over->problems;
        }
    }

    /** @param array<string, string> $matches column => target key */
    private function allOnOffer(array $matches): bool
    {
        foreach ($matches as $key) {
            if ($this->targets->find($key) === null) {
                return false;
            }
        }

        return true;
    }

    /** @return list<ReadRow> */
    private function rowsOf(SheetTable $table, SheetAnswers $answers): array
    {
        $today = PartialDate::fromStored(gmdate('Y-m-d'), false);

        return new RowReader($table, $answers, $this->targets, $this->receivedAs->choices(), $today)->all();
    }

    /**
     * @param array<mixed>          $matches
     * @param array<string, string> $errors
     * @return array<string, string> column => target key
     */
    private function matchedColumns(SheetTable $table, array $matches, array &$errors): array
    {
        $matched = [];
        foreach ($table->headings as $column => $heading) {
            $key = $matches[$column] ?? '';
            if ($key === '') {
                continue;
            }
            $target = is_string($key) ? $this->targets->find($key) : null;
            if ($target === null) {
                $errors['match.' . $column] = 'Choose one from the list.';
            } elseif (!$target->severalColumns && in_array($target->key, $matched, true)) {
                $errors['match.' . $column] = '"' . $target->label . '" is chosen for another column too. Only "Note" can be chosen more than once.';
            } else {
                $matched[$column] = $target->key;
            }
        }
        if (!in_array(ColumnTargets::NAME, $matched, true) && $errors === []) {
            $errors['match'] = 'Choose "Plant name" for the column that holds the names.';
        }

        return $matched;
    }
}
