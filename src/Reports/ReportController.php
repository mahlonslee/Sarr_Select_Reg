<?php

declare(strict_types=1);

namespace SarrSelectReg\Reports;

use SarrSelectReg\Collections\GrowerCopy;
use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\Controller;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\RecordCode;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\Response;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Crosses\Growout;
use SarrSelectReg\Fields\FieldValueService;
use SarrSelectReg\Fields\RecordType;
use SarrSelectReg\Users\User;

/**
 * Notes and grow reports. They have no page of their own: they are listed on
 * the page of the grower copy or Growout they are about (and a plant's page
 * lists those of its copies), through templates/partials/report-list.php.
 *
 *   /copies/{id}/reports/new       add one to a grower copy (its holder); ?kind=grow-report for a grow report
 *   /growouts/{code}/reports/new   add one to a Growout (whoever may edit the Growout)
 *   /reports/{id}/edit             change one (its author, Moderators, Admins)
 *   /reports/{id}/kind             change its label, Note or Grow report (POST only, same people)
 *   /reports/{id}/strike           strike one out (POST only, Moderators and Admins)
 *
 * The rules live in ReportService (the actions) and ReportReader (who may
 * read and do what, and the lists).
 */
final class ReportController extends Controller
{
    private const TYPE = RecordType::Report;

    /** @param array<string, string> $params id: the copy's number */
    public function newForCopy(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $copy = $this->copyFrom($params);
        $this->app->reportService()->guardWritableCopy($user, $copy);

        return $this->formPage(null, ReportKind::fromSlug($request->query('kind')), $copy, null, $this->emptyInput(), [], []);
    }

    /** @param array<string, string> $params id: the copy's number */
    public function createForCopy(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $copy = $this->copyFrom($params);
        $kind = ReportKind::fromSlug($request->post('kind'));
        $input = self::reportInput($request);
        $customRaw = self::customInput($request);

        try {
            $this->app->reportService()->addToCopy($user, $copy->id, $kind, $input, $customRaw);
        } catch (ValidationException $error) {
            return $this->formPage(null, $kind, $copy, null, $input, $customRaw, $error->errors());
        }

        $this->flash()->success("Added the {$this->lower($kind)}.");

        return $this->redirect($copy->path());
    }

    /** @param array<string, string> $params code: the Growout's ID */
    public function newForGrowout(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $growout = $this->growoutFrom($params);
        $this->app->reportService()->guardWritableGrowout($user, $growout);

        return $this->formPage(null, ReportKind::fromSlug($request->query('kind')), null, $growout, $this->emptyInput(), [], []);
    }

    /** @param array<string, string> $params code: the Growout's ID */
    public function createForGrowout(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $growout = $this->growoutFrom($params);
        $kind = ReportKind::fromSlug($request->post('kind'));
        $input = self::reportInput($request);
        $customRaw = self::customInput($request);

        try {
            $this->app->reportService()->addToGrowout($user, $growout->id, $kind, $input, $customRaw);
        } catch (ValidationException $error) {
            return $this->formPage(null, $kind, null, $growout, $input, $customRaw, $error->errors());
        }

        $this->flash()->success("Added the {$this->lower($kind)}.");

        return $this->redirect($growout->path());
    }

    /** @param array<string, string> $params */
    public function editForm(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $report = $this->reportFrom($user, $params);
        $this->app->reportService()->guardEditable($user, $report);

        $fieldValues = $this->app->fieldValueService();
        $current = $report->kind->hasCustomFields() ? $fieldValues->load(self::TYPE, $report->id) : [];

        return $this->formPage(
            $report,
            $report->kind,
            $this->copyOf($report),
            $this->growoutOf($report),
            ReportDetails::toFormInput($report),
            FieldValueService::toFormInput($fieldValues->formFields(self::TYPE), $current),
            [],
            $current
        );
    }

    /** @param array<string, string> $params */
    public function update(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $report = $this->reportFrom($user, $params);
        $input = self::reportInput($request);
        $customRaw = self::customInput($request);

        try {
            $changed = $this->app->reportService()->update($user, $report->id, $input, $customRaw);
        } catch (ValidationException $error) {
            return $this->formPage(
                $report,
                $report->kind,
                $this->copyOf($report),
                $this->growoutOf($report),
                $input,
                $customRaw,
                $error->errors(),
                $report->kind->hasCustomFields() ? $this->app->fieldValueService()->load(self::TYPE, $report->id) : []
            );
        }

        $this->flash()->success($changed ? "Saved the {$this->lower($report->kind)}." : 'No changes to save.');

        return $this->redirect($report->parentPath());
    }

    /**
     * Change the label to the other one (D56). A problem (most often the
     * missing note) is shown as a message on the edit page.
     *
     * @param array<string, string> $params
     */
    public function changeKind(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $report = $this->reportFrom($user, $params);

        try {
            $changed = $this->app->reportService()->changeKind($user, $report->id, ReportKind::fromSlug($request->post('to')), $request->post('note'));
        } catch (ValidationException $error) {
            $this->flash()->error(implode(' ', $error->errors()));

            return $this->redirect($report->editPath());
        }

        $this->flash()->success("This is now a {$this->lower($changed->kind)}. Check it over and save.");

        return $this->redirect($report->editPath());
    }

    /**
     * Strike a report out. A problem (most often a missing reason) is shown
     * as a message on the page the report is listed on.
     *
     * @param array<string, string> $params
     */
    public function strike(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $report = $this->reportFrom($user, $params);

        try {
            $this->app->reportService()->strike($user, $report->id, $request->post('reason'));
            $this->flash()->success("Struck out the {$this->lower($report->kind)}. It is now hidden from everyone but its author, Moderators and Admins.");
        } catch (ValidationException $error) {
            $this->flash()->error(implode(' ', $error->errors()));
        }

        return $this->redirect($report->parentPath());
    }

    // ---- Helpers --------------------------------------------------------

    /**
     * The add/edit form. Exactly one of $copy and $growout is set: what the
     * report is about.
     *
     * @param array<string, mixed>  $old     built-in values in form shape
     * @param array<string, mixed>  $custom  custom values in form shape
     * @param array<string, string> $errors
     * @param array<string, mixed>  $current the report's saved custom values (keeps retired choices on offer)
     */
    private function formPage(
        ?Report $report,
        ReportKind $kind,
        ?GrowerCopy $copy,
        ?Growout $growout,
        array $old,
        array $custom,
        array $errors,
        array $current = []
    ): Response {
        $fieldValues = $this->app->fieldValueService();
        // Only a grow report shows the owner's custom fields (D43).
        $fields = $kind->hasCustomFields() ? $fieldValues->formFields(self::TYPE) : [];
        $parentPath = $copy?->path() ?? $growout->path();
        $about = $copy !== null ? $copy->plantCode() . ' in a collection' : $growout->code();
        $title = ($report === null ? 'Add a ' : 'Edit the ') . $this->lower($kind) . ': ' . $about;
        $user = $this->currentUser();

        return $this->render('reports/form', [
            // Someone other than the author must say why they are changing it (D57).
            'needsReason' => $report !== null && $user !== null && $this->app->reportReader()->needsReason($user, $report),
            'report'     => $report,
            'kind'       => $kind,
            'action'     => $report?->editPath() ?? $parentPath . '/reports/new',
            'parentPath' => $parentPath,
            'about'      => $about,
            // A collection record's pages share one breadcrumb (templates/reports/form.php, R2-19).
            'copy'       => $copy,
            'old'        => $old,
            'fields'     => $fields,
            'options'    => $fieldValues->formOptions($fields, $current),
            'custom'     => $custom,
            'errors'     => $errors,
            'heading'    => $title,
        ], $title, $errors === [] ? 200 : 422);
    }

    /**
     * An empty form, with today's date in the viewer's own time zone already
     * filled in: most notes are about today.
     *
     * @return array<string, mixed>
     */
    private function emptyInput(): array
    {
        [$year, $month, $day] = explode('-', $this->app->localTime()->isoDate(Clock::now()));

        return [
            'report_date' => ['year' => $year, 'month' => (string) (int) $month, 'day' => (string) (int) $day, 'approx' => ''],
            'report_end_date' => [],
            'body'        => '',
            'visibility'  => ReportVisibility::Public->value,
            'reason'      => '',
        ];
    }

    /** @return array<string, mixed> the built-in fields as submitted (the date as an array) */
    private static function reportInput(Request $request): array
    {
        $date = $request->postValue('report_date');
        $end = $request->postValue('report_end_date');
        $body = $request->postValue('body');

        return [
            'report_date'     => is_array($date) ? $date : [],
            'report_end_date' => is_array($end) ? $end : [],
            // Not Request::post(): the text keeps its own line breaks.
            'body'            => is_string($body) ? $body : '',
            'visibility'      => $request->post('visibility'),
            'reason'          => $request->post('reason'),
        ];
    }

    /** @return array<string, mixed> */
    private static function customInput(Request $request): array
    {
        $custom = $request->postValue('custom');

        return is_array($custom) ? $custom : [];
    }

    /** 'note' or 'grow report', for use inside a sentence. */
    private function lower(ReportKind $kind): string
    {
        return strtolower($kind->label());
    }

    private function copyOf(Report $report): ?GrowerCopy
    {
        return $report->growerCopyId === null ? null : $this->app->growerCopyRepository()->find($report->growerCopyId);
    }

    private function growoutOf(Report $report): ?Growout
    {
        return $report->growoutId === null ? null : $this->app->growoutRepository()->find($report->growoutId);
    }

    /**
     * The report an address names. One this member may not read answers "not
     * found" like a number that was never used, so the answer does not tell
     * them that someone has a draft or a private note there.
     *
     * @param array<string, string> $params
     */
    private function reportFrom(User $user, array $params): Report
    {
        $id = $params['id'] ?? '';
        $report = ctype_digit($id) ? $this->app->reportRepository()->find((int) $id) : null;
        if ($report === null || !$this->app->reportReader()->canSee($user, $report)) {
            throw HttpException::notFound('There is no note or grow report at that address.');
        }

        return $report;
    }

    /** @param array<string, string> $params */
    private function copyFrom(array $params): GrowerCopy
    {
        $id = $params['id'] ?? '';
        $copy = ctype_digit($id) ? $this->app->growerCopyRepository()->find((int) $id) : null;

        return $copy ?? throw HttpException::notFound('There is no collection record at that address.');
    }

    /** @param array<string, string> $params */
    private function growoutFrom(array $params): Growout
    {
        $id = RecordCode::parse(Growout::CODE_PREFIX, $params['code'] ?? '');
        $growout = $id === null ? null : $this->app->growoutRepository()->find($id);

        return $growout ?? throw HttpException::notFound('There is no growout with that ID.');
    }
}
