<?php

declare(strict_types=1);

namespace SarrSelectReg\Reports;

use SarrSelectReg\Core\PartialDate;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Fields\FieldValueService;
use SarrSelectReg\Fields\RecordType;

/**
 * The form values of a note or grow report, checked once: the date or period
 * it is about (D55), its text, who may see it (D44, D58) and, on a grow
 * report, the owner's custom fields. ReportService uses these checks for a
 * new report and for a change; the edit page fills its form with
 * toFormInput().
 */
final class ReportDetails
{
    public const BODY_MAX = 5000;

    public function __construct(
        private readonly FieldValueService $fieldValues
    ) {
    }

    /**
     * Check the built-in and custom fields together, so the form shows every
     * problem at once.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $customRaw
     * @param array<string, mixed> $currentCustom
     * @return array{0: array<string, mixed>, 1: array<string, mixed>} [table columns, custom values]
     * @throws ValidationException
     */
    public function validated(ReportKind $kind, array $input, array $customRaw, array $currentCustom): array
    {
        $errors = [];

        $date = null;
        try {
            $date = PartialDate::fromFormArray($input['report_date'] ?? null);
            if ($date === null) {
                $errors['report_date'] = 'Give the date this is about, at least the year.';
            }
        } catch (\InvalidArgumentException $error) {
            $errors['report_date'] = $error->getMessage();
        }

        // Only a grow report has an end date; with none, the one date is the period (D55).
        $end = null;
        if ($kind->coversPeriod()) {
            try {
                $end = PartialDate::fromFormArray($input['report_end_date'] ?? null);
            } catch (\InvalidArgumentException $error) {
                $errors['report_end_date'] = $error->getMessage();
            }
            if ($date !== null && $end !== null && $end->isSurelyBefore($date)) {
                $errors['report_end_date'] = 'The end of the period cannot be before its start.';
            }
        }

        $custom = [];
        if ($kind->hasCustomFields()) {
            try {
                $custom = $this->fieldValues->readInput(RecordType::Report, $customRaw, $currentCustom);
            } catch (ValidationException $error) {
                $errors += $error->errors();
            }
        }

        // Line breaks are kept; only the space around the whole text is trimmed.
        $body = trim(str_replace("\r\n", "\n", (string) ($input['body'] ?? '')));
        if (mb_strlen($body) > self::BODY_MAX) {
            $errors['body'] = 'The text can be at most ' . self::BODY_MAX . ' characters.';
        } elseif ($body === '' && !self::hasAnyValue($custom)) {
            $errors['body'] = $kind->hasCustomFields()
                ? 'Write some text, or fill in at least one of the fields below.'
                : 'Write the note.';
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $visibility = ReportVisibility::fromInput($input['visibility'] ?? null);

        return [[
            'report_date'            => $date->toStored(),
            'report_date_approx'     => (int) $date->approximate,
            'report_end_date'        => $end?->toStored(),
            'report_end_date_approx' => (int) ($end?->approximate ?? false),
            'body'                   => $body === '' ? null : $body,
            // A draft is never public: the two flags are kept in step here.
            'is_public'              => (int) ($visibility === ReportVisibility::Public),
            'is_draft'               => (int) ($visibility === ReportVisibility::Draft),
        ], $custom];
    }

    /** @return array<string, mixed> the table columns of an existing report, as validated() builds them */
    public static function columnsOf(Report $report): array
    {
        return [
            'report_date'            => $report->reportDate->toStored(),
            'report_date_approx'     => (int) $report->reportDate->approximate,
            'report_end_date'        => $report->endDate?->toStored(),
            'report_end_date_approx' => (int) ($report->endDate?->approximate ?? false),
            'body'                   => $report->body,
            'is_public'              => (int) $report->isPublic(),
            'is_draft'               => (int) $report->isDraft(),
        ];
    }

    /**
     * The form values for an existing report (the opposite of validated()).
     *
     * @return array<string, mixed>
     */
    public static function toFormInput(Report $report): array
    {
        return [
            'report_date'     => $report->reportDate->toFormArray(),
            'report_end_date' => $report->endDate?->toFormArray() ?? [],
            'body'            => (string) $report->body,
            'visibility'      => $report->visibility->value,
            'reason'          => '',
        ];
    }

    /** @param array<string, mixed> $custom values as FieldValueService::readInput() returns them */
    private static function hasAnyValue(array $custom): bool
    {
        foreach ($custom as $value) {
            if ($value !== null && $value !== '' && $value !== []) {
                return true;
            }
        }

        return false;
    }
}
