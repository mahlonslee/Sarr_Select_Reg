# Phase 10 plan: the real import of the owner's spreadsheet

**Status: written 2026-12-09, waiting for the owner's answers. Nothing here is approved and
nothing is built.** The answers become a numbered decision in `DECISIONS.md`, which wins if
this file ever disagrees. Each step then adds its "as built" line to section 8.

Source: D152 (the import is an attempt from the spreadsheet the owner supplied, and needs its
own plan and approval); the test import of 100 rows and its report,
`docs/agent-reports/2026-12-09-P10-test-import.md`.

## 1. Where it starts

- **The spreadsheet** is `C:\Users\mahlo\Downloads\DB Sample.xlsx`, one sheet, "Sarracenia":
  503 rows (sheet rows 2 to 504), each a plant or a batch of seed the owner received.
  337 are divisions, 146 are "Seed", 20 are unsure ("?" or "Seed?").
- **The columns:** Name; Pure, Simple or Complex Hybrid (272 Pure, 157 SH, 74 CH); Locale or
  Genetics (filled on 383 rows, 270 different texts); Type; Source (66 as typed); Date
  Received (2022-04-15 to 2026-12-04); # (the count); Notes; nine species columns (Alata,
  Flava, Leuco., Minor, Psitt., Purp., Rubra, Alabamensis, Oreo) holding shares such as 0.5;
  four trait columns (AF, Lidless, Veinless, Dwarf) holding 2, 1, 0.66, 0.5, 0.25 or "?".
- **The tool** is `tools\import-sheet.php`, with its classes in `src/Import/`. It reads the
  .xlsx directly and writes through the site's own services (the same code a member's forms
  use), so IDs, rules and the change log are the site's own. **It refuses to run anywhere but
  the test copy.** A row already imported is skipped.
- **The test import** (100 random rows, into a test copy that is now deleted; a copy is kept
  in the backup `2026-12-09_test-import-done`) made of each row: one plant with no recorded
  parents; one collection record (source as a typed name, date received); one **private**
  note holding everything else as text. The owner approved that mapping **for the test only**,
  looked at the result, and has not yet asked for changes.
- **The real database** holds two plants (SARR-000001 and 000002); migrations up to `0035`
  are applied; 879 tests pass.
- **Three facts about the site that shape the choices below:**
  - A member has **one collection record for each plant** they hold, and can list several
    divisions ("clones") inside it (D38). The same plant cannot be in one collection twice.
  - **Custom fields** (made under Admin > Fields, no migration) show on a record's page and
    its forms. **They cannot be searched or sorted on the Plants list today**; that would be
    a further job.
  - **Records are never deleted** on this site. A plant can be marked removed, and two
    records of one plant can be merged by a Moderator or Admin.

## 2. The choices for the owner

Eleven questions. Each has options, what the owner would see on the site, the cost in points
of a 5-hour window, and one recommendation. **Answer "yes to all", or name the numbers to
change.** Costs are for that choice alone; the steps in section 5 add them up.

### 1. Whose account do the records go under?

Whoever enters a record is its "Added by", is counted under "Records added" on their grower's
page, and is placed on the Growers list by that. The holder of all 503 is the owner either way.

| Option | What you would see | Cost |
|---|---|---|
| **A. The owner's own account** | "Added by" the owner on about 500 plants; the owner at the top of the Growers list with about 500 records added and 500 plants held. | 0 |
| B. A separate account named "Spreadsheet import" adds the plants; the owner holds them | Plants say "Added by Spreadsheet import"; the owner's page shows about 500 held and only the records typed by hand as added. A second account to look after, and the owner could edit the plants only as an Admin, not as their author. | 4–6 |

*Recommended: A. It is the owner's collection and the owner's own records, so the numbers are
true. If the size of the number is unwanted, "List me on the Growers page" on My account
takes the owner off the list without hiding any plant.*

### 2. Do the holdings show their holder?

| Option | What you would see | Cost |
|---|---|---|
| **A. Shown** (the site's default, D40) | Each plant page says it is held by the owner; the owner's grower page lists all of them. | 0 |
| B. Hidden | Each plant page says only "Held in 1 collection"; the owner's grower page lists none of them. Each can be switched on later, one record at a time. | 0–1 |

*Recommended: A. The registry is for showing where a plant is held and backed up; a holding
can be hidden one at a time afterwards.*

### 3. Are the owner's notes private or public?

The Notes column was written for the owner and names people ("One being sent to Steve G, and
the other to Tyler B.").

| Option | What you would see | Cost |
|---|---|---|
| **A. Private** | The owner, Moderators and Admins read the note on the collection record; a visitor sees the plant and its fields but no note. | 0 |
| B. Public | Every visitor reads every note as written. | 0 |
| C. Two notes: the owner's words private, the plain facts (type, count) public | More to read on each record; little gained if question 4 makes the facts into fields. | 2–3 |

*Recommended: A. A note can be opened and edited by the owner afterwards; nothing written
about another person goes public without the owner having read it again.*

### 4. Do species, traits, Pure / SH / CH and locale become real fields?

| Option | What you would see | Cost |
|---|---|---|
| A. Stay as text in the note | As in the test: one block of text, private if question 3 is A. Visitors see nothing of it. | 0 |
| **B. Custom fields, made in the Field Builder (no migration)** | On each plant's page, a section with "Hybrid class: Simple hybrid", "Locale or genetics: ...", "Flava 50%, Leucophylla 50%", "Anthocyanin-free: ..." and so on, public, and on the plant's edit form for every member to fill for their own plants. An Admin can rename, reorder or retire each field later without a programmer. Not searchable on the Plants list. | 8–10 |
| C. Built-in columns (a migration) with filters on the Plants list | The same on the page, plus "show me every plant with Flava in it" or "every AF plant" on the Plants list. Changing them later needs a programmer and a migration. | 20–28 |

*Recommended: B. These are facts about the plant, so they belong on the plant and in public,
and B keeps them in the owner's hands. If searching by species or trait turns out to be
wanted, a filter over custom fields can be built later for every field at once, which is
better than fixing these fifteen as columns now.*

With B, the fields would be (all on the plant, all public, none required):

- **Hybrid class**: a dropdown (Pure, Simple hybrid, Complex hybrid).
- **Locale or genetics**: short text, as written. The column is mixed: 29 rows say
  "100% Flava", others name a county or a breeder's code; it is not split up.
- **Nine species shares**: a number each (0.5 shown as 50, "percent" in the label).
- **Four traits**: see question 9.
- A cell that holds only "?" (9 in the species columns, 11 in the trait columns, 5 in Locale)
  leaves its field empty and the "?" is kept in the note, so no guess is stored as a fact.

The count and "received as" belong to the holding, not the plant: see questions 5 and 6.

### 5. What does a "Seed" row become?

First, a question only the owner can answer: **does "Seed" mean seeds that were received
(to be sown), or a plant that was grown from seed (a seedling, not a division of a named
clone)?** The counts suggest both happen: 80 of the 146 seed rows have a count of 1, and the
largest is 25 (the counts are 1 ×80, 2 ×24, 3 ×19, 4 ×5, 5 ×7, then 6 to 25 on 11 rows).

The site's own shape for seed is Directional Cross > Seed Cross > Growout. Each needs facts
the sheet does not have: both parents (101 of the 146 seed rows have an "x" in the name,
45 do not), the date of the cross, who made it, and the date of sowing.

| Option | What you would see | Cost |
|---|---|---|
| **A. One plant record a row, marked "Received as: Seed" with its count** | As in the test, but the type and count are fields on the collection record instead of text. A row of 25 is one record that says "Received as: Seed, number received: 25". It reads as a group under one number until the owner picks plants out of it. | 0 beyond question 4 |
| B. Make a Directional Cross, a Seed Cross and a Growout for each seed row | The seed appears under Crosses, with the owner's Growout beneath it, and plants can be picked out of it the proper way. But parents would be read out of the name by guesswork, 45 rows have none to read, and every cross date and sowing date would be invented. | 14–18, and a hand check of 146 rows |
| C. Leave the seed rows out; import the 357 others | The registry starts with the divisions only. The seed rows stay in the spreadsheet until the owner enters each as a real Growout by hand, with its true parents and dates. | 1 |

*Recommended: A for now, and say so on the record. B would fill the Crosses pages with
invented dates and guessed parents, which is the opposite of what a registry is for. With A
nothing is invented, every row is in, and a seed row the owner knows the cross of can be
entered later as a proper Growout. If most seed rows are really seedlings (one unique plant
each), A is also simply right for them.*

### 6. What does the count mean for a division, and what is a count of 0?

Of the 337 divisions, 287 have a count of 1, 29 have 2, 11 have 3, and 8 have 4 to 9.
Two have 0 (rows 133 and 134), both with the note "One being sent to Steve G, and the other
to Tyler B."

| Option | What you would see | Cost |
|---|---|---|
| **A. One plant, one collection record, and a field "Number received"** | "Number received: 2" on the collection record. It records what arrived on that date and makes no claim about what is alive today. | 1–2 (with question 4's fields) |
| B. One plant, one collection record, and a line for each division ("Division 1", "Division 2") | The clones list of D38 filled in: two lines for a count of 2, each of which can be ended on its own when it dies or is passed on. It claims that many are growing now. | 3–4 |
| C. A plant record for each division | Two SARR numbers for one clone. Wrong by the site's own rule (one ID for one unique plant). | not offered |

*Recommended: A. The sheet says how many came, not how many are still alive; the owner can
add division lines to the plants where it matters.*

**A count of 0:** *recommended: import rows 133 and 134 as holdings that have ended ("no
longer held"), with the date received as the end date marked approximate, and the public end
note saying only "Passed on". The names stay in the private note.* The other options are to
import them as still held (not true), or to leave the two rows out. If the owner still grows
either plant, a 1 in the sheet settles it.

### 7. The repeated names: the same plant twice, or different plants?

Ten names are on more than one row. A member can hold a plant only once (D38), so "the same
plant received twice" becomes **one** plant and **one** collection record: the first receipt
is the record's source and date; the later receipt is a dated private note on it, and the
counts are added together.

| Rows | Name | What the rows say | Suggested |
|---|---|---|---|
| 75, 290 | Flava Atropurpurea MK F174 Marston Exotics 1999 | 2 divisions, DC and TerreAcrocs | same plant |
| 98, 307 | Flava Atropurpurea "Waccamaw" | 2 divisions, FTK and TylerG | same plant |
| 112, 225 | xMoorei "Royal Ruby" | 2 divisions, FTK and Mike Wang | same plant |
| 118, 289 | Flava Atropurpurea (MK F27A x MK F195 KRR) | 2 divisions, GC Italia and TerreAcrocs | owner to say (a cross, so perhaps two seedlings) |
| 119, 125 | Flava Atropurpurea "Kimber Red Ruffles" MK F195 | 2 divisions, both GC Italia, a month apart | same plant |
| 124, 134 | Flava Ornata RvL FL09 | 2 divisions, both GC Italia; row 134 has a count of 0 | same plant |
| 357, 436, 481 | xMoorei (Hot Lips x Adrian Slack) | 2 divisions (Cooks EBAY, PlantEverythingCarnivorous) and 1 seed | owner to say |
| 46, 280 | xCatesbaei 'Carolina Yellow Jacket' | 1 division, 1 seed | different plants |
| 15, 97 | xExcellens AF | 2 seed rows, brizome and FTK | different plants |
| 309, 337 | Flava 'Goldie' x Flava 'Pastel' | 2 seed rows, both TylerG, 2024 and 2025 | different (two batches) |

| Option | What you would see | Cost |
|---|---|---|
| A. Every row its own plant (as in the test) | Two SARR numbers for one named clone in several cases; they can be merged later by hand, one pair at a time. | 0 |
| **B. The owner marks each name in the table above; "same plant" rows are joined** | One record for each clone, with both receipts on it. About 496 to 498 plants instead of 503. | 3–4 |
| C. A rule: divisions of one name are joined, seed rows never | The same as B without asking, but it guesses rows 118 / 289 and 357 / 436. | 3–4 |

*Recommended: B, with the "Suggested" column as the answer unless the owner changes a line.
It is ten names; a wrong guess here makes either a duplicate or a false merge.*

The rehearsal (section 4) also lists any name that is already in the registry (the two
plants there now), so those are not doubled either.

### 8. The sources: merge the double spellings? Does any source become a member?

66 sources as typed. These look like one source written two ways:

- "SPROUSE" (16 rows) and "Sprouse" (rows 501, 502)
- "Joel Osuna WIlliams" (row 325) and "Joel Osuna Williams" (rows 410, 414, 415, 416)
- "TylerG" (32 rows) and "Tyler Gramley" (rows 417, 418)
- perhaps "EBAY" (rows 80, 81) and "Cooks EBAY" (58 rows); perhaps "FTK" (50 rows) and
  "FlavaKing" (7 rows). Only the owner knows.
- "Multiples" (rows 228, 229) is not a person.

| Option | What you would see | Cost |
|---|---|---|
| A. As typed | "Received from: SPROUSE" on some records and "Sprouse" on others. | 0 |
| **B. The owner tidies the spellings in the sheet first; all stay typed names** | One spelling for each source. No account is made for anyone. | 0 (the owner's few minutes) |
| C. Make member accounts for the sources and link the records to them | "Received from" links to a grower's page for each source. But these people have not joined, and an account in someone's name that they did not make is not the site's to create. | 8–12, and not advised |

*Recommended: B. A source stays a typed name until that person joins by their own choice.
Linking old typed names to a member who joins later is not built, and is left out here
(section 6).*

### 9. What do the trait numbers mean?

The trait columns hold: 2 (58 cells), 1 (53), 0.5 (31), 0.66 (3), 0.25 (3) and "?" (11).
**A guess, for the owner to confirm or correct:** 2 = the plant shows the trait (two copies
of the gene); 1 = a carrier that does not show it ("het", one copy); 0.66, 0.5 and 0.25 = a
66%, 50% or 25% chance of being a carrier, worked out from the parents.

| Option | What you would see | Cost |
|---|---|---|
| A. The numbers as written, in a number field | "AF: 2", "Lidless: 0.5". Exact, but a visitor cannot tell what it means. | 0 (within question 4) |
| **B. Words, in a dropdown for each trait** | "Anthocyanin-free: Shows the trait", "Lidless: 50% possible carrier". The list would be: Shows the trait; Carrier; 66% possible carrier; 50% possible carrier; 25% possible carrier; Unsure. Other growers can then pick from the same list for their plants, and an Admin can add a choice. | 1–2 (within question 4) |
| C. Leave the traits as text in the note | Private text only. | 0 |

*Recommended: B, if the guess is right. The owner's wording for each choice is wanted; a "?"
in the sheet becomes "Unsure". If the numbers mean something else, say what, and the list
follows that.*

### 10. The 20 unsure rows and the text date

- Type "?" (13 rows): 13, 16, 41, 43, 49, 299, 301, 308, 312, 318, 353, 354, 355.
- Type "Seed?" (7 rows): 156, 157, 159, 160, 161, 162, 476.
- Date "Transit" (row 425, Alata 'Dark Streak" JA).

| Option | What you would see | Cost |
|---|---|---|
| **A. The owner settles them in the sheet before the run** | No unsure rows left. | 0 |
| B. Import them as they are | "Received as: Unsure" on those 20 records, to be corrected on the site one at a time. Row 425 gets no date received. | 0–1 |
| C. Leave those 21 rows out | They wait in the spreadsheet. | 0–1 |

*Recommended: A where the owner knows, B for the rest. The tool will have "Unsure" as a
choice either way, so no row has to be guessed to get in.*

### 11. How the real database may be written (a rule to decide)

The standing rule says the real database is changed **only through `tools\migrate.php`**.
That tool runs migration files, which change the *shape* of the database. An import adds
*records*, and should add them through the site's services so that every rule, ID and
change-log line is the site's own. The two do not fit without a decision.

| Option | What it means | Cost |
|---|---|---|
| **A. A written exception, for this tool only** | The import tool may write to the real database when run with `--real`, and only after the steps of section 4: a rehearsal of all rows on a copy, the owner's yes to what the rehearsal shows, and a backup made minutes before. Everything else stays under the old rule. | 6–8 (step 3) |
| B. Turn the 503 rows into a migration file of raw SQL | It would pass through `migrate.php`, but it would go round the site's services: IDs, checks and the change log written by hand in SQL. Against `ARCHITECTURE.md`, and much harder to check. | 12–16 |
| C. Import into a copy, then swap the copy in as the real database | No tool ever writes the real file, but the whole file is replaced, and anything entered on the real site between the copy and the swap is lost. | 3–4 |

*Recommended: A. The rule exists so that nothing changes the real data untried and without a
backup; A keeps both of those and keeps the site's services in charge. It would be recorded
as a numbered decision in the owner's words.*

## 3. What the owner could settle in the spreadsheet first

None of this is required; each item saves a question or a correction later. **Do not insert,
delete or re-sort rows** once the rehearsal has been run: the tool knows a row by its row
number. Changing what is in a cell is fine.

1. **Type** on the 20 unsure rows: 13, 16, 41, 43, 49, 299, 301, 308, 312, 318, 353, 354,
   355 ("?") and 156, 157, 159, 160, 161, 162, 476 ("Seed?").
2. **The date** on row 425 ("Transit"): the real date, or leave it empty.
3. **The count** on rows 133 and 134 (0): leave as 0 if both divisions were passed on.
4. **Source spellings** (question 8): rows 501, 502 ("Sprouse"); row 325 ("WIlliams");
   rows 417, 418 ("Tyler Gramley" against "TylerG"); rows 80, 81 ("EBAY"); rows 228, 229
   ("Multiples").
5. **The repeated names** (question 7): the table there; a word in the Notes cell such as
   "same plant as row 75" is enough.
6. **Species shares that do not add up to 100%:** rows 57 and 333 (75%), rows 216, 434 and
   493 (50%). And **"?" in a species column:** rows 17, 106, 291, 300.
7. **No species filled in at all (22 rows):** 9, 114, 189, 223, 304, 305, 355, 357, 364,
   368, 369, 374, 375, 395, 396, 399, 419, 457, 479, 482, 484, 490.
8. **"?" in a trait column:** Veinless 47, 146, 225, 279; Dwarf 20, 214, 247, 388, 389;
   Lidless 206, 288.
9. **"?" in Locale or Genetics:** rows 10, 44, 72, 74, 291 (only "?"); 41, 77, 160, 189
   (a "?" inside the text; kept as written).
10. **Save a copy of the finished sheet under a new name** (for example
    `DB Sample 2026-12 import.xlsx`) and say which file is the one to import.

## 4. The run

**Before anything: a rehearsal of all the rows on a copy.**

1. A site-folder backup (`C:\xampp\Sarr_Select_Reg_backups\<date>_import-rehearsal-before`).
2. The spreadsheet to be imported is copied into that backup folder and its fingerprint
   (a checksum) written down, so the rehearsal and the real run can be shown to have read
   the same file.
3. The test copy is made (`tools\test-env.php beside`: a copy of the real database), and the
   import is run on it for every row, under a test account standing in for the owner.
4. The tool writes a report: for every row, the SARR number it got and anything it could not
   place; the rows joined (question 7); the totals by type; the time taken.
5. The owner looks at the test site: the Plants list, a dozen plants of each kind, My
   collection, the Growers list and the grower's page with about 500 plants on it (Phase 9
   left open how such a page performs with one real large collection).
6. Changes the owner asks for are made and the rehearsal run again on a fresh copy, until
   the owner says yes to what they see.

**The real run** (only after the owner's yes to the rehearsal, and with question 11 decided):

1. The owner enters nothing on the site while it runs (a few minutes; the site is local).
2. A data backup with `tools\backup.php make` (the database and photos, verified by the
   tool) and a site-folder backup (`<date>_import-before`).
3. With option A of question 11, the tool needs, and does not have today:
   - a `--real` switch, refused unless the sheet's fingerprint is the one rehearsed, unless
     a backup newer than ten minutes exists, and unless the confirming words are typed;
   - `--all` (every row; today it only picks a random number of rows);
   - `--holder` given the owner's own account, and a refusal if that account is not found;
   - the fields and dropdown lists of question 4 made first, through the Field Builder's own
     services, and left alone if they are already there;
   - the report of step 4 above written to `storage\`.
   Without `--real` the tool keeps refusing everything but the test copy, as now.
4. The run: all rows, one transaction a row, in sheet order. With the recommendations the
   plants become SARR-000003 onward, about 497 of them.

**How it is checked afterwards:**

- The report's totals equal the rehearsal's, row for row (same rows joined, same counts).
- The tool run a second time skips every row and adds nothing.
- The number of plants, collection records and notes in the database is what it was before
  plus the report's totals; SQLite's own integrity check passes; the test suite passes.
- The real site answers on `/`, `/plants`, `/crosses`, `/growers` and `/about`.
- **The owner compares 20 rows picked at random** against the spreadsheet on the real site,
  and the rows that were joined or ended.
- Then `tools\backup.php make` again and a site-folder backup (`<date>_import-done`).

**How it is undone:**

- **Before anything else is entered on the site:** the backup made minutes before the run is
  put back, following `docs/RESTORE_RUNBOOK.md`. The database is then exactly as it was, and
  the SARR numbers are free again. This is the clean undo, so the owner's check comes
  straight after the run and before any other record is typed.
- **After other records have been entered:** putting the backup back would lose them. The
  import's plants could then only be marked removed (records are never deleted), and their
  SARR numbers stay used. A tool for that is not built and not planned; it would be a new
  job, and the 20-row check is there so it is never needed.
- **A single wrong row** is mended on the site like any record: edit it, merge it, end the
  holding, or remove the plant with a reason.

## 5. The steps, one fresh session each

Estimates are points of a 5-hour window. The test import (the tool, its classes, 26 tests and
a run of 100 rows) cost 12 points; Phase 9's steps cost 6 to 9 each.

| # | Step | What done looks like | Needs | Est. |
|---|---|---|---|---|
| 0 | **The answers recorded** | The owner's answers to section 2 written as a numbered decision in `DECISIONS.md`; this plan's status line changed; the file to import named. Nothing built. | all eleven | 1–2 |
| 1 | **The fields** | A class in `src/Import/` that makes the custom fields and dropdown lists of questions 4, 6 and 9 through the Field Builder's services, safely run twice. Tests: each field made once, with the right kind, on the right kind of record. Test copy only. *Dropped if question 4 is A.* | 4, 6, 9 | 6–8 |
| 2 | **The mapping** | `SheetRowMapper` and `PlannedRecord` changed to the answers: values into fields, the trait words, "Received as" and "Number received", a count of 0 as an ended holding, the note cut down to the owner's words and the row marker, private or public as answered. Tests for each kind of row and each oddity in section 3. Test copy only. | 3, 4, 5, 6, 9, 10 | 8–10 |
| 3 | **Joined rows, every row, and the real-run switch** | The rows the owner marked as one plant are joined (question 7); `--all`; the report file; the sheet's fingerprint; `--real` with its three refusals (question 11), tested to refuse, **not used**. Tests for each. | 1, 7, 11 | 8–10 |
| 4 | **The rehearsal** | Section 4's rehearsal, on a fresh test copy with every row: the report in `docs/agent-reports/`; the pages timed with one collection of about 500; the test site left on for the owner to look, with the way to open it. Nothing real written. | steps 1–3; 2, 8 | 6–8 |
| 5 | **What the owner's look turns up** | The changes asked for, each with a test; the rehearsal run again on a fresh copy. *Left out if the owner asks for nothing.* | the owner's notes | 4–6 |
| 6 | **The real run** | Section 4's real run and checks, with the owner at hand for the 20-row check; the test site switched off; `CHANGELOG.md`, `ARCHITECTURE.md`, `DATA_MODEL.md` (the new fields and lists) and the handoff brought up to date; the "as built" points listed for the owner. | the owner's yes to the rehearsal | 5–7 |

**All of it, with the recommendations: about 38–51 points**, some 5 to 7 points of the week,
over at least two 5-hour windows. Steps run in the order shown; each needs the one before.

What a different answer adds or takes away:

- Question 4 as A (text only): step 1 goes and step 2 shrinks: **about 12 points less**.
- Question 4 as C (built-in columns and filters): **about 15–20 points more**, and a migration.
- Question 5 as B (crosses and growouts for seed rows): **about 14–18 points more**, and the
  owner's check of 146 rows.
- Question 5 as C (seed rows left out): about 2 points less.
- Question 1 as B (a separate import account): 4–6 points more.
- Question 11 as B (a migration of raw SQL): about 8 points more than A.

## 6. What is left out, and why

- **Parents read out of names.** 177 names hold an "x", such as "(Hot Lips x Adrian Slack)".
  Every imported plant is "Not from a recorded cross"; the name keeps the words. Reading
  parents out of free text would guess, and a wrong parent link is worse than none. The owner
  can add parents to a plant on its edit form.
- **Crosses, Seed Crosses and Growouts** (unless question 5 is answered B): the sheet has no
  cross dates, sowing dates or makers.
- **Stages.** Every plant comes in at the first stage, Individual Plant Record, even a named
  cultivar. Placing a plant at Cultivar or Registered Cultivar, and the ICPS label, is a
  Moderator's or Admin's act on the site with its own note, not something to infer from a name.
- **Photos, grow reports and votes:** the sheet has none.
- **Accounts for sources**, and linking a typed source to a member who joins later.
- **Search or filters over custom fields** on the Plants list: a job of its own, worth
  judging once the fields hold real data.
- **Splitting a seed row into single plants**, and an "undo the import" tool (section 4).
- **Tidying names** ("xMoorei", quotation marks of three kinds, a stray quote on row 425).
  Names go in as written, with only the spaces at the ends taken off, as in the test.
- **The owner's list numbers past row 504** (column A runs on to 750 with no plants).
- **A second import later** (new rows added to the sheet): the tool skips rows already in,
  so it is possible, but it is not planned or tested here.
- **Hosting (Phase 11)** and the items waiting in the handoff from Phases 8 and 9.

## 7. Rules for every step

- Read `docs/handoff.md`, this plan, and the sections of `ARCHITECTURE.md` named in the
  step's brief ("Importing the owner's spreadsheet", "Custom fields"). Search `DECISIONS.md`
  by number; do not read it whole.
- Usage read with `mcp__ccd_session_mgmt__get_usage` before and after; an estimate before
  any work; stop and report if a step passes twice its estimate or the 5-hour window passes 75%.
- A site-folder backup before and after each step.
- Steps 1 to 5 write only to the test copy. **Only step 6 writes to the real database**, and
  only with the owner's yes to the rehearsal.
- Nobody signs in on the real site. Looking in a browser is done on the test site.
- Tests first where a rule is added; the whole suite passes at the end of each step.
- A choice the plan left open is made the simple way and listed "as built" for the owner; a
  choice that would make something private public, or guess a fact about a plant, stops the
  step with a question.

## 8. As built

(Nothing yet.)
