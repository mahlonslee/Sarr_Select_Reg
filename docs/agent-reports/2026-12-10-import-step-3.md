# Import step 3: joined rows, the import ledger and the real-run switch (2026-12-10)

A side session (Opus 5.5) started by the supervisor session, with the owner's "proceed" of
2026-12-10. `IMPORT_PLAN.md` section 6, step 3; sections 3 and 5; D163 (11). What the plan
left open is recorded as **D165**. Ran beside split 4d (no shared file; its report's lines
are merged into the shared documents by this session).

## 1. What was built

1. **Joined rows** (`RowJoiner`, `PlannedPlant`). Rows of one name (by `ParentName::key()`)
   are one plant; only Division rows join; seed and unsure rows never; the two doubted names
   (`RowJoiner::KEPT_APART`, by name) never. The earliest row (by date received, then row)
   makes the collection record; each later row is a later receipt with its own date, source,
   Received as and number, and its own public note dated its date. Class and shares must
   agree; traits are gathered from every row; Wild locale and Lineage note keep each
   different text once, joined with "; ". A disagreement refuses the rows (none in the
   sheet). The holding ends "Passed on" only when every row is 0; row 134 is a later receipt
   with no number, its note ending "Count 0 in the sheet: this receipt was passed on."
2. **Every row handled** (`ImportRun`, `ImportOutcome`, `ImportReport`): each row ends in
   exactly one line (IMPORTED, PLANNED, SKIPPED, REFUSED, FAILED). The report gives the line
   per plant with its SARR number, totals by rows and plants, records made, the value
   counts, the rows joined and kept apart, the rows that needed a judgement, the notes that
   name a price, the rows refused, the time taken; kept in `storage\imports\reports`.
3. **The import ledger** (migration `0047_create_import_ledger.sql`, `ImportLedger`,
   `SheetSource`): file SHA-256 fingerprint, file name, sheet, row, list number, Name →
   plant, collection record, later receipt, note, who and when; UNIQUE (fingerprint, sheet,
   row). Written in the plant's transaction. A row is imported before when its file, sheet
   and row are there, or its list number with the same name (an edited copy of the file).
   The note's first-line marker is gone: the note holds only the owner's words, and a row
   with none gets no note. `--sheet=NAME` reads any sheet with the owner's columns.
4. **`--real`** (`RealRunGuard`, `RehearsalRecords`), section 5 point 4: only with
   `--rows=all`; refused while the test copy is on or beside, `SARRREG_TEST_SITE` is set, or
   the database is not the real one; then refused without a rehearsal record of the same
   fingerprint and sheet and row count (written only by a test-copy run of every row with
   every plant IMPORTED), without a verified real-data backup at most 10 minutes old, without
   `--holder` naming an Admin who can sign in, or without the typed words "IMPORT 503 ROWS
   INTO THE REAL DATABASE". All refusals are listed together. **Not used.** Tried by hand on
   the copy: refused ("the test copy must be off"), and refused without `--rows=all`.

## 2. Files

New: `src/Import/PlannedPlant.php`, `RowJoiner.php`, `ImportLedger.php`, `SheetSource.php`,
`ImportRun.php`, `ImportOutcome.php`, `ImportReport.php`, `RealRunGuard.php`,
`RehearsalRecords.php`; `database/migrations/0047_create_import_ledger.sql`;
`tests/Import/RowJoinerTest.php`, `ImportLedgerTest.php`, `RealRunGuardTest.php`.
Changed: `src/Import/SheetImporter.php` (a plant, the ledger; `alreadyImported()` gone),
`SheetRowMapper.php` (no marker, no name counting; constructor takes only today's date),
`PlannedRecord.php` (`marker()` gone), `RowRefused.php` (row numbers, `joined()`),
`SiteTerms.php` (reads a `PlannedPlant`), `ImportedRecord.php`; `tools/import-sheet.php`
(rewritten, 275 lines); `tests/Import/SheetImporterTest.php`, `SheetRowMapperTest.php`.
Docs: `CHANGELOG.md`, `ARCHITECTURE.md`, `DATA_MODEL.md`, `DECISIONS.md` (D165),
`IMPORT_PLAN.md`, `REMAINING_WORK_ESTIMATES.md`, `handoff.md`; `usage-log.md`.
Not touched: the four files of split 4d or the files it made (the importer only calls
`ReportService::addToCopy()` and `FieldValueService::formFields()`, both unchanged).
All UTF-8 without BOM, LF; the largest new file 209 lines.

## 3. Tests

**1221 passed, 0 failed** (1201 at the start; 3 old tests replaced: the marker, "two rows
are two plants", "a row is known by its note"; 23 new): `RowJoinerTest` (7: joining and
order, seed, unsure, kept apart, disagreements refused, gathered values, a 0 among others),
`ImportLedgerTest` (7: joined rows written with receipt, notes and ledger lines; a second run
adds nothing; an edited note; an edited copy of the file; another file and another sheet do
not collide; a dry run; a refused row), `RealRunGuardTest` (9: every refusal, all at once,
where the tool may write with and without `--real`, the rehearsal record).

## 4. The full run on the test copy

`tools\test-env.php beside`, `0047` run on the copy, the two custom fields made on the copy
(Wild locale short text, Lineage note long text, section Origin, by a scratch script through
`FieldDefinitionService`), then `--rows=all --dry-run`, `--rows=all`, and `--rows=all` again.
Fingerprint of `DB Sample.xlsx`: `f3b88fdd455901713bd7a141a92f7d8fd8c2b2e8c866d44bcd2515497dd4e841`.

| | Run | Plan |
|---|---|---|
| Rows / refused / failed | 503 / 0 / 0 | 503 |
| Plants | **498** | 498 |
| Received as (rows) | Division 337, Seed 146, Unsure 20 (records: Division 332) | 332 + 5, 146, 13 + 7 |
| Hybrid class | Pure 272, SH 157, CH 74 | same |
| Trait states | 58, 53, 31, 3, 3, 11 | same |
| Locale or Genetics (rows) | Wild locale only 89, both 7, Lineage note only 279, neither 128 | same |
| Values stored | Wild locale 96; Lineage note 281 (286 rows less 5 joined) | — |
| Number received | 1: 381, 2+: 120, passed on: 2 | rows 133, 134 |
| Later receipts | 6 (5 joined rows + row 228) | — |
| Holdings ended | 1 (row 133) | row 134 a later receipt |
| Notes | 473, all public (30 rows had no words) | — |
| Notes naming a price | 10 | ten |
| Ledger lines | 503 (5 with a receipt, 473 with a note) | — |
| Time | 2.8 s | — |

The second run: **SKIPPED 503, nothing added** (counts identical). Integrity on the copy:
only "photo rows have their files" (the copy has no photo files, as always).

## 5. The real database and the test site

`0047` applied with `tools\migrate.php run` (variable confirmed unset) after it ran on the copy.
Afterwards: 2 plants (as before), 0 ledger lines, 0 reports; `tools\check-integrity.php` exit 0.
The test site is **off**; `config\test-site.local.php` and `test-env.local.php` gone.
The rehearsal record this step's run wrote was **deleted**, so only step 4's rehearsal can
unlock `--real`; the two run reports are kept in `storage\imports\reports`.
Backups: `C:\xampp\Sarr_Select_Reg_backups\2026-12-10_import-step-3-before` and `-done`.

## 6. For the owner, at the rehearsal

- The five joined plants and their merged Lineage notes, e.g. rows 290 + 75: "MK F174
  Marston Exotics 1999; 100% het. for Lidless"; rows 112 + 225: Wild locale "N. Florida",
  Lineage note "Wild collected plant; Registered Cultivar"; row 225's Veinless "?" now on
  the plant.
- Row 134 as a later receipt with the passed-on line (the site cannot end one receipt).
- 30 rows have no note at all now (no words in Notes); before step 3 each had a marker line.
- Unsure rows are never joined (D165 (1)); none of the repeated names is affected in this sheet.
- Not built: listing names already on the real site (section 3's last line); the rehearsal
  session can read them with a query, or it is a small addition to the tool.

## 7. Usage

Read with `get_usage`; **split 4d worked in the same window**, so the difference is both
sessions': 5-hour 22% → 28%, weekly 7% → 8% (Fable weekly 4% → 4%). Estimate was 9–12 plan
points.
