<?php

declare(strict_types=1);

/**
 * Import the owner's spreadsheet: into the TEST COPY of the database, or, with
 * --real and every safeguard met, into the real database.
 *
 * Makes, for each plant of the sheet, a plant record with its makeup, traits,
 * "Wild locale" and "Lineage note", a record in one member's collection with
 * Received as and Number received, later receipts, and a public note for each
 * row, through the same services the site's forms use. What each column
 * becomes: SarrSelectReg\Import\SheetRowMapper (docs/IMPORT_PLAN.md section 4);
 * which rows are one plant: SarrSelectReg\Import\RowJoiner (section 3). A row
 * holding a value the mapping has no rule for is refused, not guessed. The
 * site must have the custom fields "Wild locale" and "Lineage note" for plants.
 *
 * Every row imported is written to the import ledger (table import_ledger), so
 * a row already imported is skipped: running the tool twice adds nothing twice.
 *
 * WITHOUT --real it runs only on the test copy and refuses (exit code 1)
 * otherwise. A run of every row on the test copy with nothing refused or
 * failed is recorded as the sheet's rehearsal (storage\imports\rehearsals).
 *
 * WITH --real it writes the real database: the one written exception to the
 * rule that only tools\migrate.php changes it (DECISIONS D163 (11)). It refuses
 * unless the test copy is off and SARRREG_TEST_SITE is unset, the file and
 * sheet were rehearsed unchanged, a verified data backup is less than ten
 * minutes old, --holder names the owner's Admin account, and the confirming
 * words are typed (SarrSelectReg\Import\RealRunGuard). Use it only with the
 * owner's yes to the rehearsal (IMPORT_PLAN.md section 5).
 *
 * Usage (from the project folder, PowerShell):
 *   C:\xampp\php\php.exe tools\test-env.php beside
 *   $env:SARRREG_TEST_SITE = '1'
 *   C:\xampp\php\php.exe tools\import-sheet.php --file="C:\path\sheet.xlsx" --rows=all --dry-run
 *   C:\xampp\php\php.exe tools\import-sheet.php --file="C:\path\sheet.xlsx" --rows=all
 *
 * Options:
 *   --file=PATH    the workbook (.xlsx). Required.
 *   --sheet=NAME   the sheet to read. Default "Sarracenia". Its headings must be the owner's columns.
 *   --rows=N       how many rows to pick at random, each with every row of its name. Default 100.
 *                  "all" takes every row.
 *   --seed=N       the number that fixes which rows are picked: the same sheet, --rows and
 *                  --seed give the same rows again. Left out, one is drawn and printed.
 *   --holder=EMAIL the member whose collection the plants go in. On the test copy the
 *                  default is test-grower-a@example.test (Test Grower A); with --real it is required.
 *   --dry-run      read the sheet and print what would be made; write nothing. Not with --real.
 *   --real         write the real database (see above). Only with --rows=all.
 *
 * The output, also kept in storage\imports\reports, lists every plant, the totals, the
 * counts of each mapped value, the rows joined and kept apart, the rows that needed a
 * judgement, the notes that name a price, and the rows refused.
 */

use SarrSelectReg\Core\App;
use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\Config;
use SarrSelectReg\Core\Environment;
use SarrSelectReg\Core\TestEnvironment;
use SarrSelectReg\Import\ImportOutcome;
use SarrSelectReg\Import\ImportReport;
use SarrSelectReg\Import\ImportRun;
use SarrSelectReg\Import\RealRunGuard;
use SarrSelectReg\Import\RehearsalRecords;
use SarrSelectReg\Import\RowJoiner;
use SarrSelectReg\Import\RowPicker;
use SarrSelectReg\Import\SarraceniaSheet;
use SarrSelectReg\Import\SheetImporter;
use SarrSelectReg\Import\SheetRow;
use SarrSelectReg\Import\SheetSource;
use SarrSelectReg\Import\XlsxReader;
use SarrSelectReg\Users\User;

if (PHP_SAPI !== 'cli') {
    exit('Run this from the command line.');
}

const DEFAULT_ROW_COUNT = '100';
const DEFAULT_TEST_HOLDER = 'test-grower-a@example.test';

$projectRoot = dirname(__DIR__);
require $projectRoot . '/bootstrap.php';

try {
    exit(run($projectRoot, optionsFromArguments($argv)));
} catch (\Throwable $error) {
    fwrite(STDERR, 'Stopped: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}

/**
 * Read the --name=value options.
 *
 * @param list<string> $arguments
 * @return array{file: string, sheet: string, rows: string, seed: ?int, holder: ?string, dryRun: bool, real: bool}
 * @throws \InvalidArgumentException for an unknown option, a missing or wrong value, or options that do not go together
 */
function optionsFromArguments(array $arguments): array
{
    $options = ['file' => '', 'sheet' => SarraceniaSheet::NAME, 'rows' => DEFAULT_ROW_COUNT, 'seed' => null,
        'holder' => null, 'dryRun' => false, 'real' => false];
    $rowsGiven = false;
    foreach (array_slice($arguments, 1) as $argument) {
        [$name, $value] = explode('=', $argument, 2) + [1 => ''];
        match ($name) {
            '--file'    => $options['file'] = $value,
            '--sheet'   => $options['sheet'] = $value,
            '--rows'    => [$options['rows'], $rowsGiven] = [$value, true],
            '--seed'    => $options['seed'] = ctype_digit($value)
                ? (int) $value
                : throw new \InvalidArgumentException('--seed must be a whole number.'),
            '--holder'  => $options['holder'] = $value,
            '--dry-run' => $options['dryRun'] = true,
            '--real'    => $options['real'] = true,
            default     => throw new \InvalidArgumentException('Unknown option "' . $argument . '". See the top of tools/import-sheet.php.'),
        };
    }
    if ($options['file'] === '' || $options['sheet'] === '') {
        throw new \InvalidArgumentException('Give the workbook with --file=PATH (and the sheet, if not "Sarracenia", with --sheet=NAME).');
    }
    if ($options['rows'] !== 'all' && (!ctype_digit($options['rows']) || (int) $options['rows'] < 1)) {
        throw new \InvalidArgumentException('--rows must be a whole number from 1, or "all".');
    }
    if ($options['real'] && ($options['dryRun'] || $options['rows'] !== 'all' || !$rowsGiven || $options['seed'] !== null)) {
        throw new \InvalidArgumentException('--real takes every row: give --rows=all, and no --dry-run or --seed.');
    }

    return $options;
}

/**
 * Check it is safe, read the sheet, plan, and (unless it is a dry run) import. Returns the exit code.
 *
 * @param array{file: string, sheet: string, rows: string, seed: ?int, holder: ?string, dryRun: bool, real: bool} $options
 */
function run(string $projectRoot, array $options): int
{
    $config = Config::load($projectRoot . '/config');

    // A development tool; a dry run is held to the same rule.
    if (!Environment::fromConfig($config)->allowsDevelopmentTools()) {
        fwrite(STDERR, "Refused: this tool runs only on a development PC with 'app.debug' on." . PHP_EOL);

        return 1;
    }
    $refusal = RealRunGuard::placeRefusal(TestEnvironment::forProject($projectRoot), (string) $config->require('database.path'), $options['real']);
    if ($refusal !== null) {
        fwrite(STDERR, 'Refused: ' . $refusal . PHP_EOL);

        return 1;
    }

    $started = microtime(true);
    $app = new App($config);
    $holderEmail = $options['holder'] ?? ($options['real'] ? null : DEFAULT_TEST_HOLDER);
    $holder = $holderEmail === null ? null : $app->users()->findByEmail($holderEmail);
    if ($holder === null && !$options['real']) {
        throw new \RuntimeException('There is no member with the address ' . $holderEmail . ' in the test copy.');
    }

    $source = SheetSource::ofFile($options['file'], $options['sheet']);
    $allRows = SarraceniaSheet::rows(new XlsxReader($options['file'])->rows($source->sheetName));
    $seed = $options['seed'] ?? random_int(1, 2_000_000_000);
    $rows = pickedRows($allRows, $options['rows'], $seed);
    $plan = ImportRun::plan($rows, gmdate('Y-m-d'));
    $importer = SheetImporter::forApp($app);
    $mode = $options['real'] ? 'real' : ($options['dryRun'] ? 'dry-run' : 'test-copy');

    $header = [
        ($options['real'] ? 'REAL DATABASE: ' : 'Test copy: ') . $config->require('database.path'),
        'Workbook:  ' . $options['file'] . ', sheet "' . $source->sheetName . '" (' . count($allRows) . ' rows with a name)',
        'Fingerprint (SHA-256): ' . $source->fingerprint,
        'Picked:    ' . count($rows) . ' rows' . ($options['rows'] === 'all' ? '' : ', seed ' . $seed . ', each with every row of its name'),
        'Holder:    ' . ($holder === null ? '(none: ' . ($holderEmail ?? 'not given') . ')' : $holder->displayName . ' <' . $holder->email . '>'),
        'Planned:   ' . count($plan['plants']) . ' plants, ' . count($plan['refused']) . ' refusals',
        ($options['dryRun'] ? 'DRY RUN: nothing is written.' : 'Importing.'),
        '',
    ];
    echo implode(PHP_EOL, $header) . PHP_EOL;

    // The fields and choices the mapping names must be on the site before anything is written.
    $missing = $importer->missingOnSite();
    if ($missing !== []) {
        fwrite(STDERR, ($options['dryRun'] ? 'Not ready to import (a dry run goes on): ' : 'Refused: the site is not ready. ')
            . implode(' ', $missing) . PHP_EOL);
        if (!$options['dryRun']) {
            return 1;
        }
    }
    if ($options['real'] && !realRunAllowed($app, $projectRoot, $source, count($allRows), $holder)) {
        return 1;
    }

    $holder ??= throw new \LogicException('A run with no holder got past its checks.');
    $outcomes = array_merge(ImportRun::import($importer, $holder, $source, $plan['plants'], $options['dryRun']), $plan['refused']);
    $lines = array_merge($header, ImportReport::lines($outcomes), ['', sprintf('Time taken: %.1f seconds.', microtime(true) - $started)]);
    $reportFile = writeReport($projectRoot, $source, $mode, $lines);
    echo implode(PHP_EOL, array_slice($lines, count($header))) . PHP_EOL . 'Report kept in ' . $reportFile . PHP_EOL;

    $problems = array_filter($outcomes, static fn (ImportOutcome $outcome): bool => $outcome->isProblem());
    $allImported = array_filter($outcomes, static fn (ImportOutcome $outcome): bool => $outcome->status !== ImportOutcome::IMPORTED) === [];
    if ($mode === 'test-copy' && $options['rows'] === 'all' && $allImported) {
        new RehearsalRecords($projectRoot . '/storage/imports/rehearsals')
            ->save($source, count($allRows), count($plan['plants']), $reportFile, Clock::now());
        echo 'Recorded as the rehearsal of this file and sheet (fingerprint ' . $source->shortFingerprint() . ').' . PHP_EOL;
    }

    return $problems === [] ? 0 : 1;
}

/** The real run's safeguards (RealRunGuard), asking for the confirming words last. True when it may go ahead. */
function realRunAllowed(App $app, string $projectRoot, SheetSource $source, int $rowCount, ?User $holder): bool
{
    $rehearsal = new RehearsalRecords($projectRoot . '/storage/imports/rehearsals')->find($source);
    $backups = $app->backupService();
    $check = static fn (string $typed): array => RealRunGuard::refusals(
        $rehearsal, $rowCount, $backups->newest(), $backups->backsUpRealData(), $holder, $typed, Clock::now()
    );

    $refusals = $check(RealRunGuard::confirmWords($rowCount));
    if ($refusals === []) {
        echo 'Rehearsed on ' . $rehearsal['made_at'] . ' (UTC): ' . $rehearsal['plants'] . ' plants. Report: ' . $rehearsal['report_file'] . PHP_EOL;
        echo 'To write the real database, type: ' . RealRunGuard::confirmWords($rowCount) . PHP_EOL . '> ';
        $refusals = $check(trim((string) fgets(STDIN)));
    }
    foreach ($refusals as $refusal) {
        fwrite(STDERR, 'Refused: ' . $refusal . PHP_EOL);
    }

    return $refusals === [];
}

/**
 * The rows to import: all of them, or a random pick fixed by the seed, each
 * picked row with every other row of its name, so a plant is never split
 * between two runs.
 *
 * @param list<SheetRow> $allRows
 * @return list<SheetRow>
 */
function pickedRows(array $allRows, string $count, int $seed): array
{
    if ($count === 'all') {
        return $allRows;
    }
    $picked = RowPicker::pick(array_column($allRows, 'rowNumber'), (int) $count, $seed);
    $names = [];
    foreach ($allRows as $row) {
        if (in_array($row->rowNumber, $picked, true)) {
            $names[RowJoiner::nameKey($row->name)] = true;
        }
    }

    return array_values(array_filter($allRows, static fn (SheetRow $row): bool => isset($names[RowJoiner::nameKey($row->name)])));
}

/**
 * Keep the report in storage\imports\reports; returns the file's path.
 *
 * @param list<string> $lines
 */
function writeReport(string $projectRoot, SheetSource $source, string $mode, array $lines): string
{
    $folder = $projectRoot . '/storage/imports/reports';
    if (!is_dir($folder) && !mkdir($folder, 0775, true) && !is_dir($folder)) {
        throw new \RuntimeException('Cannot make the folder ' . $folder . '.');
    }
    $path = $folder . '/' . gmdate('Y-m-d_His') . '_' . $mode . '_' . $source->shortFingerprint() . '.txt';
    if (file_put_contents($path, implode(PHP_EOL, $lines) . PHP_EOL) === false) {
        throw new \RuntimeException('Cannot write the report ' . $path . '.');
    }

    return str_replace('/', DIRECTORY_SEPARATOR, $path);
}
