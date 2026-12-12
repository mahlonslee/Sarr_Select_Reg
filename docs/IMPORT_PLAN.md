# Phase 10 plan: the real import of the owner's spreadsheet

**Status: final, 2026-12-10 (step 0b). All twenty questions are answered (the eleven of
section 2 and the nine of section 9), and section 4a is approved (the owner, 2026-12-10:
"Yes to both"). Steps 1, 2 and 3 were approved and built on 2026-12-10 (section 8);
step 4, the rehearsal, was done on 2026-12-10 and run again the same day after D166 (495
plants); step 5 was left out (the owner went ahead to the real run without it; the three open choices stay with the owner) and **step 6, the real run, was done on 2026-12-10 (D168): the import is finished.** The answers are decision **D163** in `DECISIONS.md`, which wins if
this file ever disagrees. Each step adds its "as built" line to section 8.

The plan as written on 2026-12-09 is kept unchanged in
`docs/agent-reports/2026-12-10-import-plan-before-step-0.md`. The owner's answers, in their
words, are in `docs/IMPORT_ANSWERS.md`. The reports of this plan's two document sessions:
`docs/agent-reports/2026-12-10-import-step-0.md` and
`docs/agent-reports/2026-12-10-import-plan-final.md`.

Source: D152 (the import needs its own plan and approval); D159 and D160 (the plant page,
which since built most of what this plan first meant to make as custom fields); D163 (the
owner's answers); the test import of 100 rows, `docs/agent-reports/2026-12-09-P10-test-import.md`.

## 1. Where it starts

- **The spreadsheet** is `C:\Users\mahlo\Downloads\DB Sample.xlsx`, one sheet, "Sarracenia":
  503 rows (sheet rows 2 to 504). Type: 332 "Division", 5 "Divisions", 146 "Seed",
  13 "?", 7 "Seed?". **It is the first of the owner's own sheets** (section 9, question 9):
  more of the owner's sheets with the same columns may follow; other people's sheets and
  other columns are a later job (section 7).
- **The columns:** Name; Pure, Simple or Complex Hybrid (272 Pure, 157 SH, 74 CH); Locale or
  Genetics; Type; Source (66 as typed); Date Received; # (the count); Notes (468 rows);
  nine species columns (Alata, Flava, Leuco., Minor, Psitt., Purp., Rubra, Alabamensis,
  Oreo) holding shares such as 0.5; four trait columns (AF, Lidless, Veinless, Dwarf).
  Checked 2026-12-10: no Pure row has two species, and no row's shares pass 100%.
- **The trait cells** hold 2 (58), 1 (53), 0.5 (31), 0.66 (3), 0.25 (3) and "?" (11).
  No cell holds 0; an empty cell is "not recorded".
- **The tool** is `tools\import-sheet.php`, with its classes in `src/Import/`. It reads the
  .xlsx directly and writes through the site's own services. **It refuses to run anywhere
  but the test copy**, unless `--real` and all its safeguards (section 5) are met (step 3,
  built, not used). `--rows=all` takes every row. A row already imported is skipped, told by
  the import ledger (migration `0047`, step 3).
- **What the site has now that it did not have when this plan was first written** (D159,
  built 2026-12-10). These are built-in, so the import needs no custom field for them:
  - **Makeup** on the plant: hybrid class (Pure species, Simple hybrid, Complex hybrid) and
    species shares (decimals allowed; may total less than 100, never more; a pure species
    has one share). The species list has 14 choices, among them Purpurea, Rubra
    Alabamensis and Oreophila (migration 0042).
  - **Traits** on the plant: the system list "Plant traits" (Anthocyanin-free, Lidless,
    Veinless, Dwarf) and six fixed states (`Plants\TraitState`), worded by the owner (D160
    item 9): Homozygous; Heterozygous (Het.); 66% pHet.; 50% pHet.; 25% pHet.; "?".
    Step 1 adds the percentage to the words, a seventh state "Not present (0%)" and an
    inheritance type on each trait (section 9, questions 2 to 4).
  - **On the collection record:** "Received as" (an Admin list: Division, Seedling, Seed,
    Unique Plant, Unsure), "Number received" (1 to 9999), and "Show who I received this
    from" (unticked to start).
  - **Later receipts:** further lines on one collection record, each with its own date,
    received as, number and source (`Collections\LaterReceiptService`, table
    `copy_receipts`).
  - **Custom fields** stay for plain text (D159 b): "Wild locale", "Lineage note", "Kind
    of plant", made by the owner under Admin > Fields. The import uses two of them,
    **"Wild locale" and "Lineage note"**, both in the section "Origin" (section 4a).
- **Notes can already be switched public or private, one at a time, by their author**
  (`Reports\ReportVisibility`: Public, Private, Draft; the note's Edit page,
  `/reports/{id}/edit`, open to its author, Moderators and Admins). The importer passes the
  visibility when it writes a note (`SheetImporter`, `PrivateToStaff` before step 2); step 2 passes
  `Public`.
- **The note form already starts Public** (checked 2026-12-10): a new note or grow report
  opens with "Who can read it" set to Public (`ReportController`, the new form's defaults),
  and the choice is Public, Private or Draft, one of three; anything the form does not
  recognise is stored Public (`ReportVisibility::fromInput()`). The rule is D44 ("Reports
  and photos are public unless marked private"). The owner's rule for new notes (section 9,
  question 7) is therefore **already so; nothing to build** (see there).
- **The real database** has migrations up to `0047` (2026-12-10, step 3) and held 2 plants
  then. How many plants are in it is read again at the rehearsal (step 4); the plan does
  not depend on it.
- **Three facts that still shape the choices:** one collection record for each plant a
  member holds, with divisions ("clones") listed inside it (D38); custom fields are not
  searchable on the Plants list, while the built-in class, species and trait filters are
  (D159 step 7); records are never deleted, only marked removed or merged.

## 2. The eleven questions, answered

The owner answered on 2026-12-10: "3. notes should be able to be set for public or private.
The rest go with your suggestions", then further answers the same day. In short:

| # | Question | Answer | What it means now |
|---|---|---|---|
| 1 | Whose account? | **A. The owner's own.** | "Added by" and the holder are the owner; the owner is the author of every note. |
| 2 | Holdings show their holder? | **A. Shown** (D40). | As the test did. |
| 3 | Notes private or public? | **Public to start, switchable to private one note at a time.** (Owner's own answer.) | Already possible (section 1). Every imported note starts Public, rows 133 and 134 included (section 9, question 7). |
| 4 | Real fields? | **B. Fields, not text.** | Mostly **built-in now** (D159): class, species shares and traits go to the plant's makeup and traits; Received as and Number received to the collection record. "Locale or Genetics" goes to two custom text fields, "Wild locale" and "Lineage note" (section 4a). |
| 5 | A "Seed" row? | **A. One plant record a row, with its count.** | **"Received as: Seed"** (section 9, question 1). |
| 6 | The count? | **A. "Number received"**; rows 133 and 134 as ended holdings, "Passed on". | Row 134 is also a repeated name, so it becomes an ended later receipt on row 124's record (section 3). |
| 7 | Repeated names? | **B, then the owner's rule:** "Multiples should be the same plant unless its seed from a cross, or a growout before any individual plant records are assigned." And: "if there is doubt then two records". | Rows of one name are one plant, except seed rows and rows where the owner's notes voice doubt. The table in section 3 applies it. Joined rows become **later receipts**, not private notes. |
| 8 | Sources? | **B. The owner tidies the spellings; all stay typed names.** "EBAY" and "Cooks EBAY" are two sources; "FTK" and "FlavaKing" are two sources. | "Multiples" (rows 228, 229) is replaced as section 4 says. |
| 9 | Trait numbers? | **"yes in percentage, homozygous = 200%, heterozygous = 100%, possible het from 1-99%, 0 = not present."** And each trait labelled by **inheritance type** (Recessive, Dominant, Incompletely Dominant). | The sheet's values fit the built-in states exactly (section 4). Step 1 adds "Not present (0%)", the percentage in the words, and the inheritance type, all four traits Recessive. |
| 10 | The 20 unsure rows and "Transit"? | **A where the owner knows, B ("Unsure") for the rest.** | "?" and "Seed?" rows the owner leaves are imported "Received as: Unsure". |
| 11 | How the real database is written? | **A. A written exception for the import tool only:** a rehearsal on a copy, the owner's yes, a backup minutes before. | Built in step 3, used only in step 6. |

## 3. The repeated names, by the owner's rule

**The rule:** rows of one name are one plant; a seed row is never joined to anything; and
"if there is doubt then two records" (the owner, 2026-12-10: "we are tracking a lot of plants
passed around as divisions of the same clonal material via rhizome division"). One plant
gets **one** collection record: the earliest receipt is the record's own date, source,
Received as and number; each later row is a **later receipt** line on it (D159 f) with its
own date, source and number; each row's Notes cell becomes its own note, dated that row's
date.

| Rows | Name | What the rows are | By the rule | Plants |
|---|---|---|---|---|
| 75, 290 | Flava Atropurpurea MK F174 Marston Exotics 1999 | 2 divisions (DC 2025-02-19; TerreAcrocs 2025-02-11) | **one plant** (290 first) | 1 |
| 98, 307 | Flava Atropurpurea "Waccamaw" | 2 divisions (FTK; TylerG), a registered cultivar | **one plant** | 1 |
| 112, 225 | xMoorei "Royal Ruby" | 2 divisions (FTK; Mike Wang), a registered cultivar | **one plant** | 1 |
| 118, 289 | Flava Atropurpurea (MK F27A x MK F195 KRR) | 2 divisions (GC Italia; TerreAcrocs); each note asks "Same or different as the one from …?" | **two plants** (the owner, section 9, question 5: doubt) | 2 |
| 119, 125 | Flava Atropurpurea "Kimber Red Ruffles" MK F195 | 2 divisions, both GC Italia, a month apart | **one plant** | 1 |
| 124, 134 | Flava Ornata RvL FL09 | 2 divisions, GC Italia; row 134 has count 0 ("One being sent to Steve G, and the other to Tyler B.") | **one plant**: row 134 a later receipt with no number, ended, "Passed on"; its note public | 1 |
| 357, 436, 481 | xMoorei (Hot Lips x Adrian Slack) | 357 a division (Cooks EBAY, "Helms Cross"); 436 a division (PlantEverythingCarnivorous, "Sibling to Caitrin Claire and Yellow Hornet"); 481 seed (Cooks EBAY) | **three plants**: 357 and 436 two (the owner: doubt), 481 its own (seed) | 3 |
| 46, 280 | xCatesbaei 'Carolina Yellow Jacket' | 1 division (Cooks EBAY), 1 seed (SPROUSE) | **two plants** (280 is seed) | 2 |
| 15, 97 | xExcellens AF | 2 seed rows (brizome; FTK) | **two plants** | 2 |
| 309, 337 | Flava 'Goldie' x Flava 'Pastel' | 2 seed rows, TylerG, 2024 (22-0458) and 2025 (22-0457) | **two plants** | 2 |

**21 rows make 16 plants, so 503 rows made 498 plants.**

**Since D166 (2026-12-10) the import takes the quotation marks out of every name**
(`Core\NameMarks::strip()`; the import ledger keeps the sheet's text), and rows are compared
by that plain name (`RowJoiner::nameKey()`). Two more groups become one name, all Division
rows: rows 102 and 229 (`xMoorei "Wilkerson's Red"`, `xMoorei 'Wilkerson's Red"`; row 229,
from Rob Co on 2024-11-26, was received first and makes the record, row 102 from FTK is a
later receipt) and rows 133, 199 and 207 (Flava Rubricorpora Claret MK F25C in three
spellings; row 207 first, rows 199 and 133 later receipts, row 133's note with the line
"Count 0 in the sheet: this receipt was passed on."). **So 26 rows make 18 plants, and 503
rows make 495 plants**, 9 later receipts, and no holding is ended (row 133 was the only one).

Two records found later to be one
plant can be merged by a Moderator; a false merge would mix two plants' notes, which is why
doubt means two.

The rehearsal also lists any name already in the real registry, so it is not doubled.

## 4. How the values map

| In the sheet | On the site | Notes |
|---|---|---|
| Name | The plant's name, as typed (ends trimmed) | Not cut into the name parts (D159 a). |
| Pure / SH / CH | Makeup: hybrid class Pure species / Simple hybrid / Complex hybrid | Built-in. |
| Alata, Flava, Leuco., Minor, Psitt., Purp., Rubra, Alabamensis, Oreo | Makeup: species shares, ×100 (0.5 → 50) | "Purp." → Purpurea, "Alabamensis" → Rubra Alabamensis, "Oreo" → Oreophila. A "?" cell (rows 17, 106, 291, 300) leaves that share out and keeps "?" in a line of the note. Shares under 100 show the rest as "Unknown" (rows 57, 333, 216, 434, 493). |
| AF, Lidless, Veinless, Dwarf | Traits: Anthocyanin-free, Lidless, Veinless, Dwarf | 2 → Homozygous (200%); 1 → Heterozygous (100%); 0.66 → 66% pHet.; 0.5 → 50% pHet.; 0.25 → 25% pHet.; "?" → "?" (Unsure); 0 → Not present (0%) (none in this sheet; needs step 1); empty → not recorded. Any other value (0.33, 0.75) is refused by the tool with the row named. |
| Type | Collection record: Received as | Division / Divisions → Division; **Seed → Seed**; "?" and "Seed?" left unsettled → Unsure. |
| # | Collection record: Number received | 0 → no number, the holding ended, "Passed on" (rows 133 and 134). |
| Source | "Received from", typed name | "Show who I received this from" left unticked (the site's default), so a source shows only to the owner, Moderators and Admins until the owner ticks it. **"Multiples":** row 228 → source "SPROUSE", number 1, and a later receipt from "Danny Powell", number 1, the same date; row 229 → source "Rob Co". The tool holds these two rows in a short, named table, so a later sheet with "Multiples" is refused until told. |
| Date Received | The record's (or later receipt's) date | "Transit" (row 425): no date, the word kept in the note, unless the owner fills it. |
| Locale or Genetics | Custom text fields **"Wild locale"** and **"Lineage note"** on the plant | Section 4a. |
| Notes | One **public** note on the collection record, dated the date received | The owner's words as written. All public, rows 133 and 134 and the ten notes that name a price included; the owner switches any one to private on its Edit page. |
| Row and list number | The **import ledger** (step 3): file fingerprint, sheet, row and list number → the plant and record made | No longer the note's first line, so the note holds only the owner's words, and an edited note cannot cause a second import. |

Every plant is "Not from a recorded cross" and comes in at Individual Plant Record (section 7).

## 4a. "Locale or Genetics": where each kind of cell goes

**Settled by the owner** (section 9, question 8): a cell that holds a place goes to the
plant's locale field, the custom text field **"Wild locale"** (section "Origin", D159 b).
**Approved by the owner on 2026-12-10 ("Yes to both"):** everything else that is written in the column goes, as
typed, to the custom text field **"Lineage note"** (also "Origin"), so nothing the owner wrote
is lost and no word of it is guessed at.

The column's 503 cells, read 2026-12-10 (the sheet read, not changed):

| Kind | Rows | Distinct | Examples | Goes to | By rule? |
|---|---|---|---|---|---|
| **Place**, written "Locale: …" | 87 | 64 | "Locale: Walton Co, FL"; "Locale: Liberty Co, FL near Sumatra"; "Locale: Outlaw Site" | **Wild locale**, the word "Locale:" dropped | yes |
| **Place in quotation marks** | 2 | 2 | “Berkeley Co, SC” (312); “Columbus Co, NC” (317) | **Wild locale**, the marks dropped | yes |
| **Place with makeup or a trait before it** | 2 | 2 | "100% Psittacina  Locale: Covington Co., AL" (214); "Antho Free  Locale: Washington Co, AL" (33) | split at "Locale:": the place to **Wild locale**, the words before to **Lineage note** | yes |
| **Makeup in words** | 174 | 94 | "50% Flava 50% Leucophylla"; "100% Purpurea Venosa"; "75% Flava 25% Purp. Montana" | **Lineage note** (the shares come from the species columns; these words also carry the variety, such as Venosa, Rosea, Montana, Oke) | yes |
| **Makeup with a code or remark** | 8 | 7 | "50% Flava 50% Leucophylla SG 21-828" (319); "100% Flava, Registered Cultivar "Waccamaw"" (307); "F2 50% Flava 50% Leuco" (99, 100) | **Lineage note** | yes |
| **Trait words** | 20 | 17 | "100% het. for Lidless"; "Possible Double het. for Lidless and Dwarf"; "European Alata Veinless Clone" | **Lineage note** (the traits come from the trait columns) | yes |
| **Breeder codes, makers and lineage** | 61 | 55 | "MK F25C Claret"; "Steve Galic 22-0458"; "SG 20-029"; "Dean Cook Cross"; "Wes Buckner creation, selected by FTK"; "Claret MK F25 x Kimber Red Ruffles MK F195" | **Lineage note** | yes |
| **Remarks** | 14 | 12 | "Registered Cultivar" (146, 225, 385); "See plant label tag" (144); "Possibly OP origins" (269); "Cooks CP Freebie" (60) | **Lineage note** | yes |
| **Mixed: a place with other words after it, or place words without "Locale:"** | 5 + 2 | 7 | see the list below | as the list says | **no**: named in the tool |
| **Nothing** | 128 | — | empty (120), "?" (5: rows 10, 44, 72, 74, 291), "Locale:" with nothing after it (3: rows 59, 308, 433) | neither field | yes |

The rule the tool applies is only: *"Locale:" or a whole cell in quotation marks is a place;
everything else is a Lineage note*. The kinds above are counted so the owner can see what
each field will hold; the tool does not need to tell them apart.

**The cells the tool cannot sort by rule** (listed by row in the tool, like "Multiples", and
in the rehearsal report):

| Row | Cell | Proposed |
|---|---|---|
| 92 | "Locale: Bulloch Co GA clone from Fred P" | Wild locale "Bulloch Co GA"; Lineage note "clone from Fred P" |
| 504 | "Locale: George Co, MS MK A52a" | Wild locale "George Co, MS"; Lineage note "MK A52a" |
| 20 | "Bulloch, Co BV Damon's Clone" | Wild locale "Bulloch Co"; Lineage note "BV Damon's Clone" |
| 112 | "Wild collected plant from N. Florida" | Wild locale "N. Florida"; Lineage note "Wild collected plant" |
| 461 | "Wilkerson Bog Plant" | Wild locale "Wilkerson Bog"; Lineage note "Wilkerson Bog Plant" |
| 248 | "Unknown clone/locale, from MW originally" | Lineage note only, as typed (no place in it) |
| 160 | "100% Flava Locale?" | Lineage note only, as typed (the place is unknown) |

Row 87 ("50% Minor 50% Flava. Locale Specific F2") says what kind of cross it is, not where:
by the rule it goes to Lineage note, as typed.

**Spellings stay as typed**, as with sources (D163 (8)): the owner tidies them in the sheet
before the rehearsal if wanted, for example "LIberty Co" (52, 238), "Grev Countv, Ontario"
(151), "Naussau Co" (185), and the same county written several ways ("Liberty Co, FL",
"Liberty County FL", "Liberty County, FL").

**What a "yes" to the proposal means:** the two fields above; the seven listed rows as
proposed; nothing else asked. If the owner prefers, the makeup and trait words (194 rows) can
be left out of the Lineage note and kept only as a line of the imported note instead; that
costs nothing more, but a plant's variety words (Venosa, Montana, Oke) are then not on the
plant's Origin card.

The owner makes both fields under Admin > Fields before the real run (section 5); the tool
finds them by name and refuses to start without them, naming them.

## 5. The run

**Before anything: a rehearsal of all the rows on a copy.**

1. A site-folder backup (`C:\xampp\Sarr_Select_Reg_backups\<date>_import-rehearsal-before`).
2. The spreadsheet to be imported is copied into that backup folder and its fingerprint
   (a checksum) written down, so the rehearsal and the real run can be shown to have read
   the same file.
3. The test copy is made (`tools\test-env.php beside`: a copy of the real database), and the
   import is run on it for every row, under a test account standing in for the owner. The
   custom fields "Wild locale" and "Lineage note" are made on the copy the way the owner
   will make them on the real site.
4. The tool writes a report: for every row, the SARR number it got and anything it could not
   place; the rows joined and the rows kept apart (section 3); the rows of section 4a's list
   and the "Multiples" rows, as placed; the totals by Received as; the notes that name a
   price (all public); the time taken.
5. The owner looks at the test site: the Plants list (with the class, species and trait
   filters), a dozen plants of each kind, the Makeup, Traits and Origin cards, a joined
   plant with its later receipt, My collection, the Growers list and the owner's grower
   page with about 498 plants on it.
6. Changes the owner asks for are made and the rehearsal run again on a fresh copy, until
   the owner says yes to what they see.

**The real run** (only after the owner's yes to the rehearsal):

1. The owner enters nothing on the site while it runs (a few minutes; the site is local).
2. The owner makes the custom fields "Wild locale" and "Lineage note" (section "Origin")
   under Admin > Fields, if they are not there (the tool refuses to start without them,
   naming them).
3. A data backup with `tools\backup.php make` (the database and photos, verified by the
   tool) and a site-folder backup (`<date>_import-before`).
4. The tool, with `--real`, refuses unless the sheet's fingerprint is the one rehearsed,
   unless a backup newer than ten minutes exists, and unless the confirming words are
   typed; `--holder` must name the owner's own account. Without `--real` it keeps refusing
   everything but the test copy, as now.
5. The run: all rows, one transaction a plant (a joined plant's rows together), in sheet
   order; each row written to the import ledger in the same transaction.

**How it is checked afterwards:**

- The report's totals equal the rehearsal's, row for row.
- The tool run a second time skips every row (by the ledger) and adds nothing.
- The number of plants, collection records, later receipts, notes and ledger lines in the
  database is what it was before plus the report's totals; SQLite's own integrity check
  passes (`tools\check-integrity.php`, D161 point 13, if built by then); the test suite
  passes.
- The real site answers on `/`, `/plants`, `/crosses`, `/growers` and `/about`.
- **The owner compares 20 rows picked at random** against the spreadsheet on the real site,
  and the joined, kept-apart and ended rows.
- Then `tools\backup.php make` again and a site-folder backup (`<date>_import-done`).

**How it is undone:** as before. Before anything else is entered, the backup made minutes
before the run is put back (`docs/RESTORE_RUNBOOK.md`) and the SARR numbers are free again.
After other records are entered, a wrong import can only be marked removed (no tool for it is
built or planned). A single wrong row is mended on the site like any record.

## 6. The steps, one fresh session each

Estimates are points of a 5-hour window, in the units this plan has used from the start (the
test import cost 12; Phase 9's steps 6 to 9 each). Each step ends with a site-folder backup
before and after, the full suite, the real site checked, and its report in `agent-reports/`.

**Beside job 8e build step 3.** Job 8e's step 3 edits the four record edit controllers and
their services (`PlantFormController`, `DirectionalCrossController`, `SeedCrossController`,
`GrowoutController`, their `update()`s), the four edit form templates (a banner), and
`src/Corrections/`, and adds no migration. The column "Beside 8e-3" says whether a step
touches none of those files. Either way, **only one session at a time edits the shared
documents** (`DECISIONS.md`, `CHANGELOG.md`, `ARCHITECTURE.md`, `DATA_MODEL.md`,
`handoff.md`): a step run beside 8e step 3 puts its lines for those in its report, ready to
paste, and the supervisor pastes them after.

| # | Step | What it builds, and its tests | Migration | Files it touches | Needs | Beside 8e-3 | Est. |
|---|---|---|---|---|---|---|---|
| 0 | **The answers recorded** | This plan revised; the step 0 report. Documents only. | — | docs | the eleven answers | — | 3–5 (done) |
| 0b | **The plan made final** (this session) | Section 9 answered, section 4a, this step list, D163 completed. Documents only. | — | docs | the nine answers | — | 2–4 (done) |
| 1 | **Trait words, "Not present" and inheritance** (a plant-page job, apart from the import) | The six states' words carry the percentage ("Homozygous (200%)", "Heterozygous (Het., 100%)", "66% pHet." …); a seventh state "Not present (0%)"; each trait of the "Plant traits" list carries an inheritance type (Recessive, Dominant, Incompletely dominant), set by an Admin under Admin > Lists and shown on the Traits card with a one-line meaning; the four current traits set Recessive by the migration. Tests: the new state saved, shown and filtered on the Plants list; the type set, shown and required for a new trait; a non-Admin refused; the old six states unchanged in stored value. | **`0046`** (the type on the list's items; the seventh state needs no table change if states are stored by value; checked when built) | `src/Plants/TraitState.php`, `PlantTraits.php`, `PlantTraitService.php`, `PlantTraitRepository.php`, `PlantListRepository.php` (the filter), a new `src/Plants/TraitInheritance.php`; `src/Fields/OptionListService.php`, `OptionListRepository.php`; `src/Admin/AdminController.php` and `templates/admin/lists/`; `templates/plants/show/traits.php`, `templates/plants/form-traits.php` (the partial, **not** `templates/plants/form.php`); `tests/Plants/PlantTraitTest.php` and a new test | section 9, questions 2–4 (answered) | **yes**, if it stays out of `PlantFormController`, `PlantService` and `templates/plants/form.php`; the brief says so | 6–8 (done 2026-12-10, D164; report `agent-reports/2026-12-10-import-step-1.md`) |
| 2 | **The mapping** | `SheetRowMapper` and `PlannedRecord` changed to section 4: makeup, traits, Received as (Seed → Seed), Number received, "Wild locale" and "Lineage note" by section 4a's rule and its seven-row list, the public note with only the owner's words. `SheetImporter` passes makeup and traits to `PlantService::createDirect()` (called, not changed) and Received as / Number to the collection record. Tests for each kind of row and each oddity, among them each kind of Locale cell and each listed row. Test copy only. | none | `src/Import/SheetRowMapper.php`, `PlannedRecord.php`, `RowKind.php`, `SheetRow.php`, `SheetImporter.php`; `tests/Import/SheetRowMapperTest.php`, `SheetImporterTest.php`, `WorkbookBuilder.php` | section 4 and 4a (the owner's yes to 4a) | **yes** | 8–10 |
| 3 | **Joined rows, the ledger and the real-run switch** (built 2026-12-10, D165) | Section 3: joined rows as one plant with later receipts, the two doubted pairs kept apart, row 134 ended; "Multiples" (rows 228, 229) as section 4 says; the import ledger (file fingerprint, sheet, row, list number → plant, record, later receipt) replacing the note's first line, for more of the owner's sheets with the same columns, under any sheet name; the report file; the sheet's fingerprint; `--real` with its refusals, tested to refuse, **not used**. Tests: joining, keeping apart, the ended receipt, a second run adds nothing, a second sheet does not collide, an edited note does not cause a second import, every refusal of `--real`. | **yes**: the ledger table, the next free number when built (`0047` if step 1 has taken `0046`; `0046` if step 1 has not run) | `src/Import/` (the files of step 2, `SarraceniaSheet.php` for any sheet name, a new ledger repository), `tools/import-sheet.php`, the new migration, `tests/Import/` | step 2 | **yes** | 9–12 (done 2026-12-10; report `agent-reports/2026-12-10-import-step-3.md`) |
| 4 | **The rehearsal** | Section 5's rehearsal on a fresh test copy with every row; the report in `docs/agent-reports/`; the pages timed with one collection of about 498; the test site left on for the owner, with the way to open it. Nothing real written. | none | the test copy and a report only | steps 2–3 (and step 1 if the owner wants the new trait words in the rehearsal) | yes (writes no code) | 6–8 (done 2026-12-10, about 3; report `agent-reports/2026-12-10-import-step-4.md`; **run again 2026-12-10 after D166**: 495 plants, report `agent-reports/2026-12-10-name-marks-b-rehearsal.md`; the test site left on) |
| 5 | **What the owner's look turns up** | The changes asked for, each with a test; the rehearsal run again. *Left out if the owner asks for nothing.* | unknown | unknown | the owner's notes | decided then | 4–6 |
| 6 | **The real run** | Section 5's real run and checks with the owner at hand for the 20-row check; the test site switched off; `CHANGELOG.md`, `ARCHITECTURE.md`, `DATA_MODEL.md` and the handoff brought up to date. | none (the ledger's migration runs with `tools\migrate.php` before) | the real database, through the tool; docs | the owner's yes to the rehearsal; the two fields made | **no**: not while any other session is building | 5–7 (**done 2026-12-10**, D168: the `--real` command run by the owner in PowerShell after Claude Code refused it; 495 plants; report `agent-reports/2026-12-10-import-real-run.md`) |

**Done, 2026-12-10: nothing left to spend on this plan** (step 5 left out, step 6 done, D168). As it stood before step 6: **about 9–13 points** (steps 5–6; steps 0, 0b, 1, 2, 3 and the rehearsal,
step 4, are done, as of 2026-12-10). Step 5 is 4–6 (left out if the owner asks for nothing),
step 6 5–7. Steps 4 to 6 run in order, each needing
the one before. Step 3's ledger took migration `0047`; the real database has it.

**Which steps can run beside 8e build step 3:** **step 1** (with the limit its brief must
state) **and step 2**, and they can also run beside each other (no shared file). Step 3 needs
step 2 first; it touches no 8e file either, so it may run beside 8e step 3 if that is still
going. Step 4 writes no code. Step 6 runs alone.

What a later wish would add:

- Trait values stored as any percentage (0 to 200) instead of seven states: **about 8–12
  points**, a migration, and the Traits form, filters and pills reworked.
- A literal "Private" tick box on the note form in place of today's three choices: **about
  1–2 points** (section 9, question 7).
- Sheets with other columns, or other people's sheets (section 7).

## 7. What is left out, and why

- **The column-finding script** (the owner: "later we'll want to devise a script for the
  import that finds the information for fields"): a tool that reads a sheet's headings and
  works out which column feeds which field, through a map checked before a run, with a dry
  run that shows the map applied to ten rows. **About 10–14 points, its own job after the
  real run**, best designed from a second real sheet with other columns in hand. Members
  importing their own sheets on the website would be a further 30–45 points and a security
  review, not before hosting.
- **Parents read out of names.** 177 names hold an "x". Every imported plant is "Not from a
  recorded cross"; the name and the Lineage note keep the words. A wrong parent link is worse
  than none.
- **Crosses, Seed Crosses and Growouts:** the sheet has no cross dates, sowing dates or
  makers. A seed row the owner knows the cross of can be entered later as a proper Growout.
- **Stages.** Every plant comes in at Individual Plant Record, even a named or registered
  cultivar ("Waccamaw", "Royal Ruby"; the Lineage note keeps "Registered Cultivar"). Placing
  a plant at a later stage is a Moderator's or Admin's act with its own note.
- **Name parts.** Names stay typed; nothing is cut into species, variety, clone and breeder
  code by a tool (D159 a).
- **Photos, grow reports and votes:** the sheet has none.
- **Accounts for sources**, and linking a typed source to a member who joins later.
- **Search over custom fields** (Wild locale, Lineage note) on the Plants list.
- **Splitting a seed row into single plants** (row 309's five seedlings "A to E" stay one
  record with Number received 5), and an "undo the import" tool.
- **The owner's list numbers past row 504.**
- **Hosting (Phase 11).**

## 8. As built

- 2026-12-10, step 0: documents only. This plan revised; the report
  `docs/agent-reports/2026-12-10-import-step-0.md`. No code, database or test changed.
- 2026-12-10, step 0b: documents only. Section 9 marked answered and carried into the body;
  section 4a (the Locale column sorted, read from the sheet); section 6 made final; D163
  completed. Report: `docs/agent-reports/2026-12-10-import-plan-final.md`. No code, database
  or test changed.
- 2026-12-10, step 2, **the mapping** (report `docs/agent-reports/2026-12-10-import-step-2.md`).
  `SheetRowMapper` maps a row to section 4: `SheetMakeup` (class, species shares by species key
  rounded to two decimals, trait cells to the six `TraitState`s), `LocaleCell` (section 4a's
  rule, its seven cells listed by their text), `SourceCell` (sources as typed; "Multiples"
  rows 228 and 229 listed, any other refused), `RowKind::receivedAs()` (Division, Seed,
  Unsure), the count to Number received, 0 to an ended holding "Passed on" on the date
  received. A value with no rule is refused (`RowRefused`), never guessed; a "?" share or
  Locale cell, an unsure Type's word and "Transit" are kept in a line of the note.
  `SheetImporter::forApp()` writes makeup, traits and the two custom fields through
  `PlantService::createDirect()`, Received as and Number received through
  `GrowerCopyService::update()`, row 228's later receipt through `LaterReceiptService::add()`,
  the note **Public**, then `GrowerCopyService::end()` for a 0; `SiteTerms` finds the site's
  ids and lists what is missing (the tool refuses a real run without the two fields).
  `PlanTally` counts each mapped value; the tool prints it. Tests: `tests/Import/SheetCellsTest.php`
  (new), `SheetRowMapperTest.php`, `SheetImporterTest.php`. No migration. **Seams left:** trait
  cell 0 refused until step 1 adds "Not present (0%)" (`SheetMakeup::NOT_PRESENT`); the
  note's first line is still the marker until step 3's ledger; repeated names are still
  separate plants until step 3. A dry reading of the sheet gave the counts of sections 1, 4
  and 4a exactly.

- 2026-12-10, step 3, **joined rows, the ledger and the real-run switch** (report
  `docs/agent-reports/2026-12-10-import-step-3.md`; D165; migration `0047`, applied to the real
  database with no row imported). `RowJoiner` and `PlannedPlant` join rows of one name
  (Division rows only; seed, unsure and the two names of `RowJoiner::KEPT_APART` never),
  the earliest row the record, later rows later receipts with their own notes; row 134 a later
  receipt with no number whose note says it was passed on. `ImportLedger` (table
  `import_ledger`) with `SheetSource` (SHA-256 fingerprint, file and sheet name) replaces the
  note's marker; imported before = same file, sheet and row, or same list number and name.
  `ImportRun`, `ImportOutcome`, `ImportReport`; the report kept in `storage\imports\reports`;
  `--sheet=NAME`. `--real` with `RealRunGuard` and `RehearsalRecords` (section 5, point 4),
  tested to refuse, **not used**. **A full run on the test copy gave the plan's counts:**
  503 rows, 0 refused, 498 plants; Received as 337/146/20 (332 records Division after
  joining); Pure 272, SH 157, CH 74; traits 58/53/31/3/3/11; Wild locale 89 + 7 rows (96
  values), Lineage note 281 values (286 rows less 5 joined); 6 later receipts (5 joined + row
  228), 1 holding ended (row 133), 473 public notes, 10 naming a price; 503 ledger lines. A
  second run skipped all 503 rows and added nothing.

- 2026-12-10, **names without quotation marks (D166)**, name-marks build session B (report
  `docs/agent-reports/2026-12-10-name-marks-b-rehearsal.md`). `SheetRowMapper` sets the
  plant's name with `Core\NameMarks::strip()`; the ledger's `row_name` keeps the sheet's text;
  `RowJoiner::nameKey()` (the plain name's `ParentName::key()`) joins rows and picks a row's
  name-mates for `--rows=N`; `ImportReport` counts the rows whose marks were taken out (196 in
  `DB Sample.xlsx`). **The rehearsal run again** on a fresh copy, same sheet (fingerprint
  `f3b88fdd4559…`): 503 rows, **495 plants** (SARR-000004 to SARR-000498), 9 later receipts,
  0 ended, 473 notes, 374 field values (the joined plants hold one value per field), 503 ledger
  lines, 0 refused; the second run skipped all; no imported name holds a mark; the rehearsal
  record rewritten (495 plants).
- **Step 6, the real run (2026-12-10, D168):** the two fields made on the real site through
  `FieldDefinitionService` by the session (the owner's word); the `--real` command refused by
  Claude Code's permission check for the session, so run by the owner in PowerShell (backup
  `2026-12-11_053313`; report `storage\imports\reports\2026-12-11_053408_real_f3b88fdd4559.txt`).
  503 rows, 495 plants SARR-000004 to SARR-000498, 9 later receipts, 0 ended, 473 notes, 374
  field values, 503 ledger lines, 0 refused: the rehearsal's counts. Checked read-only after;
  the second run shown from the ledger (every row has its line), not run.

## 9. The nine questions of step 0, answered

The owner answered on 2026-12-10 (the full text, in their words, is the top section of
`IMPORT_ANSWERS.md`; recorded in D163). Each answer is carried into the body above.

| # | Question | The owner's words | What it settles | Where |
|---|---|---|---|---|
| 1 | What does "Seed" in the Type column mean? | **"keep as Seed."** | "Received as: Seed" (option B), not Seedling. "Seed?" rows the owner does not settle become Unsure. | sections 2, 4 |
| 2 | Trait values beyond the sheet's five | **"proceed, and mark all current traits as recessive inheritance."** Read as the recommendation, put to the owner and not objected to. | Option B: the six states with the percentage in the words, plus a seventh, "Not present (0%)". | sections 4, 6 (step 1) |
| 3 | Where the inheritance type lives | (the same answer) | Option A: on each trait of the "Plant traits" list, set under Admin > Lists. | section 6 (step 1) |
| 4 | The inheritance type of each trait | (the same answer) | Anthocyanin-free, Lidless, Veinless, Dwarf: all **Recessive**. | section 6 (step 1) |
| 5 | The repeated names | **"if there is doubt then two records, but we are tracking a lot of plants passed around as divisions of the same clonal material via rhizome division."** | Option D: rows 118 and 289 two plants; rows 357 and 436 two plants; other rows of one name with no doubt stay one plant. 498 plants. | section 3 |
| 6 | The source "Multiples" (rows 228, 229) | **"go with the recommendation"** | Row 228: source "SPROUSE", number 1, and a later receipt from "Danny Powell", number 1, the same date. Row 229: source "Rob Co". | section 4 |
| 7 | The notes start public: exceptions? | **"if the user selects private when creating the note it starts private, but public (private not checked) should be the default for new note entry"**; then for rows 133 and 134: **"public"**. | Every imported note public, rows 133 and 134 included (option B). For the site's note form: **already so** (section 1): a new note starts Public and the writer may choose Private (or Draft); the rule is D44, confirmed by D163. Nothing to build. A literal "Private" tick box instead of the three choices would cost 1–2 points; not proposed, since it would drop Draft and the result is the same. | sections 1, 4 |
| 8 | Where "Locale or Genetics" goes | **"locale when that info is available should be used"**; the reading confirmed: **"yes"**. | A cell that holds a place goes to the plant's locale field, "Wild locale". Where the other cells go: **proposed in section 4a, for the owner's yes.** | section 4a |
| 9 | "Many spreadsheets" | **"for now only mine will be used, later we'll want to devise a script for the import that finds the information for fields."** | Option (a): more of the owner's own sheets with the same columns, through the import ledger (step 3). The column-finding script is a later job (section 7). | sections 1, 6, 7 |

### Left for the owner: one yes (answered)

**Answered 2026-12-10: "Yes to both"** (the two fields, and the seven rows as listed).

**Section 4a: the place in a cell to "Wild locale"; everything else in the column, as typed,
to "Lineage note"; the seven rows the rule cannot sort placed as the table there says.**
*Recommended: yes.* Nothing the owner wrote is lost, nothing is guessed, and the Origin card
shows both. Answer "yes", or name a row or a kind to place differently.
