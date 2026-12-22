<?php

declare(strict_types=1);

namespace SarrSelectReg\GrowerSheets;

use SarrSelectReg\Core\Controller;
use SarrSelectReg\Core\RedirectException;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\Response;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Users\User;

/**
 * My collection > Import a spreadsheet, one page a step:
 *
 *   /my/collection/import           1. choose the file
 *   /my/collection/import/columns   2. match the columns
 *   /my/collection/import/check     3. check the rows, and choose for possible duplicates
 *   /my/collection/import/confirm   4. confirm; only this makes anything
 *   /my/collection/import/sheet     take another sheet of the file (POST only)
 *   /my/collection/import/cancel    forget the uploaded file (POST only)
 *
 * A step whose earlier step is not done sends the member back to that one.
 * The rules live in SheetImportService; who may import in ImportAccess.
 */
final class SheetImportController extends Controller
{
    public const START = '/my/collection/import';
    public const COLUMNS = self::START . '/columns';
    public const CHECK = self::START . '/check';
    public const CONFIRM = self::START . '/confirm';

    /** How long reading, rehearsing or importing a full sheet may take on a slow host, in seconds. */
    private const TIME_LIMIT = 180;

    /** @param array<string, string> $params */
    public function uploadForm(Request $request, array $params): Response
    {
        return $this->uploadPage($this->importer($request), []);
    }

    /** @param array<string, string> $params */
    public function upload(Request $request, array $params): Response
    {
        $member = $this->importer($request);
        try {
            $this->app->sheetImportService()->upload($member, $request->uploads('sheet'));
        } catch (ValidationException $error) {
            return $this->uploadPage($member, $error->errors());
        }

        return $this->redirect(self::COLUMNS);
    }

    /** @param array<string, string> $params */
    public function cancel(Request $request, array $params): Response
    {
        $this->app->sheetImportService()->cancel($this->importer($request));
        $this->flash()->info('The import is cancelled. Nothing was added, and the uploaded text is deleted.');

        return $this->redirect('/my/collection');
    }

    /** @param array<string, string> $params */
    public function useSheet(Request $request, array $params): Response
    {
        $member = $this->importer($request);
        try {
            $this->app->sheetImportService()->useSheet($member, $this->draftOf($member), $request->post('sheet_name'));
        } catch (ValidationException $error) {
            $this->flash()->error(implode(' ', $error->errors()));
        }

        return $this->redirect(self::COLUMNS);
    }

    /** @param array<string, string> $params */
    public function columnsForm(Request $request, array $params): Response
    {
        $draft = $this->draftOf($this->importer($request));
        $table = $draft->table();
        $targets = $this->app->columnTargets();
        $proposed = $targets->proposedFor($table);
        $dateColumn = array_search(ColumnTargets::DATE_RECEIVED, $proposed, true);

        return $this->columnsPage($draft, $targets, [
            'match'     => $draft->answers->matches ?? $proposed,
            'day_first' => $draft->answers->dayFirst ?? ($dateColumn !== false && CellReader::showsDayFirst($table->cellsOf($dateColumn))),
            'notes'     => $draft->answers->noteVisibility->value ?? '',
        ], []);
    }

    /** @param array<string, string> $params */
    public function matchColumns(Request $request, array $params): Response
    {
        $member = $this->importer($request);
        $draft = $this->draftOf($member);
        $match = $request->postValue('match');
        $input = [
            'match'     => is_array($match) ? array_filter($match, is_string(...)) : [],
            'day_first' => $request->post('day_first') === '1',
            'notes'     => $request->post('notes'),
        ];

        $this->allowLongWork();
        try {
            $this->app->sheetImportService()->matchColumns($member, $draft, $input['match'], $input['day_first'], $input['notes']);
        } catch (ValidationException $error) {
            return $this->columnsPage($draft, $this->app->columnTargets(), $input, $error->errors());
        }

        return $this->redirect(self::CHECK);
    }

    /** @param array<string, string> $params */
    public function checkForm(Request $request, array $params): Response
    {
        $member = $this->importer($request);
        $draft = $this->draftOf($member);

        return $this->checkPage($draft, $this->planOf($member, $draft), []);
    }

    /** @param array<string, string> $params */
    public function choose(Request $request, array $params): Response
    {
        $member = $this->importer($request);
        $draft = $this->draftOf($member);
        $plan = $this->planOf($member, $draft);
        $choices = $request->postValue('choice');
        try {
            $this->app->sheetImportService()->choose($member, $plan, is_array($choices) ? $choices : []);
        } catch (ValidationException $error) {
            return $this->checkPage($draft, $plan, $error->errors(), is_array($choices) ? $choices : []);
        }

        return $this->redirect(self::CONFIRM);
    }

    /** @param array<string, string> $params */
    public function confirmForm(Request $request, array $params): Response
    {
        $member = $this->importer($request);
        $draft = $this->draftOf($member);

        return $this->render('imports/confirm', [
            'draft' => $draft,
            'plan'  => $this->planOf($member, $draft),
        ], 'Import a spreadsheet: confirm');
    }

    /** @param array<string, string> $params */
    public function import(Request $request, array $params): Response
    {
        $member = $this->importer($request);
        $this->allowLongWork();
        try {
            $made = $this->app->sheetImportService()->import($member, $request->post('mark'));
        } catch (RowNotImported $problem) {
            $this->flash()->error($problem->getMessage());

            return $this->redirect(self::CHECK);
        }

        $this->flash()->success('The import is done: ' . $made->inWords() . '.');

        return $this->redirect('/my/collection');
    }

    // ---- Helpers --------------------------------------------------------

    /** The signed-in member, who may import. */
    private function importer(Request $request): User
    {
        $user = $this->requireUser($request);
        $this->app->importAccess()->require($user);

        return $user;
    }

    /** The member's import in progress; without one they start at the first page. */
    private function draftOf(User $member): SheetDraft
    {
        $draft = $this->app->sheetImportService()->draftOf($member);
        if ($draft === null) {
            $this->flash()->warning('There is no import in progress. Choose a file to start one.');
            throw new RedirectException(self::START);
        }

        return $draft;
    }

    /** The checked rows; while the columns are not matched the member goes to that page. */
    private function planOf(User $member, SheetDraft $draft): SheetPlan
    {
        $plan = $this->app->sheetImportService()->planOf($member, $draft);
        if ($plan === null) {
            $this->flash()->warning('Match the columns first.');
            throw new RedirectException(self::COLUMNS);
        }

        return $plan;
    }

    /** Every row is written, so a full sheet takes longer than an ordinary page; the member's other pages need not wait. */
    private function allowLongWork(): void
    {
        set_time_limit(self::TIME_LIMIT);
        $this->app->session()->release();
    }

    /** @param array<string, string> $errors */
    private function uploadPage(User $member, array $errors): Response
    {
        return $this->render('imports/upload', [
            'draft'   => $this->app->sheetImportService()->draftOf($member),
            'maxRows' => SheetFileReader::MAX_ROWS,
            'maxMb'   => intdiv(SheetFileReader::MAX_BYTES, 1024 * 1024),
            'errors'  => $errors,
        ], 'Import a spreadsheet', $errors === [] ? 200 : 422);
    }

    /**
     * @param array{match: array<string, string>, day_first: bool, notes: string} $input
     * @param array<string, string> $errors
     */
    private function columnsPage(SheetDraft $draft, ColumnTargets $targets, array $input, array $errors): Response
    {
        return $this->render('imports/columns', [
            'draft'   => $draft,
            'table'   => $draft->table(),
            'groups'  => $targets->byGroup(),
            'input'   => $input,
            'errors'  => $errors,
        ], 'Import a spreadsheet: match the columns', $errors === [] ? 200 : 422);
    }

    /**
     * @param array<string, string> $errors
     * @param array<mixed>          $sent   the choices as sent, when they were refused
     */
    private function checkPage(SheetDraft $draft, SheetPlan $plan, array $errors, array $sent = []): Response
    {
        return $this->render('imports/check', [
            'draft'  => $draft,
            'plan'   => $plan,
            'sent'   => $sent,
            'errors' => $errors,
        ], 'Import a spreadsheet: check the rows', $errors === [] ? 200 : 422);
    }
}
