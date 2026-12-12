# The owner's open items after the import (2026-12-11)

A session started from the project chat on the owner's "1,2,3 please proceed" (item 1 there:
finish the registry items waiting on the owner). **Read-only on the real database; no code
changed**, so no site-folder backup and no CHANGELOG entry. XAMPP's Apache was off and was
started (`httpd.exe`) so the real site answers at http://localhost/Sarr_Select_Reg/.

## 1. The 20-row comparison, done for the owner

Method: a scratch script read the 20 sheet rows with the import's own `XlsxReader` and
`SarraceniaSheet`, and the same plants from the real database (read-only queries): name,
class, species shares, traits, the two custom fields, the holding (date, received as,
number, source) and the note.

**All 20 match the sheet.** Names lost only their quotation marks (D166); classes, shares,
traits, dates, Received as ("?" became Unsure on row 299), numbers, sources and notes are as
typed. Points to glance at, all faithful to the sheet (none is an import fault):

| Row | Plant | Point |
|---|---|---|
| 146 | SARR-000146 Leucophylla burgundy | The sheet says class **SH** with 100% Leucophylla, so the site shows "Simple hybrid" with one species; and its Locale cell "Registered Cultivar" became the Lineage note. Fix on the sheet or the plant's Edit page if wanted. |
| 87, 197, 260, 270, 293, 297, 299 | e.g. SARR-000089 | A Locale cell that repeats the makeup ("50% Minor 50% Flava", "100% Flava") went into Lineage note, so the page says it twice. |
| all | all | **Source ("From") is hidden from visitors** on all 495 imported holdings ("Show who I received this from" starts unticked, D159 (f)); only the owner sees it. |

## 2. The three choices left from the rehearsal

1. **Rows 339 and 427 beside real plants 3 and 2.**
   - SARR-000002 `Alata (R/B x Dark Streak)` (made 2026-12-06) has an empty holding: no date,
     source or note. SARR-000421 `Alata (Red/Black 9501 Botanique x Dark Streak)` has the
     full name, date 2026-02-23, Courting Frogs, and a long note.
   - SARR-000003 `Sarracenia xMoorei "Yellow Hornet"` is the Registered Cultivar (ICPS name
     set) with an empty holding. SARR-000333 `xMoorei Yellow Hornet HP` has the purchase
     (2025-06-14, Hungry Plants) and the long pedigree note.
   - The site's Merge (Moderator, on the plant's page) removes the merged record and forwards
     its address; it moves parent links only, **not holdings or notes**.
   - **Recommended:** merge SARR-000002 into SARR-000421 (nothing is lost). For Yellow
     Hornet, keep SARR-000003 (the cultivar): copy 333's date, source, number and note onto the
     owner's holding of plant 3, then merge SARR-000333 into SARR-000003.
2. **The four names whose brackets are not a cross:** SARR-000275 `xAerolata het. for AF (?
   unknown pollen parent)`, SARR-000418 `xMoorei (Leah Wilkerson)`, SARR-000476 `Leuco A x B
   (Hybrid? Doesn't look like Franklin Co)`, SARR-000365 `xExornata (Alata Bulbous Jasper x
   Purp Montana Select MW` (bracket never closed). **Recommended:** close 365's bracket; leave
   the other three as typed (they read as the owner meant them).
3. **Plants list order** (newest first, `PlantListRepository::page`, `ORDER BY p.id DESC`), so
   the sheet shows from its last row. **Recommended:** keep newest first (every list on the
   site is), and add a small "Sort" choice to the Plants list (newest, oldest, name A–Z) as
   a later job, about 3 to 5 points with tests.

Each edit in 1 and 2 writes the real database: the owner's own yes, a data backup first.

## 3. The walk-through

Ready. The real site answers 200 on `/`, `/about`, `/crosses`, `/plants` (and page 25),
`/growers`, `/growers/1` and the plant pages checked (12–150 ms). Home shows 498 plants, 497
Individual, 1 Registered Cultivar, and "No plant with a public photo yet." under Newest
plants (no imported plant has a photo). The sheet is `docs/WALKTHROUGH_SHEET.md`
(Parts A to C); the owner walks it and their notes become jobs with estimates.

## Usage

`get_usage` at the start: 5-hour 17%, weekly 13%, Fable weekly 10%.

## 4. The edits, done (D169)

The owner said *"yes you may go ahead"* (2026-12-11, 12:41 PM Los Angeles) to the four steps:
a backup, merge 2 into 421, copy 333's details onto 3 then merge 333 into 3, close 365's
bracket. Done through the site's own services with the owner (user 1, Admin) acting, from a
scratch script (`PlantRemovalService::merge`, `GrowerCopyService::update`,
`ReportService::addToCopy`, `PlantService::update`); no direct SQL.

1. **Backups:** site folder `C:\xampp\Sarr_Select_Reg_backups\2026-12-11_owner-items-before`
   (`src\Photos` present); data `2026-12-11_204215` (verified) before; data
   `2026-12-11_204508` (verified) and site folder `2026-12-11_owner-items-done` after.
2. **SARR-000002 merged into SARR-000421**, with a reason in the change log. The old address
   forwards (303) to SARR-000421.
3. **Yellow Hornet:** the owner's holding of SARR-000003 now has received 2025-06-14,
   Division, 1, from Hungry Plants (source hidden, as on every imported holding); 333's note
   was added to it as note 474, dated 2025-06-14, public. Then **SARR-000333 merged into
   SARR-000003**; its address forwards there. 333's Lineage note "50% Flava, 50% Leucophylla"
   was not copied: plant 3's makeup already says it.
4. **SARR-000365** is now `xExornata (Alata Bulbous Jasper x Purp Montana Select MW)`; its
   makeup, traits and Lineage note are unchanged.

**After:** 496 live plants (498, less the two merged away); integrity 11 checks, nothing
found; suite 1251 passed; the pages above answer 200 or forward. **To undo:** restore data
backup `2026-12-11_204215` (`RESTORE_RUNBOOK.md`), only while nothing else is entered.
