<?php

declare(strict_types=1);

namespace SarrSelectReg\Reports;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Audit\ModeratorReason;
use SarrSelectReg\Collections\GrowerCopy;
use SarrSelectReg\Collections\GrowerCopyRepository;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\Text;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Crosses\Growout;
use SarrSelectReg\Crosses\GrowoutRepository;
use SarrSelectReg\Fields\FieldValueService;
use SarrSelectReg\Fields\RecordType;
use SarrSelectReg\Users\User;

/**
 * Rules for notes and grow reports (DECISIONS D42-D44, D55-D58):
 *
 * - A report on a grower copy is written by the copy's holder, also when the
 *   copy is no longer held. A report on a Growout is written by whoever may
 *   edit the Growout (D12, D42).
 * - Notes and grow reports are one kind of record with two labels (D43).
 *   Only a grow report carries the owner's custom fields.
 * - The label can be changed later by whoever may edit the report, with a
 *   required note that goes in the change log (D56). A grow report with no
 *   text cannot become a note; an end date is dropped when it does.
 * - Every report has the date it describes. A grow report covers a period: a
 *   start and an optional end. One date alone ("2026", "Jun 2026") is the
 *   period when no end is given (D55). A note has no end date.
 * - A note needs text; a grow report needs text or at least one custom field.
 * - A report is public unless marked otherwise (D44). A private one is seen
 *   by its author, Moderators and Admins. A draft is seen by its author only,
 *   so only its author can change it, and only its author can make a report
 *   a draft (D58).
 * - The author, Moderators and Admins can edit a report (D42). A Moderator or
 *   Admin changing someone else's report must give a reason, which goes in
 *   the change log (D57).
 * - Moderators and Admins can strike a report out, with a reason. It is not
 *   deleted: it is then seen only by its author, Moderators and Admins, with
 *   the reason, and can no longer be edited.
 * - While a plant record is removed (D27), the reports of its copies are
 *   hidden with it and cannot be added, changed or struck out.
 * - Every change, including custom field values, goes in the change log.
 *
 * This class holds the actions that change something, and what only they
 * need: the guards that refuse with a message, and the reason a Moderator
 * gives. The checks of what was typed in the form are in ReportDetails. What
 * only reads is in ReportReader: who may read, write, edit or strike out a
 * report, and the lists the pages show. This class is given the reader and
 * asks it those questions inside its transactions, so a page and the action
 * behind it cannot answer differently.
 */
final class ReportService
{
    private const ENTITY = 'report';

    public const REASON_MAX = ModeratorReason::MAX;

    public function __construct(
        private readonly Database $db,
        private readonly ReportRepository $reports,
        private readonly GrowerCopyRepository $copies,
        private readonly GrowoutRepository $growouts,
        private readonly FieldValueService $fieldValues,
        private readonly ChangeLog $changeLog,
        private readonly ReportReader $reader,
        private readonly ReportDetails $details
    ) {
    }

    /**
     * Add a note or grow report to a grower copy.
     *
     * @param array<string, mixed> $input     report_date[], report_end_date[] (grow reports), body, visibility
     * @param array<string, mixed> $customRaw the submitted custom[...] values (grow reports only)
     * @throws ValidationException|HttpException
     */
    public function addToCopy(User $actor, int $copyId, ReportKind $kind, array $input, array $customRaw): Report
    {
        $id = $this->db->transaction(function () use ($actor, $copyId, $kind, $input, $customRaw): int {
            $copy = $this->copies->find($copyId) ?? throw HttpException::notFound('That collection record does not exist.');
            $this->guardWritableCopy($actor, $copy);

            return $this->insert($actor, ['grower_copy_id' => $copy->id], $kind, $input, $customRaw, $copy->plantCode());
        });

        return $this->existing($id);
    }

    /**
     * Add a note or grow report to a Growout.
     *
     * @param array<string, mixed> $input     as addToCopy()
     * @param array<string, mixed> $customRaw
     * @throws ValidationException|HttpException
     */
    public function addToGrowout(User $actor, int $growoutId, ReportKind $kind, array $input, array $customRaw): Report
    {
        $id = $this->db->transaction(function () use ($actor, $growoutId, $kind, $input, $customRaw): int {
            $growout = $this->growouts->find($growoutId) ?? throw HttpException::notFound('That growout does not exist.');
            $this->guardWritableGrowout($actor, $growout);

            return $this->insert($actor, ['growout_id' => $growout->id], $kind, $input, $customRaw, $growout->code());
        });

        return $this->existing($id);
    }

    /**
     * Change a report. What it is about and its label stay as they are (for
     * the label, see changeKind()). Someone other than the author must give a
     * reason (D57).
     *
     * @param array<string, mixed> $input     as addToCopy(), plus reason
     * @param array<string, mixed> $customRaw
     * @return bool true when anything changed
     * @throws ValidationException|HttpException
     */
    public function update(User $actor, int $reportId, array $input, array $customRaw): bool
    {
        $this->guardEditable($actor, $this->existing($reportId));

        return $this->db->transaction(function () use ($actor, $reportId, $input, $customRaw): bool {
            $report = $this->existing($reportId);
            // Again, on the row as it is now: it may have been struck out a moment ago.
            $this->guardEditable($actor, $report);
            $currentCustom = $report->kind->hasCustomFields() ? $this->fieldValues->load(RecordType::Report, $report->id) : [];
            $reasonErrors = [];
            $reason = self::reasonFromOthers($actor, $report, (string) ($input['reason'] ?? ''), $reasonErrors);
            if ($actor->id !== $report->createdBy && ReportVisibility::fromInput($input['visibility'] ?? null) === ReportVisibility::Draft) {
                // It would take the report out of every Moderator's sight, their own included (D58).
                $reasonErrors['visibility'] = 'Only the person who wrote this can make it a draft. Choose Private, or strike it out.';
            }
            try {
                [$columns, $custom] = $this->details->validated($report->kind, $input, $customRaw, $currentCustom);
            } catch (ValidationException $error) {
                // Every problem at once, the missing reason included.
                throw new ValidationException($error->errors() + $reasonErrors);
            }
            if ($reasonErrors !== []) {
                throw new ValidationException($reasonErrors);
            }

            $before = ReportDetails::columnsOf($report);
            $changes = array_filter(
                $columns,
                static fn (mixed $value, string $column): bool => $value !== $before[$column],
                ARRAY_FILTER_USE_BOTH
            );
            if ($changes !== []) {
                $this->reports->update($report->id, $changes);
                foreach ($changes as $column => $new) {
                    $old = $before[$column];
                    $this->changeLog->record($actor->id, 'edit', self::ENTITY, $report->id, $column, $old === null ? null : (string) $old, $new === null ? null : (string) $new);
                }
            }
            $customChanged = $report->kind->hasCustomFields()
                && $this->fieldValues->save(RecordType::Report, $report->id, $custom, $actor->id);

            $changed = $changes !== [] || $customChanged;
            if ($changed && $reason !== null) {
                $this->changeLog->record($actor->id, 'moderator_edit', self::ENTITY, $report->id, null, null, null, $reason);
            }

            return $changed;
        });
    }

    /**
     * Change a report's label, from Note to Grow report or back (D56). The
     * note saying why is required from everyone and goes in the change log.
     *
     * @throws ValidationException|HttpException
     */
    public function changeKind(User $actor, int $reportId, ReportKind $to, string $note): Report
    {
        $this->guardEditable($actor, $this->existing($reportId));
        $note = Text::oneLine($note);
        if ($note === '') {
            throw new ValidationException(['note' => 'Say why the label is being changed. It is kept in the change log.']);
        }
        if (mb_strlen($note) > self::REASON_MAX) {
            throw new ValidationException(['note' => 'The note can be at most ' . self::REASON_MAX . ' characters.']);
        }

        $this->db->transaction(function () use ($actor, $reportId, $to, $note): void {
            $report = $this->existing($reportId);
            $this->guardEditable($actor, $report);
            if ($report->kind === $to) {
                throw new ValidationException(['form' => 'This is already a ' . strtolower($to->label()) . '.']);
            }
            if (!$to->hasCustomFields() && $report->body === null) {
                throw new ValidationException(['form' => 'A note needs text. Add some text to this grow report first.']);
            }

            $changes = ['kind' => $to->value];
            if (!$to->coversPeriod() && $report->endDate !== null) {
                // A note is about one date: the end of the period goes, and the log keeps it.
                $changes += ['report_end_date' => null, 'report_end_date_approx' => 0];
                $this->changeLog->record($actor->id, 'relabel', self::ENTITY, $report->id, 'report_end_date', $report->endDate->toStored(), null, $note);
            }
            $this->reports->update($report->id, $changes);
            $this->changeLog->record($actor->id, 'relabel', self::ENTITY, $report->id, 'kind', $report->kind->value, $to->value, $note);
        });

        return $this->existing($reportId);
    }

    /**
     * Strike a report out (Moderators and Admins, with a reason). It stays on
     * record, hidden from everyone but its author, Moderators and Admins.
     *
     * @throws ValidationException|HttpException
     */
    public function strike(User $actor, int $reportId, string $reason): void
    {
        if (!$actor->canModerate()) {
            throw HttpException::forbidden('Only Moderators and Admins can strike out a note or grow report.');
        }
        $reason = Text::oneLine($reason);
        if ($reason === '') {
            throw new ValidationException(['reason' => 'Give a reason for striking this out.']);
        }
        if (mb_strlen($reason) > self::REASON_MAX) {
            throw new ValidationException(['reason' => 'The reason can be at most ' . self::REASON_MAX . ' characters.']);
        }

        $this->db->transaction(function () use ($actor, $reportId, $reason): void {
            $report = $this->existing($reportId);
            if ($report->plantRemoved) {
                throw HttpException::forbidden("{$report->plantCode()} has been removed, so its notes and reports cannot be changed.");
            }
            if ($report->isDraft()) {
                // A draft is its author's alone (D58): there is nothing for anyone else to strike out.
                throw HttpException::forbidden('A draft belongs to its author alone and cannot be struck out.');
            }
            if ($report->isStruck()) {
                throw new ValidationException(['form' => 'This entry has already been struck out.']);
            }

            $this->reports->strike($report->id, $actor->id, $reason);
            $this->changeLog->record($actor->id, 'strike', self::ENTITY, $report->id, null, null, null, $reason);
        });
    }

    /** @throws HttpException 403 */
    public function guardWritableCopy(?User $user, GrowerCopy $copy): void
    {
        if ($copy->plantRemoved) {
            throw HttpException::forbidden("{$copy->plantCode()} has been removed, so notes and reports cannot be added.")
                ->withBackLink($copy->path(), 'the collection record');
        }
        if (!$this->reader->canWriteOnCopy($user, $copy)) {
            throw HttpException::forbidden('Only the member who holds this plant can add a note or grow report to it.')
                ->withBackLink($copy->path(), 'the collection record');
        }
    }

    /** @throws HttpException 403 */
    public function guardWritableGrowout(?User $user, Growout $growout): void
    {
        if (!$this->reader->canWriteOnGrowout($user, $growout)) {
            throw HttpException::forbidden('Only the person who added this growout, Moderators and Admins can add a note or grow report to it.')
                ->withBackLink($growout->path(), $growout->code());
        }
    }

    /** @throws HttpException 403 */
    public function guardEditable(?User $user, Report $report): void
    {
        $refusal = match (true) {
            $report->plantRemoved => "{$report->plantCode()} has been removed, so its notes and reports cannot be changed.",
            $report->isStruck()   => 'This entry has been struck out, so it cannot be changed.',
            !$this->reader->canEdit($user, $report) => 'Only the person who wrote this, Moderators and Admins can change it.',
            default               => null,
        };
        if ($refusal === null) {
            return;
        }

        $error = HttpException::forbidden($refusal);
        // Where a private report belongs is not told to someone who may not read it.
        throw $this->reader->canSee($user, $report) ? $error->withBackLink($report->parentPath(), $report->subjectCode()) : $error;
    }

    /**
     * Check and save a new report with its log entry and custom values. Runs
     * inside the caller's transaction.
     *
     * @param array<string, mixed> $subject   grower_copy_id or growout_id
     * @param array<string, mixed> $input
     * @param array<string, mixed> $customRaw
     * @param string               $about     the subject's ID, for the change log
     */
    private function insert(User $actor, array $subject, ReportKind $kind, array $input, array $customRaw, string $about): int
    {
        [$columns, $custom] = $this->details->validated($kind, $input, $customRaw, []);

        $id = $this->reports->create($subject + $columns + ['kind' => $kind->value], $actor->id);
        $this->changeLog->record($actor->id, 'create', self::ENTITY, $id, null, null, null, $kind->label() . ' on ' . $about);
        if ($kind->hasCustomFields()) {
            $this->fieldValues->save(RecordType::Report, $id, $custom, $actor->id);
        }

        return $id;
    }

    /**
     * The reason a Moderator or Admin gives for changing someone else's
     * report (D57), or null for the author, who needs none.
     *
     * @param array<string, string> $errors filled with a 'reason' message when it is missing or too long
     */
    private static function reasonFromOthers(User $actor, Report $report, string $typed, array &$errors): ?string
    {
        // The same rule and wording as for every other kind of record (D61).
        return ModeratorReason::read($actor, $report->createdBy, $typed, $errors);
    }

    private function existing(int $id): Report
    {
        return $this->reports->find($id) ?? throw HttpException::notFound('That note or grow report does not exist.');
    }
}
