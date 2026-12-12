# Import step 6, the real run (2026-12-10)

One side session (Opus 5.5) started by the supervisor session, on the owner's words to the
supervisor "proceed with the real import" and, for the two fields, "make them for me before
the import" (D168). **The import is done: the real database holds 498 plants, the 3 it had
and 495 imported (SARR-000004 to SARR-000498), with exactly the rehearsal's counts.**

How it went: the session did the checks, switched the test site off and made the two fields.
**Claude Code's permission check refused the `--real` command for the session**, so the
session stopped there and did not try to get round the refusal. **The owner then ran the
backup and the `--real` command themselves in PowerShell.** The session did every check
afterwards, read-only. D168 makes this the way a real run is done from now on.

## 1. Before the run

1. **Checks:** the sheet's SHA-256 `f3b88fdd455901713bd7a141a92f7d8fd8c2b2e8c866d44bcd2515497dd4e841`,
   unchanged; suite **1251 passed, 0 failed**; `check-integrity.php` on the real database, 11
   checks, nothing found, exit 0; the real database held 3 plants, 3 collection records, 0
   later receipts, 0 notes, 0 ledger lines, 0 field definitions, 1 user; migrations to `0048`.
2. **Site-folder backup** `C:\xampp\Sarr_Select_Reg_backups\2026-12-10_real-run-before`
   (robocopy /E, nothing excluded, `src\Photos` present), with the sheet copied into it.
3. **Test site off.** The server on port 8081 was the test site's (`tools/test-env.php
   serve` and its child `php -S localhost:8081 … tools/test-site-router.php`); both stopped.
   `tools\test-env.php off` deleted `test-site.local.php`, `test-accounts.txt` and
   `test-copy.sqlite`. `SARRREG_TEST_SITE` is not set (process, user or machine). The
   rehearsal record `storage\imports\rehearsals\f3b88fdd…_536172726163656e6961.json` kept.
4. **The two custom fields, on the real site** (D168 (1)). Data backup first
   (`2026-12-11_052927`, verified). A short script in the session's scratchpad called
   `FieldDefinitionService::create()` twice with user 1 (the owner, Admin) acting; no direct
   SQL. Field 1 `wild_locale` "Wild locale", Short text; field 2 `lineage_note` "Lineage
   note", Long text; both for plants, section "Origin", public, not required, active. Checked:
   both rows; two change-log lines by user 1; the Admin > Fields > Plant list
   (`FieldRepository::forRecordType`) shows both; the importer's `missingOnSite()` finds
   nothing; integrity exit 0.
5. **Dry run on the real database: the tool has none.** Without `--real` it refuses ("the
   test copy is not in use"), and `--real` with `--dry-run` is refused by its options. The
   tool's own planning step (`ImportRun::plan`, which reads only the sheet) was run instead:
   **503 rows, 495 plants, 0 refused**.
6. **The session's `--real` command** (after a fresh verified backup `2026-12-11_053014`)
   **was refused by Claude Code's permission check before it ran.** Checked: nothing written.

## 2. The run (by the owner)

The owner ran `tools\backup.php make` (**backup `2026-12-11_053313`: the one from just
before the run**), then `tools\import-sheet.php --file=… --rows=all --real --holder=<their
Admin email>`, and typed the confirming words. **The tool's report:
`storage\imports\reports\2026-12-11_053408_real_f3b88fdd4559.txt`** (604 lines): holder the
owner; planned 495 plants, 0 refusals; "Totals, rows: IMPORTED 503"; "Totals, plants:
IMPORTED 495"; 495 collection records, 9 later receipts, 473 notes (all public); 196 rows
whose marks were taken out; Received as Division 337, Seed 146, Unsure 20; class Pure
species 272, Primary hybrid 157, Complex hybrid 74; rows refused: none; 14.5 seconds. The
joined and kept-apart rows are listed as in the rehearsal (229 + 102, 207 + 199 + 133 and
the five older pairs joined; 118/289 and 357/436/481 kept apart).

## 3. The counts, against the rehearsal

| | Real run | Rehearsal |
|---|---|---|
| Rows read / refused / failed | 503 / 0 / 0 | 503 / 0 / 0 |
| Imported plants | **495** (ids 4–498, SARR-000004 to SARR-000498) | 495 (SARR-000004 to SARR-000498) |
| Plants in all | 498 (497 Individual, plant 3 Registered Cultivar) | 498 |
| Imported plants at Individual | 495 | 495 (one moved to Select by hand on the copy) |
| Collection records of imported plants / held by the owner | 495 / 495 | 495 (Test Grower A) |
| Later receipts | 9 | 9 |
| Holdings ended | 0 | 0 |
| Notes | 473, all public | 473, all public |
| Custom-field values | 374 | 374 |
| Ledger lines | 503 (503 distinct sheet rows, 2–504, this fingerprint) | 503 |
| Rows whose name lost a mark | 196 | 196 |
| Imported names holding a quotation mark | **0** | 0 |
| Time | 14.5 s | 2.9 s |

**Everything matches.** The only difference is the time (14.5 s on the real database against
2.9 s on the copy), which changes nothing. The quotation-mark check looked for `"`, `“`, `”`,
`„`, `‘` anywhere and for `'`/`’` not between two letters or digits. The 3 real plants are
unchanged: 1 xMoorei Hot Lips, 2 Alata (R/B x Dark Streak), 3 Sarracenia xMoorei "Yellow
Hornet" (Registered Cultivar).

**A second run, checked without running it.** The tool skips a row whose file fingerprint,
sheet and row are already in the ledger. All 503 sheet rows (2 to 504) have their line for
fingerprint `f3b88fdd4559…`, sheet "Sarracenia", so a second run would skip all 503. **The
tool was not run a second time** (the supervisor's instruction: no second `--real`).

**After:** `check-integrity.php` 11 checks, nothing found, exit 0; suite **1251 passed, 0
failed**; the real site (`http://localhost/Sarr_Select_Reg`) answers 200 on `/`, `/plants`,
`/growers`, `/crosses`, `/about` and the plant pages SARR-000004, SARR-000104, SARR-000134,
SARR-000208, SARR-000266 and SARR-000498 (each with the right name in its title, 12–33 ms).

## 4. For the owner

**The 20-row check.** These are the rehearsal's 20 rows (seed 20261210). **All 20 have the same
SARR numbers on the real site as in the rehearsal.** Compare each with the sheet: the name (now
without marks), class and species shares, traits, Wild locale / Lineage note, date received,
Received as, number, source and the note.

| Sheet row | List # | Name | Real-site page |
|---|---|---|---|
| 68 | 67 | Purpurea Ornata CF | http://localhost/Sarr_Select_Reg/plants/SARR-000070 |
| 87 | 86 | xHarperi F2 Berkeley Co, SC | http://localhost/Sarr_Select_Reg/plants/SARR-000089 |
| 88 | 87 | Flava Ornata Bulloch Co Wavy Lid Clone GSF-673 | http://localhost/Sarr_Select_Reg/plants/SARR-000090 |
| 92 | 91 | Flava Ornata BV FP F19 | http://localhost/Sarr_Select_Reg/plants/SARR-000094 |
| 137 | 136 | Purpurea Tattnall x Purp Buddha Belly | http://localhost/Sarr_Select_Reg/plants/SARR-000137 |
| 146 | 145 | Leucophylla burgundy | http://localhost/Sarr_Select_Reg/plants/SARR-000146 |
| 197 | 196 | xAreolata White Knight MBRS | http://localhost/Sarr_Select_Reg/plants/SARR-000197 |
| 210 | 209 | Leucophylla Vigorous,White, Shapely | http://localhost/Sarr_Select_Reg/plants/SARR-000208 |
| 243 | 242 | Flava Ornata Outlaw Jimbo's Clone | http://localhost/Sarr_Select_Reg/plants/SARR-000239 |
| 253 | 252 | Alata Veinless SA07 EU | http://localhost/Sarr_Select_Reg/plants/SARR-000249 |
| 260 | 259 | Flava Ornata Heavy veined PW F38 RvL FL09 | http://localhost/Sarr_Select_Reg/plants/SARR-000256 |
| 270 | 269 | Flava Kimber's Sister (at Individual here; moved up only on the copy) | http://localhost/Sarr_Select_Reg/plants/SARR-000266 |
| 293 | 292 | x(Flava Ornata x Mitchelliana) TA Clone B | http://localhost/Sarr_Select_Reg/plants/SARR-000288 |
| 297 | 296 | Rubra AnthoFree | http://localhost/Sarr_Select_Reg/plants/SARR-000292 |
| 299 | 298 | x(xMoorei Dan Winter x Purp. Venosa AF) | http://localhost/Sarr_Select_Reg/plants/SARR-000294 |
| 323 | 322 | Alata var. Alata Harrison Co, MS | http://localhost/Sarr_Select_Reg/plants/SARR-000317 |
| 382 | 381 | Flava Black Veins Bulloch Co GA Clone B | http://localhost/Sarr_Select_Reg/plants/SARR-000376 |
| 387 | 386 | Leucophylla Liberty FTK | http://localhost/Sarr_Select_Reg/plants/SARR-000381 |
| 429 | 428 | Purpurea Gibbosa JA | http://localhost/Sarr_Select_Reg/plants/SARR-000423 |
| 459 | 458 | xCatesbaei (flava ornata x rosea Heavy Veined)PF | http://localhost/Sarr_Select_Reg/plants/SARR-000453 |

**Look at first** (all at `http://localhost/Sarr_Select_Reg/plants/<number>`):

1. **The Plants list** (`/plants`) and **your grower page** (from `/growers`): 498 plants,
   495 of them in your collection.
2. **The two joined plants new since D166:** SARR-000104 `xMoorei Wilkerson's Red` (rows
   229 + 102; row 229 makes the record, row 102 a later receipt) and SARR-000134 `Flava
   Rubricorpora Claret MK F25C` (rows 207 + 199 + 133; two later receipts, row 133's note
   "passed on"; still held).
3. **The five older joined plants:** SARR-000077, -000100, -000114, -000121, -000126.
4. **The three choices left from the rehearsal**, each a small edit on the site if you want it:
   rows 339 and 427, imported as separate plants beside real plants 3 and 2 (SARR-000333
   `xMoorei Yellow Hornet HP`, SARR-000421 `Alata (Red/Black 9501 Botanique x Dark Streak)`);
   the four names whose brackets are not a cross (SARR-000275, -000418, -000476, -000365),
   as typed; the Plants list order (newest first, so the sheet's last rows show first).
5. **Promoting a plant:** each imported plant is at Individual with a plain name. To move one
   to Cultivar: Edit, fill Clone name, Save; then "Change the stage" on its page.
6. **The ten notes naming a price** are public, as all notes start: SARR-000199 to -000203,
   -000211, -000212, -000225, -000279, -000343. Switch any to private on its Edit page.

## 5. Backups

- **Site folder:** `C:\xampp\Sarr_Select_Reg_backups\2026-12-10_real-run-before` (before
  anything, with the sheet) and `2026-12-10_real-run-done` (after, with the documents).
- **Data** (`storage\backups`, `tools\backup.php`): `2026-12-11_052927` (before the fields),
  `2026-12-11_053014` (after the fields), **`2026-12-11_053313` (the owner's, just before the
  import)** and `2026-12-11_053938` (after the import, verified). Making them removed the oldest
  two, `2026-12-08_151341` and `2026-12-09_024358` (the tool keeps the newest 14).
- **To undo the import**, before anything else is entered on the site: restore data backup
  `2026-12-11_053313` (or `053014`, the same data) as `docs/RESTORE_RUNBOOK.md` says. The
  SARR numbers would be free again. Restoring is the owner's decision.

## 6. What was not done or not checked

- No second run of the tool: the "skips all" check comes from the ledger (section 3).
- No sign-in as the owner: the Admin > Fields page itself was not opened; its list was read
  through the repository it uses.
- The owner's own 20-row comparison against the sheet is the owner's (section 4).
- No file under `src`, `templates`, `tools`, `tests`, `database` or `config` changed by the
  session (the `off` command deleted `config\test-site.local.php`, as it always does).

## 7. Usage

`get_usage`: at the start, 5-hour **46%**, weekly 10%, Fable weekly 6%; when stopped, 47%;
after the checks and documents, **49%**, weekly 10%, Fable weekly 6%. About 3 points
(estimate 5–7). No sub-agents.
