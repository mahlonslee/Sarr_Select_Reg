# Name marks, build session B and the rehearsal again (2026-12-10)

Jobs 2b and 3 of the name-marks batch (D166), one side session (Opus 5.5) started by the
supervisor session, under batch approval. `NAME_MARKS_PLAN.md` section 9, steps 3 and 4,
then "Job 3, the rehearsal again". **Both parts finished. 495 plants. The test site is left
ON for the owner** (section 2.5).

---

## Part 1: build session B

### What was built

- **`Import\SheetRowMapper`**: the plant's name is `Core\NameMarks::strip()` of column B. The
  row keeps the sheet's text, so the import ledger's `row_name` is the name as typed.
- **`Import\RowJoiner::nameKey()`** (new): `ParentName::key(NameMarks::strip($name))`, the form
  in which rows are compared. `RowJoiner::join()` and `KEPT_APART` use it, and so does
  `tools\import-sheet.php` when `--rows=N` brings every row of a picked name, so a plant is
  never split between two runs (row 102 picked brings row 229). This was not in the plan's
  file list; without it a random pick could split the newly joined groups (D167 (2)).
- **`Import\ImportReport`**: after the totals, one line: *"Names whose quotation marks were
  taken out (D166; the ledger keeps the sheet's text): N rows."* On `DB Sample.xlsx`, 196.
- **`tools/seed-test-data.php`**: the large seed's plants at Cultivar and above get the clone
  name `Cultivar N`, the name `PlantName::forStage("Load Cultivar N", …)` gives
  (`Load 'Cultivar N'`, `Load "Cultivar N"`) and `name_key` from `PlantName::key()`.
  **Proved on a throw-away copy** (made at the start of part 2, after the old test site was
  switched off, then deleted): `seed-test-data.php --size=large`, then
  `check-integrity.php`: "Plant names and name keys by stage" **ok**; the only findings were
  the two photo-file checks, as on every seeded copy (20 photo rows without files, 128 files
  of the "big copy" with no row).

### Tests (1248 → 1251, all pass)

- `RowJoinerTest::testNamesThatDifferOnlyByTheirQuotationMarksAreOnePlant`: rows 102 + 229
  and 133 + 199 + 207 with the sheet's own spellings, dates and sources; one plant each; an
  F2 name stays apart; row 229 makes the record, row 102 a later receipt; the Claret plant
  not ended, row 133's note with the "passed on" line; the report's new line counts 5 rows.
- `SheetRowMapperTest::testTheNameComesInWithoutItsQuotationMarks`: `x'Dragon Queen'` →
  `x Dragon Queen`; `xMoorei 'Wilkerson's Red"` → `xMoorei Wilkerson's Red`, the row keeping
  the sheet's text, no remark.
- `ImportLedgerTest::testANameComesInWithoutMarksWhileTheLedgerKeepsTheSheetsText`: written to
  a test database: one plant `xMoorei Wilkerson's Red` (key without marks), the two ledger
  lines with the sheet's texts, a second run skips.

### Files changed

`src/Import/SheetRowMapper.php`, `RowJoiner.php`, `ImportReport.php`; `tools/import-sheet.php`
(the pick), `tools/seed-test-data.php`; `tests/Import/RowJoinerTest.php`,
`SheetRowMapperTest.php`, `ImportLedgerTest.php`. All UTF-8 without BOM, LF; every changed
file under 400 lines except `seed-test-data.php` (1106; it was 1100 before). No migration.

### Checks before part 2

Suite **1251 passed, 0 failed**; `check-integrity.php` on the real database (variable unset):
11 checks, nothing found, exit 0. Backup before: `2026-12-10_name-marks-b-before`.

---

## Part 2: the rehearsal again

### 2.1 What was done

1. The sheet: `C:\Users\mahlo\Downloads\DB Sample.xlsx`, SHA-256
   `f3b88fdd455901713bd7a141a92f7d8fd8c2b2e8c866d44bcd2515497dd4e841`, **unchanged**. Copied into
   the backup `2026-12-10_name-marks-b-before`; the runs read that copy.
2. `test-env.php off` (the old rehearsal copy deleted; the PHP server on :8081 left running,
   it was started by an earlier session), then the throw-away seeded copy of part 1, `off`
   again, then `beside`: a fresh copy of the real database with the five test accounts.
   `migrate.php status` on the copy: every migration to **`0048`** applied; `run`: nothing to do.
3. The two custom fields made through Admin > Fields > Plant > Add field, signed in as Test
   Admin (by `curl` posting the site's own form, with its token): "Wild locale" (Short text)
   and "Lineage note" (Long text), section "Origin", public, not required.
4. `import-sheet.php --rows=all --dry-run`, then `--rows=all`, then `--rows=all` again, holder
   Test Grower A. Before every command for the copy: `config\test-site.local.php` present and
   `SARRREG_TEST_SITE=1` set. **`--real` was never used; nothing ran against the real
   database in part 2** except read-only queries and the integrity check at the end.

### 2.2 The counts

| | Now | Plan | First rehearsal |
|---|---|---|---|
| Rows read / refused / failed | 503 / 0 / 0 | 503 / 0 | 503 / 0 |
| Plants | **495** (SARR-000004 to SARR-000498) | **495** | 498 |
| Later receipts | 9 | (6 + 3) | 6 |
| Holdings ended | 0 | (row 133 now a receipt) | 1 |
| Notes | 473, all public | — | 473 |
| Custom-field values | 374 | — | 377 |
| Ledger lines | 503 | 503 | 503 |
| Rows whose name lost a mark | 196 | (193 names) | — |
| Time | 2.9 s | — | 2.9 s |
| **Second run** | **SKIPPED 503 rows / 495 plants** | all skipped | all skipped |

Copy afterwards: plants 498 (3 real + 495), collection records 498, later receipts 9, notes
473, ledger 503. All 495 imported plants at Individual. 374 field values, not 377: a joined
plant holds one value per field, its rows' texts joined (SARR-000104's Lineage note "F status
unknown, natural hybrid; 50% Flava 50% Leucophylla"; SARR-000134's "Mike King F25C; MK F25C
Claret"), so the two new groups hold 3 values fewer. 196 rows, not 193: the plan's list counts
names of the first rehearsal's plants, and three of those plants were two marked rows each.

**The one SQL query** (imported plants whose name holds `"`, `“`, `”`, `„`, `‘`, or a `'`/`’`
at the start or end of a word): **0**. A second check in PHP with the rule "a `'` or `’` not
between two letters or digits": **0**.

**Integrity on the copy:** 10 of 11 ok, including the new name check; "photo rows have their
files" finds 21 (the copy has no photo files, as always).

**The rehearsal record** was rewritten for the same fingerprint:
`storage\imports\rehearsals\f3b88fdd…_536172726163656e6961.json`, 503 rows, **495 plants**,
report `2026-12-11_045244_test-copy_f3b88fdd4559.txt` (the dry run and the second run's
reports are beside it in `storage\imports\reports`). `--real` still needs the owner's own yes.

### 2.3 What was checked, one by one

**The tricky names of plan section 4**, all as listed:

| Row | Plant | In the sheet | Now |
|---|---|---|---|
| 270 | SARR-000266 | `Flava 'Kimber's Sister'` | Flava Kimber's Sister (the example plant, now at Select, 2.4) |
| 229 | SARR-000104 | `xMoorei 'Wilkerson's Red"` | xMoorei Wilkerson's Red |
| 431 | SARR-000425 | `xMoorei 'Wilkerson's White Knight" BG` | xMoorei Wilkerson's White Knight BG |
| 107 | SARR-000109 | `x'Dragon Queen'` | x Dragon Queen |
| 432 | SARR-000426 | `xMoorei (Leucophylla “Covington” x”Elvis Wilkerson”)` | xMoorei (Leucophylla Covington x Elvis Wilkerson) |
| 298 | SARR-000293 | `x(Oreophila “Centre, AL” X Flava  ‘Waccamaw")` (two spaces in the sheet) | x(Oreophila Centre, AL X Flava Waccamaw) |
| 320 | SARR-000314 | `xSoperii (Alata ‘Night’ X Flava " Waccamaw")` | xSoperii (Alata Night X Flava Waccamaw) |
| 468 | SARR-000462 | `xExcellens (Prometheus” x Leuco HCW F)` | xExcellens (Prometheus x Leuco HCW F) |
| 448 | SARR-000442 | `(Alata "Night" x Alata "Black Orgel's Orchids") FTK` | (Alata Night x Alata Black Orgel's Orchids) FTK |
| 84 | SARR-000086 | `Flava 'Bulloch Co BV' X Flava 'Pastel' - Red selections` | Flava Bulloch Co BV X Flava Pastel - Red selections |
| 18 | SARR-000020 | `Flava ‘Goldie’ x Flava Ornata BV “Bulloch Co”` | Flava Goldie x Flava Ornata BV Bulloch Co |
| 210 | SARR-000208 | `Leucophylla "Vigorous,White, Shapely"` | Leucophylla Vigorous,White, Shapely |
| 333 | SARR-000327 | `x((Doreen’s Colossus x purpurea heterophylla) x Grendel’s Sister) JA` | unchanged |

**Rows 102 + 229: one plant, SARR-000104** `xMoorei Wilkerson's Red`. Row 229 (Rob Co,
2024-11-26, 1) **was received first and makes the collection record**; row 102 (FTK,
2024-12-19, 2) is the later receipt. Each row has its own note. *Differs from the plan's
wording* (section 6 expected row 102 first); the rule "the earliest makes the record" (D165)
decides it, D167 (3).

**Rows 133 + 199 + 207: one plant, SARR-000134** `Flava Rubricorpora Claret MK F25C`, **still
held** (not ended). Row 207 (Mike Wang, 2024-08-27) makes the record; row 199 (Mike King,
2025-04-11, 1) and row 133 (GC Italia, 2025-05-12, no number) are later receipts. Row 133's
note ends *"Count 0 in the sheet: this receipt was passed on."* So the first rehearsal's
point about the ended plant ("Not recorded in any collection yet") no longer arises in this
sheet: no imported holding is ended.

**The example plant, by hand on the copy** (SARR-000266, `Flava Kimber's Sister`, row 270):

1. Moved to Cultivar (as Test Moderator) with no clone name: **refused**, *"SARR-000266 has no
   clone name. From Cultivar upward the site puts the clone name in quotation marks: …"*; no
   history line written.
2. Edit page: Clone name `Kimber's Sister`, Full name left as typed (a reason is asked of a
   Moderator editing another grower's plant). Saved.
3. Moved to Cultivar: **`Flava 'Kimber's Sister'`** (title and heading).
4. Moved to Registered Cultivar (as Test Admin; a Moderator's list stops at Cultivar):
   **`Flava "Kimber's Sister"`**.
5. Moved back to Select: **`Flava Kimber's Sister`**, no marks. `name_key` stayed
   `flava kimber's sister` throughout; three stage-history lines; the name check still ok.

The plant is left at **Select with its clone name filled**, as the example.

### 2.4 Things that differ from the plan, or were not checked

- Row 229, not row 102, is the first receipt of SARR-000104 (above; D167 (3)).
- The report counts 196 rows, the plan's list 193 names (explained in 2.2).
- Field values 374 (the first rehearsal had 377; explained in 2.2).
- **Not re-checked this time:** the page timings and the phone-width look of step 4 (nothing
  in this job touches pages; the Plants list answered in 34 ms), the near names of real
  plants (below, still apply), the 20-row comparison against the sheet (the owner's, at step 6).
- The browser pane was still signed in as "Test Moderator" from an older copy (a cookie of an
  old copy stays valid when the user id matches), as step 4 noted. Harmless on a test copy.

### 2.5 For the owner (the test site is ON)

**How to open it:** **http://localhost:8081/** (PHP's own server; if the address does not
answer, run `C:\xampp\php\php.exe C:\xampp\htdocs\Sarr_Select_Reg\tools\test-env.php serve`
in a PowerShell window and leave it open). Sign in as **Test Grower A**
(`test-grower-a@example.test`, holder of the 495 plants) or **Test Admin**
(`test-admin@example.test`); the passwords are new (the copy is new) and are in
`C:\xampp\htdocs\Sarr_Select_Reg\storage\test-accounts.txt`. A yellow banner says "Test copy";
nothing done there reaches the real site.

**Look at first** (each at `http://localhost:8081/plants/<plant>`):

1. **The names without marks**: the Plants list, and the tricky names of 2.3.
2. **The joined plants.** New since D166: **SARR-000104** (rows 229 + 102) and **SARR-000134**
   (rows 207 + 199 + 133, with row 133's "passed on" note). As before: SARR-000077 (rows
   290 + 75), SARR-000100 (307 + 98), SARR-000114 (112 + 225), SARR-000121 (119 + 125),
   SARR-000126 (124 + 134, row 134's "passed on" note).
3. **The example plant SARR-000266** (Select, clone name "Kimber's Sister"): its stage history
   shows the moves. **Try promoting a plant yourself**, as Test Admin: open a plant, click
   **Edit**, fill **Clone name** with the words of the name that are the clone (for
   SARR-000100 `Waccamaw`, for SARR-000121 `Kimber Red Ruffles`), leave Full name as it is,
   Save; then on the plant's page under "Change the stage" pick Cultivar, write a note, and
   click **Change the stage**. The name shows single marks; at Registered Cultivar double;
   below Cultivar none. Without a clone name the move is refused with a sentence saying what
   to fill.
4. **The four names whose brackets are not a cross** (plan section 5; build nothing, tidy the
   sheet if wanted): SARR-000275 (row 279, `xAerolata het. for AF (? unknown pollen
   parent)`), SARR-000418 (row 424, `xMoorei (Leah Wilkerson)`), SARR-000476 (row 482, `Leuco
   A x B (Hybrid? Doesn't look like Franklin Co)`), SARR-000365 (row 371, `xExornata (Alata
   Bulbous Jasper x Purp Montana Select MW`, bracket never closed).
5. **The doubted names kept apart:** SARR-000120 and SARR-000285 (rows 118, 289);
   SARR-000351, SARR-000430 and SARR-000475 (rows 357, 436, 481).
6. **Near names of real plants** (unchanged question for step 5): row 339 → SARR-000333
   `xMoorei Yellow Hornet HP` beside real #3 (Yellow Hornet); row 427 → SARR-000421 `Alata
   (Red/Black 9501 Botanique x Dark Streak)` beside real #2; row 425 → SARR-000419.
7. Rows with no note: e.g. SARR-000030, SARR-000031, SARR-000172. A "?" Locale cell:
   SARR-000012 (row 10), SARR-000046 (row 44). The ten notes naming a price: SARR-000199 to
   SARR-000203 (rows 200–204), SARR-000211, SARR-000212 (rows 213, 214), SARR-000225 (row
   228), SARR-000279 (row 283), SARR-000343 (row 349).

**The 20-row check, new numbers** (the same 20 rows as step 4, seed 20261210; from row 199
on the numbers are lower than in step 4; the real run gives these if nothing is added to the
real site first):

| Sheet row | List # | Name now | Plant |
|---|---|---|---|
| 68 | 67 | Purpurea Ornata CF | SARR-000070 |
| 87 | 86 | xHarperi F2 Berkeley Co, SC | SARR-000089 |
| 88 | 87 | Flava Ornata Bulloch Co Wavy Lid Clone GSF-673 | SARR-000090 |
| 92 | 91 | Flava Ornata BV FP F19 | SARR-000094 |
| 137 | 136 | Purpurea Tattnall x Purp Buddha Belly | SARR-000137 |
| 146 | 145 | Leucophylla burgundy | SARR-000146 |
| 197 | 196 | xAreolata White Knight MBRS | SARR-000197 |
| 210 | 209 | Leucophylla Vigorous,White, Shapely | SARR-000208 |
| 243 | 242 | Flava Ornata Outlaw Jimbo's Clone | SARR-000239 |
| 253 | 252 | Alata Veinless SA07 EU | SARR-000249 |
| 260 | 259 | Flava Ornata Heavy veined PW F38 RvL FL09 | SARR-000256 |
| 270 | 269 | Flava Kimber's Sister (example plant, at Select) | SARR-000266 |
| 293 | 292 | x(Flava Ornata x Mitchelliana) TA Clone B | SARR-000288 |
| 297 | 296 | Rubra AnthoFree | SARR-000292 |
| 299 | 298 | x(xMoorei Dan Winter x Purp. Venosa AF) | SARR-000294 |
| 323 | 322 | Alata var. Alata Harrison Co, MS | SARR-000317 |
| 382 | 381 | Flava Black Veins Bulloch Co GA Clone B | SARR-000376 |
| 387 | 386 | Leucophylla Liberty FTK | SARR-000381 |
| 429 | 428 | Purpurea Gibbosa JA | SARR-000423 |
| 459 | 458 | xCatesbaei (flava ornata x rosea Heavy Veined)PF | SARR-000453 |

Compare each with the sheet: name (now without marks), class and species shares, traits,
Wild locale / Lineage note, date received, Received as, number, source, the note.

**How to switch it off** (when finished looking): stop the server window (Ctrl+C, or close
it), then in PowerShell:

```
C:\xampp\php\php.exe C:\xampp\htdocs\Sarr_Select_Reg\tools\test-env.php off
```

It deletes the copy; the rehearsal record stays (it is what lets `--real` run in step 6).

### 2.6 Checks at the end

- Suite: **1251 passed, 0 failed** (variable unset).
- Real database (variable unset): **3 plants, 0 ledger lines**, 3 collection records, no
  custom fields; `check-integrity.php` "11 checks, nothing found", exit 0.
- Test site: on (beside), answers at :8081 (`/plants` 200, 34 ms), 495 imported plants, none
  with a quotation mark, all at Individual except the example plant (Select).
- Backups: `C:\xampp\Sarr_Select_Reg_backups\2026-12-10_name-marks-b-before` (with the sheet)
  and `2026-12-10_name-marks-b-done`.

---

## Documents

Merged session A's paste-ready lines and this session's: `CHANGELOG.md` (two entries),
`ARCHITECTURE.md` ("A plant's name in parts"), `DATA_MODEL.md` (the name-in-parts row),
`DECISIONS.md` **D167** (the × rule from A; picking and joining by the plain name; which row
makes the record; rows vs names counted), `IMPORT_PLAN.md` (status, section 3's 495, step 4
rehearsed again, section 8), `NAME_MARKS_PLAN.md` (status, section 10),
`REMAINING_WORK_ESTIMATES.md`, `usage-log.md` (A's row and this one), `handoff.md` ("Start
here" replaced).

## Usage

Read with `get_usage`: before, 5-hour **41%**, weekly 9%, Fable weekly 5%; between the
parts 42%, weekly 10%; after, 5-hour **44%**, weekly 10%, Fable weekly 5%. About 3 points
for both parts (estimate 5–8). No sub-agents.
