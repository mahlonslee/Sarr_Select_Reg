# Phase 10: the test import of 100 rows (2026-12-09)

A trial import of the owner's spreadsheet into the **test copy** of the site. The real
database was not written to. The mapping is the one the owner approved on 2026-12-09
("yes i approve the mapping as it stands for the test"), **for the test only**.

## 1. What was done

- **100 rows imported, none failed, none skipped.** Each row became one plant record
  (SARR-000003 to SARR-000102 in the test copy), one record in Test Grower A's collection,
  and one private note on that record.
- **Random seed: `20261209`.** The same command picks the same 100 rows again.
- **By type:** 61 divisions, 33 seed, 6 unsure (treated as divisions).
- **Tests:** 879 pass (853 before, 26 new). No migration. No change to the real database.
- **Written through the site's own services**, not raw SQL: `PlantService::createDirect()`,
  `GrowerCopyService::update()`, `ReportService::addToCopy()`, the three of a row in one
  transaction. So the IDs, the rules and the change log are the site's own (the change log
  has every plant, collection record and note under Test Grower A). The only SQL the tool
  runs itself is one read, to see whether a row was imported before.

### The test copy was made new for this job

When the job started there was **no test copy**: the earlier one had been deleted when the
test site was switched off after Phase 9. The job stopped and asked. The supervisor session
decided (its own decision, not a new approval from the owner; it told the owner) to make a
new copy with `tools\test-env.php beside`: a copy of the real database plus the five test
accounts. Nothing else was put in it: the large test data was not seeded.

### The test site is left ON, on purpose

`config\test-site.local.php` is still there. **`tools\test-env.php off` would delete the
copy and the 100 imported rows with it**, so it was not run. With the test site left on:

- the real site answers 200 on `/`, `/plants`, `/crosses`, `/growers` and `/about`, shows no
  "test copy" banner and none of the imported plants;
- `tools\test-env.php status` says the site uses `registry.sqlite`;
- the full suite ends green (879).

No test server is left running: it was started for a minute to look at the pages and stopped.

### How to look at the imported plants

In PowerShell, from `C:\xampp\htdocs\Sarr_Select_Reg`:

```
C:\xampp\php\php.exe tools\test-env.php serve
```

Then open `http://localhost:8081/`. Sign in as **Test Grower A** (`test-grower-a@example.test`;
the password is in `storage\test-accounts.txt`) and open **My collection**. Each plant's
collection record shows who it came from, the date, and the note with the rest of the row.
The notes are private, so a visitor who is not signed in sees the plants but not the notes;
Test Moderator and Test Admin see them too. Ctrl+C stops the server. **Do not run "off".**

## 2. The rows

Sheet "Sarracenia" of `C:\Users\mahlo\Downloads\DB Sample.xlsx`. Row numbers are the sheet's
own (row 1 is the headings; the plants are rows 2 to 504).

**The 100 rows imported:** 3, 9, 12, 13, 16, 22, 23, 25, 27, 48, 54, 56, 57, 62, 66, 76, 86,
103, 105, 107, 111, 113, 115, 118, 120, 123, 128, 139, 143, 147, 149, 151, 159, 161, 173,
174, 179, 181, 189, 191, 192, 195, 196, 201, 204, 221, 231, 237, 240, 246, 260, 270, 281,
282, 288, 289, 290, 298, 308, 315, 317, 318, 326, 329, 330, 331, 348, 373, 375, 382, 385,
386, 396, 397, 398, 400, 404, 408, 414, 415, 417, 420, 421, 427, 439, 441, 445, 449, 452,
459, 460, 461, 465, 472, 481, 485, 496, 499, 502, 503.

They became SARR-000003 to SARR-000102 in that order (SARR-000001 and 000002 are the two
plants already in the real database, which the copy started with).

To import the same rows again into a new copy:

```
C:\xampp\php\php.exe tools\test-env.php beside
$env:SARRREG_TEST_SITE = '1'
C:\xampp\php\php.exe tools\import-sheet.php --file="C:\Users\mahlo\Downloads\DB Sample.xlsx" --rows=100 --seed=20261209
```

Add `--dry-run` to see the list without writing. Run on the same copy a second time, it
skips all 100 (tried: "SKIPPED 100").

## 3. Rows that needed a judgement

Eleven of the 100. In every case the row was imported, the cell's own words are in the note,
and no rule was made up.

| Row | Name | What did not fit | What was done |
|---|---|---|---|
| 13 | xAreolata AF MBRS | Type is "?" | Treated as a division |
| 16 | xMoorei AF MBRS | Type is "?" | Treated as a division |
| 159 | Flava Ornata - Bruce's Friend | Type is "Seed?" | Treated as a division |
| 161 | Leucophylla "Chipola Form" | Type is "Seed?" | Treated as a division |
| 308 | Flava Maxima | Type is "?" | Treated as a division |
| 318 | xFormosa "Candy Cane" | Type is "?" | Treated as a division |
| 288 | Flava Small Form Black Spot | Lidless is "?" | Kept as "?" in the note |
| 118 | Flava Atropurpurea (MK F27A x MK F195 KRR) | Name is on 2 rows (118 and 289, both picked) | Two separate plants |
| 289 | Flava Atropurpurea (MK F27A x MK F195 KRR) | The same | Two separate plants |
| 290 | Flava Atropurpurea MK F174 Marston Exotics 1999 | Name is on 2 rows (the other was not picked) | A plant of its own |
| 481 | xMoorei (Hot Lips x Adrian Slack) | Name is on 3 rows (the other two were not picked) | A plant of its own |

**Not among the 100, so not tried on real rows** (the tests cover each with made-up rows):
the text date (row 425, "Transit") and the two rows with a count of 0 (rows 133 and 134).
The tool would import them like this: no date received recorded and the note dated the day
of the import, with "Transit" in the note; a count of 0 imported as a plant that is held,
with the 0 in the note.

Small things done without listing a row: spaces at the ends of a name are taken off (11 names
in the sheet have them); "Divisions" is read as "Division".

## 4. What went where

| In the sheet | On the site |
|---|---|
| Name | The plant's name |
| Source | "Received from" on the collection record, as the typed name. No account made. |
| Date Received | "Acquired" on the collection record |
| (no parents) | The plant is marked "Not from a recorded cross" |
| everything else | Text, in one private note on the collection record, dated the date received |

**Stored as text for want of a field:**

- the count ("#")
- the type, and for a seed row the words "grown from seed; parents not recorded"
- Pure / SH / CH
- Locale or genetics
- the nine species shares, written as percentages ("Flava 50%, Leuco. 50%")
- the four traits (AF, Lidless, Veinless, Dwarf), with their numbers as written ("AF 2")
- the owner's notes
- the sheet row and the owner's list number (the note's first line, which is also how the
  tool knows a row is already in)

A note looks like this (row 503):

```
Imported from the spreadsheet, sheet "Sarracenia", row 503. List number 502.
Type: Division
Count: 1
Pure / SH / CH: SH
Species: Flava 50%, Leuco. 50%
Notes: D4 selection from Josh FTK, (Bouquet x Lunchbox), believe he made the cross as well. ...
```

Three choices the approved mapping did not word, made the cautious way:

- **The note is private** (holder, Moderators, Admins). The owner's notes were written for
  the owner.
- **The holder's name is shown** on each plant: the site's default for a new collection record.
- **The plant's own "picked out / acquired" date is left empty**; the date is on the
  collection record only.

## 5. What the sheet really holds

Checked on all 503 rows, and a little different from the first count:

- Type: 332 "Division" and 5 "Divisions" (337 divisions), 146 "Seed", 13 "?" and 7 "Seed?"
  (20 unsure).
- **38 cells hold only "?"**, not 20: 13 in Type, 5 in Locale or genetics, 9 in the species
  columns, 11 in the trait columns. A further 11 cells have a "?" inside a longer text
  ("Seed?" and some locales); those are kept as written and not listed.
- 10 names are on more than one row (one of them on three).
- One date is text (row 425); dates run from 2022-04-15 to 2026-12-04.
- Two counts are 0 (rows 133 and 134). Counts go up to 25.
- 66 sources as typed. Some look like one source written two ways: "SPROUSE" and "Sprouse",
  "Joel Osuna WIlliams" and "Joel Osuna Williams", perhaps "TylerG" and "Tyler Gramley".
- The longest name is 84 characters (the site allows 100); the longest note 1,129 (the site
  allows 5,000); the longest source 26 (the site allows 100). Nothing in the sheet is too long.
- Column A is the owner's running number and goes on to 750, far below the last plant.

## 6. What the real import's plan must decide

1. **Whose name the records go under.** Here everything was entered by Test Grower A, so that
   account is "Added by" on 100 plants and would lead the Growers list. (From the closing
   review of Phase 9.)
2. **Whether holdings show their holder.** Here they do (the default).
3. **Whether the notes are private or public.**
4. **Whether the text should become real fields.** Species shares, traits, Pure / SH / CH and
   locale could be custom fields made in the Field Builder (no migration), or built-in columns
   (a migration). As text in a note they cannot be searched or sorted.
5. **What a seed row is.** Here a row of 25 seeds is one plant record, which reads oddly.
   The site's own shape for seed is Seed Cross and Growout, which need parents.
6. **What the count means for a division** (2 divisions of one clone: one plant, or two?) and
   what a count of 0 means (lost? given away? then the holding should be ended, which needs a date).
7. **The repeated names**: the same plant received twice, or different plants?
8. **The sources written two ways**: merge them? And should any source become a member?
9. **What the trait numbers mean** (2, 1, 0.5, 0.25, 0.66). They are stored as written.
10. **The 20 unsure rows and the text date**: the owner may prefer to settle them in the
    sheet before the real import.

## 7. What was built

| File | Lines | What it is |
|---|---|---|
| `tools/import-sheet.php` | 240 | The command: `--file`, `--rows`, `--seed`, `--holder`, `--dry-run`. Refuses unless the test copy is in use. |
| `src/Import/ZipFile.php` | 136 | Reads the files inside a zip with zlib. PHP's zip extension is not switched on here. |
| `src/Import/XlsxReader.php` | 226 | Reads a sheet's cells as text; tells a date from a number by the cell's style. |
| `src/Import/SarraceniaSheet.php` | 142 | Which column is what. Refuses a sheet whose headings differ. |
| `src/Import/SheetRow.php` | 42 | One row as written. |
| `src/Import/RowKind.php` | 39 | Division, Seed or Unsure. |
| `src/Import/RowPicker.php` | 41 | The random pick, fixed by the seed. |
| `src/Import/SheetRowMapper.php` | 180 | The approved mapping, and what is done with each oddity. |
| `src/Import/PlannedRecord.php` | 48 | What a row will become. |
| `src/Import/SheetImporter.php` | 109 | Writes it through the site's services. |
| `src/Import/ImportedRecord.php` | 19 | What was made. |
| `src/Core/TestEnvironment.php` | +21 | `refusalToWrite()`: why a test-copy-only tool may not run. |
| `tests/Import/*` and one test in `tests/Core/TestEnvironmentTest.php` | | 26 tests: the reader, the columns, the pick, each row type, each oddity, the writing. |

The .xlsx is read directly; no CSV was made and no dependency manager added.

Left for later, not done here:

- `tools/seed-test-data.php` has its own copy of the "is this the test copy" check; it could
  use `TestEnvironment::refusalToWrite()`.
- `XlsxReader` takes a time-only cell style for a date. The sheet has none.

One thing to know: two small side files, `registry.sqlite-shm` and `registry.sqlite-wal`
(0 bytes), now sit beside the real database. They come from read-only reads (making the copy,
and reading the table layout). `registry.sqlite` itself is unchanged: 348,160 bytes, last
written 2026-12-08 15:19 local time, before this job.

## 8. Backups and usage

- Site-folder backups: `C:\xampp\Sarr_Select_Reg_backups\2026-12-09_test-import-before` and
  `2026-12-09_test-import-done` (the second holds the test copy with the 100 rows).
- Usage (read with the tool): 5-hour window **0% → 12%** (estimate 10 to 14 points);
  weekly 26% → 28%. Readings at about 00:40 and 00:59 UTC, 2026-12-09.
