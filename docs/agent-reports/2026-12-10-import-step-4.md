# Import step 4: the rehearsal (2026-12-10)

A side session (Opus 5.5) started by the supervisor session, job 1 of the batch the owner
approved on 2026-12-10 ("Yes, run the batch"). `IMPORT_PLAN.md` section 5 ("Before
anything") and section 6, step 4. No code written; nothing real written. **The test site is
left ON** for the owner (section 6 below).

## 1. What was done

1. Site-folder backup `C:\xampp\Sarr_Select_Reg_backups\2026-12-10_import-step-4-before`
   (robocopy, nothing excluded; `src\Photos` present), with the sheet copied into it:
   `DB Sample.xlsx`, SHA-256
   `f3b88fdd455901713bd7a141a92f7d8fd8c2b2e8c866d44bcd2515497dd4e841` (unchanged since
   step 3). The rehearsal read that copy.
2. `tools\test-env.php beside`: a fresh copy of the real database
   (`storage\database\test-copy.sqlite`) with the five test accounts. `migrate.php status`
   on the copy (variable set, copy beside): every migration to `0047` applied; `run` had
   nothing to do.
3. The two custom fields made **the way the owner will make them**: signed in as Test Admin
   on the test site, Admin > Fields > Plant > Add field, twice: "Wild locale" (Short text)
   and "Lineage note" (Long text), section "Origin", shown to everyone, not required.
4. `tools\import-sheet.php --file=<the backup's copy> --rows=all --dry-run`, then
   `--rows=all`, then `--rows=all` again, all on the copy (holder Test Grower A, the tool's
   default stand-in for the owner). Every command for the copy was preceded by a check that
   `config\test-site.local.php` existed and `SARRREG_TEST_SITE=1` was set. **`--real` was
   never used.**

## 2. The counts

| | Rehearsal | Plan / step 3 |
|---|---|---|
| Rows read / refused / failed | 503 / 0 / 0 | 503 |
| Plants made | **498** (SARR-000004 to SARR-000501) | 498 |
| Collection records | 498 (497 held, 1 ended "Passed on": row 133) | 498 |
| Later receipts | 6 (rows 75, 98, 225, 125, 134 joined; row 228's second clone) | 6 |
| Notes | 473, all public (30 rows had no words, no note) | 473 |
| Notes naming a price | 10 (rows 200–204, 213, 214, 228, 283, 349) | 10 |
| Received as (rows) | Division 337, Seed 146, Unsure 20 | same |
| Hybrid class | Pure 272, Primary (simple) 157, Complex 74 | same |
| Trait states | Homozygous 58, Het. 53, 66% 3, 50% 31, 25% 3, Unsure 11 | same |
| Locale or Genetics | Wild locale only 89, both 7, Lineage note only 279, neither 128 | same |
| Custom-field values | 377 (Wild locale 96 + Lineage note 281) | same |
| Ledger lines | 503 | 503 |
| Time | 2.9 s (dry run 0.1 s) | 2.8 s |
| **Second run** | **SKIPPED 503 rows / 498 plants, nothing added** | all skipped |

Database counts on the copy afterwards: plants 501 (3 already there + 498), collection
records 501, `copy_receipts` 6, reports 473, `import_ledger` 503, `field_values` 377.

**Integrity on the copy** (`check-integrity.php`): 9 of 10 checks ok; "photo rows have their
files" finds 21 (the copy has no photo folder, as always). **The rehearsal record** is in
place: `storage\imports\rehearsals\f3b88fdd…_536172726163656e6961.json` (503 rows, 498
plants, sheet "Sarracenia", report `2026-12-11_033444_test-copy_f3b88fdd4559.txt`). The
three run reports (dry run, run, second run) are in `storage\imports\reports`.

**SARR numbers:** the copy was taken with the real database's 3 plants, so the rehearsal's
numbers (row 2 → SARR-000004 … row 504 → SARR-000501) are the ones the real run will give,
**as long as no other plant is added on the real site first**.

## 3. The pages, timed

PHP's own server on the test site (one request at a time), `curl`, the middle of three
loads. Everything is fast; nothing to fix for speed.

| Page | Who | Time | Size |
|---|---|---|---|
| `/` | visitor / Grower A / Admin | 15–17 ms | 6.5–8 KB |
| `/plants` (page 1 of 11) | visitor / Admin | 28 / 33 ms | 90 KB |
| `/plants?page=2` | visitor | 31 ms | 89 KB |
| `/plants?q=flava` (133 match) | visitor | 31 ms | 90 KB |
| `/plants?q=SARR-000077` | visitor | 12 ms (303 to the plant) | — |
| `/plants?class=complex_hybrid` (74) | visitor | 28 ms | 90 KB |
| `/plants?species=1` (77, Alata) | visitor | 28 ms | 89 KB |
| `/plants?trait=10` (47), `trait=11&trait_is=shows` (7), `trait=12&trait_is=carries_possible` (26) | visitor | ~28 ms | — |
| a plant's page (SARR-000004, -077, -126, -134, -227) | visitor | 24–26 ms | 9.5–12 KB |
| the same, as Admin (moderator tools) | Admin | 26 ms | 21 KB |
| `/growers/4` (Test Grower A, 498 records) | visitor / Grower A / Admin | 20 / 25 / 23 ms | 25 / 28 / 37 KB |
| `/my/collection` (page 1 of 10) | Grower A | 17 ms | 36 KB |
| `/growers`, `/crosses`, `/about` | visitor | 11–14 ms | 5–10 KB |
| `/admin/users`, `/admin/fields/plant` | Admin | 14–17 ms | 10–23 KB |

In the browser pane, a full load (page, styles, script) in a 375-px frame: 45–70 ms for each
of `/`, `/plants`, four plant pages, `/growers`, `/growers/4`, `/my/collection`,
`/crosses`, `/about`; **no page is wider than the phone** (no sideways scroll of the page).
Looked at, at desktop and phone width: the Plants list, plant SARR-000077 (joined rows 290 +
75), SARR-000126 (rows 124 + 134), SARR-000134 (row 133), Test Grower A's page.

## 4. What was seen

- The joined plants read as planned: SARR-000077's Collections table has Test Grower A,
  Feb 2025, Division, 1, TerreAcrocs, then "Later receipt", Feb 2025, Division, 1, DC; its
  Lineage note "MK F174 Marston Exotics 1999; 100% het. for Lidless"; header pills
  "Pure Species", "Lidless Het.".
- SARR-000126 (rows 124 + 134): the later receipt's Number shows "Not recorded"; its note
  (May 12, 2025) ends "Count 0 in the sheet: this receipt was passed on." As designed (D165 (4)).
- **SARR-000134 (row 133, ended "Passed on")**: the plant page says "Not recorded in any
  collection yet." and Evidence "0 growing it now", while its note from the grower shows
  below. "Not recorded … yet" reads wrongly for a plant that was held and passed on.
  **A line for step 5 if the owner agrees** (wording only, e.g. "No one grows it now").
- Test Grower A's page: "Records added 498, Plants held 497, Reports 472". 472 and not 473
  is by design: the count leaves out notes on holdings that have ended (row 133's).
- The Plants list is newest first, so the sheet appears from its last row (SARR-000501,
  row 504) backwards. Not wrong; the owner may want another order (a line for later, not
  step 5 unless asked).
- The browser pane was still signed in as "Test Moderator" from an earlier test copy: a
  session cookie of an older copy stays signed in on a fresh copy when the user id matches
  (ids are made in the same order). Harmless on a test copy; noted only.

## 5. Names already on the real site (read-only query)

The real database's plants (read with `PRAGMA query_only`), against the sheet's 503 names:

| Real plant | Same name in the sheet? | Near names |
|---|---|---|
| #1 xMoorei Hot Lips | no | rows 357, 436, 481 "xMoorei (Hot Lips x Adrian Slack)" (a cross with it as parent) |
| #2 Alata (R/B x Dark Streak) | no | **row 427 "Alata (Red/Black 9501 Botanique x Dark Streak)"**, perhaps the same plant; row 425 "Alata 'Dark Streak" JA" |
| #3 Sarracenia xMoorei "Yellow Hornet" | no | **row 339 "xMoorei "Yellow Hornet" HP"**, perhaps the same cultivar; rows 499, 500 crosses with it as parent |

**No sheet row shares a name with a real plant**, so the real run makes no duplicate by
name; rows 427 and 339 would become plants of their own beside real #2 and #3. Whether they
are the same plants is the owner's call (join afterwards with Merge, or leave them).

**Note: the real database now holds 3 plants, not 2.** Plant #3 ("Yellow Hornet",
Registered Cultivar, ICPS) was added by the owner's account at 03:31 UTC on 2026-12-11
(19:31 local, 2026-12-10), minutes before this session's backup; this session did not
make it. Collection records 3, ledger lines 0, reports 0, custom-field values 0.

## 6. For the owner to look at (the test site is ON)

**How to open it:** the test site runs at **http://localhost:8081/** (started with
`C:\xampp\php\php.exe tools\test-env.php serve` from `C:\xampp\htdocs\Sarr_Select_Reg`; if
the address does not answer, run that command again in a PowerShell window and leave it
open). Sign in as **Test Grower A** (`test-grower-a@example.test`, the holder of the 498
plants) or **Test Admin** (`test-admin@example.test`); the passwords are in
`C:\xampp\htdocs\Sarr_Select_Reg\storage\test-accounts.txt`. Your own account is in the copy
too. A yellow banner says "Test copy"; nothing done there reaches the real site.

**Look at first:**

1. The five joined plants: http://localhost:8081/plants/SARR-000077 (rows 290 + 75),
   SARR-000100 (307 + 98), SARR-000114 (112 + 225: Wild locale "N. Florida", Veinless "?"),
   SARR-000121 (119 + 125), SARR-000126 (124 + 134).
2. Rows 133 and 134: SARR-000134 (ended "Passed on"; see section 4 about its wording) and
   row 134's note on SARR-000126.
3. A row with no note (30 rows): e.g. SARR-000030, SARR-000031, SARR-000172.
4. A "?" Locale cell (kept as "?" in the note): SARR-000012 (row 10), SARR-000046 (row 44).
5. The ten notes naming a price (all public; switch any to private on its Edit page):
   SARR-000200 to SARR-000204, SARR-000213, SARR-000214, SARR-000227 (row 228, with its later
   receipt from Danny Powell), SARR-000282 (row 283), SARR-000346 (row 349).
6. The doubted names kept apart: SARR-000120 and SARR-000288 (rows 118, 289);
   SARR-000354, SARR-000433 and SARR-000478 (rows 357, 436, 481, "Hot Lips x Adrian Slack").
7. The pages section 5 point 5 names: http://localhost:8081/plants with the class, species
   and trait filters; http://localhost:8081/my/collection (as Test Grower A);
   http://localhost:8081/growers and http://localhost:8081/growers/4.

**The 20-row check, ready for the real run** (picked at random, seed 20261210; compare each
with the sheet; the same numbers apply on the real site after step 6 if nothing is added first):

| Sheet row | List # | Name | Plant |
|---|---|---|---|
| 68 | 67 | Purpurea Ornata CF | SARR-000070 |
| 87 | 86 | xHarperi F2 Berkeley Co, SC | SARR-000089 |
| 88 | 87 | Flava Ornata Bulloch Co Wavy Lid Clone GSF-673 | SARR-000090 |
| 92 | 91 | Flava Ornata BV FP F19 | SARR-000094 |
| 137 | 136 | Purpurea Tattnall x Purp "Buddha Belly" | SARR-000137 |
| 146 | 145 | Leucophylla "burgundy" | SARR-000146 |
| 197 | 196 | xAreolata 'White Knight' MBRS | SARR-000197 |
| 210 | 209 | Leucophylla "Vigorous,White, Shapely" | SARR-000210 |
| 243 | 242 | Flava Ornata Outlaw Jimbo's Clone | SARR-000242 |
| 253 | 252 | Alata "Veinless" SA07 EU | SARR-000252 |
| 260 | 259 | Flava Ornata "Heavy veined" PW F38 RvL FL09 | SARR-000259 |
| 270 | 269 | Flava 'Kimber's Sister' | SARR-000269 |
| 293 | 292 | x(Flava Ornata x Mitchelliana) TA Clone B | SARR-000291 |
| 297 | 296 | Rubra "AnthoFree" | SARR-000295 |
| 299 | 298 | x(xMoorei 'Dan Winter' x Purp. Venosa AF) | SARR-000297 |
| 323 | 322 | Alata var. Alata "Harrison Co, MS" | SARR-000320 |
| 382 | 381 | Flava Black Veins Bulloch Co GA Clone B | SARR-000379 |
| 387 | 386 | Leucophylla Liberty FTK | SARR-000384 |
| 429 | 428 | Purpurea Gibbosa JA | SARR-000426 |
| 459 | 458 | xCatesbaei (flava ornata x rosea Heavy Veined)PF | SARR-000456 |

Each at `http://localhost:8081/plants/<plant>`. Compare: name, class and species shares,
traits, Wild locale / Lineage note, date received, Received as, number, source, the note.
Plus the joined, kept-apart and ended rows of point 1, 2 and 6.

**How to switch it off** (when the owner has finished looking): stop the server window
(Ctrl+C, or close it), then in PowerShell:

```
C:\xampp\php\php.exe C:\xampp\htdocs\Sarr_Select_Reg\tools\test-env.php off
```

It deletes the copy and `config\test-site.local.php`. **The rehearsal record stays**
(`storage\imports\rehearsals`): it is what lets `--real` run in step 6. If step 5 changes
the tool, the rehearsal is run again on a fresh copy and writes a new record.

## 7. For step 5 (only what the owner asks for)

- The ended plant's wording "Not recorded in any collection yet" (section 4).
- Rows 427 and 339 against real plants #2 and #3: leave as separate plants, or merge after
  the real run (the site's Merge), or join them in the tool (new code).
- The Plants list's order (newest first), if the owner wants the sheet's order.

## 8. Checks at the end

- Suite: **1221 passed, 0 failed** (variable unset).
- Real database (variable unset): 3 plants, 3 collection records, 0 later receipts,
  0 reports, **0 ledger lines**, 0 custom-field values; `check-integrity.php` "10 checks,
  nothing found", exit 0. `test-env.php status`: the site itself uses the real database; the
  test site is ready at :8081.
- The real site answers on `/`, `/plants`, `/crosses`, `/growers`, `/about` (200, 13–27 ms).
- No file under `src`, `templates`, `tools`, `tests`, `database` or `config` changed (the
  test-site files `test-env.php` made excepted). Scratch scripts only in the session's
  scratchpad, read-only.
- Backups: `2026-12-10_import-step-4-before` (with the sheet) and `2026-12-10_import-step-4-done`.

## 9. Usage

Read with `get_usage`: before, 5-hour **29%** (resets 2026-12-11 07:00 UTC), weekly 8%,
Fable weekly 4%; after, 5-hour **32%**, weekly 8%, Fable weekly 4%. About 3 points of the
window (estimate 6–8). No sub-agents.
