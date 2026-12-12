# Import step 2: the mapping (2026-12-10)

Built `IMPORT_PLAN.md` section 6, step 2, to sections 4 and 4a and D163. **No migration, no
database on disk touched, the import tool not run, the test site not used.** The mapping was
checked with tests (temporary databases) and by a dry reading of the real sheet (read only,
through the mapper alone, no database opened). Ran beside job 8e build step 3.

## 1. What was built

All in `src/Import/`, `tools/import-sheet.php`, `tests/Import/` and `docs/IMPORT_PLAN.md`.

| File | What |
|---|---|
| `SheetRowMapper.php` (rewritten) | A row → `PlannedRecord` per section 4. The note now holds the marker line (see seams) and the owner's words only, plus a line for any word with no other place: an unsure Type ("Type in the sheet: "Seed?"."), a date that is not a date ("Transit"), "?" shares and a "?" Locale cell ("Marked "?" in the sheet: Purp."). Remarks for the report as before, reworded. A value with no rule throws `RowRefused`. |
| `PlannedRecord.php` (rewritten) | Now carries Received as (via kind), Number received, passed on, class, shares (by species key), traits (by trait label, as `TraitState`), Wild locale, Lineage note, later receipts. `PASSED_ON = 'Passed on'`. |
| `RowKind.php` | `receivedAs()`: `division`, `seed`, `unsure` (the keys of the Received as list, migration 0042). Unsure is no longer "treated as a division". |
| `SheetMakeup.php` (new) | Pure/SH/CH → `HybridClass`; the nine species columns → species key (`Purp.` → purpurea, `Alabamensis` → alabamensis, `Oreo` → oreophila), share × 100 rounded to 2 decimals (the site's limit; 0.8749… → 87.49); trait columns → `Anthocyanin-free`, `Lidless`, `Veinless`, `Dwarf`; 2/1/0.66/0.5/0.25/"?" → Shows/Carrier/Possible66/Possible50/Possible25/Unsure. Anything else refused, naming row and cell. |
| `LocaleCell.php` (new) | Section 4a's rule ("Locale:" or a whole quoted cell is a place; words before "Locale:" and everything else, as typed, to Lineage note; empty, "?" and bare "Locale:" to nowhere) and the seven listed cells, **keyed by the cell's text** (row in a comment), so a later sheet with the same cell on another row is placed the same. |
| `SourceCell.php` (new) | Source as typed. "Multiples": row 228 → SPROUSE, 1, plus a later receipt Danny Powell, 1, same date; row 229 → Rob Co (the sheet's count, 1). Keyed by row **and** name; any other "Multiples" row is refused. |
| `PlannedReceipt.php`, `RowRefused.php`, `PlanTally.php` (new) | A later receipt; the refusal; counts per mapped value (the tool prints them). |
| `SiteTerms.php` (new) | Finds the site's ids: species by key, traits by label, the custom fields "Wild locale" and "Lineage note" by label (active only); `missing()` lists what is absent; builds the plant form's `makeup[]`, `traits[]` and `custom[]` input. |
| `SheetImporter.php` | `forApp(App)`; writes through `PlantService::createDirect()` (makeup, traits, the two fields), `GrowerCopyService::update()` (date, source, `show_holder` 1, Received as, Number received; `show_source` left unticked), `LaterReceiptService::add()`, `ReportService::addToCopy()` **Public**, then `GrowerCopyService::end()` with "Passed on" on the date received for a 0. All one transaction. Refuses (RuntimeException) while `missingOnSite()` is not empty. Services called, none changed. |
| `tools/import-sheet.php` | Uses `forApp()`; refuses a real run while fields are missing (a dry run warns and goes on); a refused row is reported `REFUSED` (exit 1), never guessed; prints the value counts. Still test copy only. |

**Tests:** `tests/Import/SheetCellsTest.php` (new: each kind of Locale cell, each of the seven
listed cells, class, shares with Excel's noise, every trait value, the step-1 seam, sources,
both Multiples rows, other Multiples refused); `SheetRowMapperTest.php` (the mapping tests
rewritten: fields, note, Seed, Unsure, Transit, count incl. 0 and refusals, "?", listed
remarks, repeated name, the tally); `SheetImporterTest.php` (makeup, traits, fields, Received
as, number, Public note, Seed, Unsure with no date, 0 passed on, row 228's later receipt,
refusal without a field, plus the kept tests). `WorkbookBuilder.php`, `SheetRow.php`,
`SarraceniaSheet.php` needed no change.

**Suite: 1189 passed, 0 failed** (1164 before; the rest are mine and the other session's).
No Corrections or page test failed. All files UTF-8 without BOM, LF, under 270 lines.

## 2. The dry reading against the plan

Every row of `DB Sample.xlsx` through `SheetRowMapper` + `PlanTally` (scratch script outside
the site; the sheet read, not changed):

| Value | Dry reading | Plan | |
|---|---|---|---|
| Rows planned / refused | 503 / 0 | 503 | = |
| Received as | Division 337, Seed 146, Unsure 20 | 332 + 5, 146, 13 + 7 | = |
| Hybrid class | Pure 272, Primary (SH) 157, Complex 74 | 272, 157, 74 | = |
| Trait states (cells) | Homozygous 58, Het. 53, 50% 31, 66% 3, 25% 3, ? 11 | 58, 53, 31, 3, 3, 11 | = |
| "?" shares left out | 9 cells (rows 17, 106, 291, 300) | rows 17, 106, 291, 300 | = |
| Number received | 1: 381, 2 or more: 120, none/passed on: 2 (rows 133, 134) | 0 on rows 133, 134 | = |
| Date | 502 dates, none 1 (row 425 "Transit") | row 425 | = |
| Locale or Genetics | Wild locale only 89, both 7, Lineage note only 279, neither 128 | 87+2 = 89; 2 split + 5 mixed = 7; 174+8+20+61+14 + 2 (rows 248, 160) = 279; 128 | = |
| Later receipts | 1 (row 228) | row 228 | = |

The seven listed rows and rows 33, 214, 312, 317 were checked by eye: as section 4a's
tables say. **No difference from the plan.** Longest Wild locale 35 characters, longest
Lineage note 59: both fit a short text field (200).

## 3. Seams left for later steps

**For the step 1 session ("Not present (0%)"):**

1. `src/Import/SheetMakeup.php`, `SheetMakeup::NOT_PRESENT = 'not_present'`: a trait cell of 0
   maps to `TraitState::tryFrom(NOT_PRESENT)`; while that is null the row is refused with
   "Not present (0%)" is not on the site yet (import plan, step 1). **Give the new
   `TraitState` case the value `not_present`**, or change this one constant to the value
   chosen. Nothing else in the import changes.
2. `tests/Import/SheetCellsTest.php`, `testANoughtIsNotPresentOnceStepOneHasBuiltIt`: tests
   the refusal now and switches by itself to the mapping once the state exists.
3. `PlanTally` counts states by `TraitState::label()`, so new words with percentages show up
   there unchanged.

No inheritance type is needed by the import (it lives on the trait list, not the row).

**For the step 3 session:** `PlannedRecord::marker()` is still the note's first line and
`SheetImporter::alreadyImported()` still reads it (marked "STEP 3 SEAM"); repeated names are
still separate plants (the remark says "joining rows is import step 3"); `PlannedReceipt`
and the importer's later-receipt loop are ready for joined rows.

## 4. Choices made where the plan left a gap

- **A count of 0 is ended on the date received** (ending needs a date; it is the only date the
  row has). A 0 with no usable date is refused, not guessed. Rows 133 and 134 both have dates.
- **A "?" Locale cell** goes to neither field (as 4a says) **and** is kept as a note line, like
  a "?" share, so nothing the owner wrote is lost.
- **Row 228's later receipt** takes the row's Received as (Division).
- **The listed Locale cells are keyed by text, not row number**, so a reordered later sheet
  still finds them.
- **A dry run on a site without the two fields goes on, with a warning**; a real run refuses.

Nothing here changes an owner's answer.

## 5. Lines to paste (files this session was told not to edit)

**`docs/handoff.md`**, "Start here" (replace the import bullet):

> - **Import step 2 (the mapping) built 2026-12-10** (report `agent-reports/2026-12-10-import-step-2.md`): the importer now writes makeup, traits, "Wild locale"/"Lineage note" (4a approved, "Yes to both"), Received as, Number received (0 = ended "Passed on"), "Multiples" rows 228/229, and Public notes. A dry reading of the sheet matches the plan's counts exactly. Next: step 1 (trait words, "Not present", inheritance; give the new state the value `not_present`, see the report section 3) and step 3 (joined rows, ledger, `--real`). 1189 tests pass. Backups `2026-12-10_import-2-before` and `-done` (both also hold 8e step 3's unfinished files).

**`docs/CHANGELOG.md`** (2026-12-10):

> - Import step 2, the mapping (`src/Import/`): rows map to the plant's makeup and traits, the custom fields "Wild locale" and "Lineage note" (IMPORT_PLAN.md 4a), the collection record's Received as and Number received, a count of 0 as an ended holding "Passed on", the "Multiples" rows 228/229 with a later receipt; notes imported Public. New `SheetMakeup`, `LocaleCell`, `SourceCell`, `SiteTerms`, `PlannedReceipt`, `PlanTally`, `RowRefused`; a value with no rule refuses the row. `SheetImporter::forApp()`. Tests: `tests/Import/SheetCellsTest.php` and the two Import tests reworked. No migration.

**`docs/ARCHITECTURE.md`**, the `src/Import/` paragraph, add:

> The mapping (IMPORT_PLAN.md section 4) is split by column: `SheetMakeup` (class, species shares, traits), `LocaleCell` (Locale or Genetics → "Wild locale" / "Lineage note"), `SourceCell` (sources, the listed "Multiples" rows); `SheetRowMapper` puts them into a `PlannedRecord` and throws `RowRefused` for a value with no rule. `SiteTerms` turns species keys, trait labels and field labels into the site's ids and lists what is missing; `SheetImporter` writes only through the site's services (`PlantService::createDirect()`, `GrowerCopyService::update()`/`end()`, `LaterReceiptService::add()`, `ReportService::addToCopy()`). `PlanTally` counts mapped values for the tool's output.

**`docs/DATA_MODEL.md`:** nothing (no table changed).

**`docs/DECISIONS.md`:** nothing new; if wanted, a note under D163: *section 4a approved by the owner 2026-12-10, "Yes to both"*.

**`docs/REMAINING_WORK_ESTIMATES.md`**, the import line:

> Phase 10 import: step 2 done 2026-12-10 (about 5 points); still to spend 30–41 (steps 1, 3–6).

**`usage-log.md`** (model-routing folder):

> 2026-12-10 import step 2 (the mapping; Opus work session beside 8e-3): 5-hour 9% → 14% (5 points, shared with the 8e-3 session running at the same time), weekly 5% → 6%. Estimate 8–10.

## 6. Usage and backups

- Before: 5-hour 9%, weekly 5%. After: 5-hour 14%, weekly 6%. **About 5 points** (an upper
  bound: job 8e step 3 ran on the same account at the same time), under the 8–10 estimate and
  at the 14% stop line.
- Site-folder backups: `C:\xampp\Sarr_Select_Reg_backups\2026-12-10_import-2-before` and
  `2026-12-10_import-2-done` (whole folder, `src/Photos` included). **Both hold the 8e step 3
  session's unfinished files** as they stood at each moment.

## 7. For the owner

Nothing to decide. Worth a look at the rehearsal (step 4): the choices in section 4 above,
chiefly that rows 133 and 134 are ended on their date received.
