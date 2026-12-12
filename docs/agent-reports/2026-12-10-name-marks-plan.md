# Report: the name-marks plan (job 1 of the name-marks batch), 2026-12-10

Opus 5.5, a side session started by the supervisor session. Documents and read-only queries
only: no code, no migration, no import, seed or `test-env.php` command. The test site was
left on and untouched.

## What was done

- **D166 recorded** in `DECISIONS.md` (new section "Quotation marks in plant names"): the
  owner's words, the three answers, the amendment of D159 (a), and that the supervisor told
  the owner the ICPS writes registered names in single marks and the owner kept double marks
  as the site's own convention.
- **`docs/NAME_MARKS_PLAN.md`**: points 1 to 9 of the brief, the "as built" section for the
  build, and the questions table (section 11).
- **`docs/NAME_MARKS_NAMES.md`**: the 193 names that change when the marks are stripped, each
  with its plant code, sheet row and name after stripping.
- `CHANGELOG.md` entry; `REMAINING_WORK_ESTIMATES.md` row 8f (and section 8's total);
  `handoff.md` "Start here": one bullet that the batch is approved and under way, and what
  is next; one row in `usage-log.md`.

## Facts found (read-only)

- Rehearsal copy: 498 imported plants, all Individual, all typed whole names. **193 names**
  change on stripping (58 with a straight single mark used as a quotation mark, 131 with a
  straight double mark, 14 with a curly mark; 10 have two kinds). The brief's 197 was the
  kinds added up; 193 is the count of names. Names with only an apostrophe in a word
  (`xCobra's Nest`) do not change.
- **Two groups become newly one name**, all rows Division: rows 102 + 229 (xMoorei
  Wilkerson's Red) and rows 133 + 199 + 207 (Flava Rubricorpora Claret MK F25C). By the
  existing joining rule **498 plants becomes 495**. Row 229 is the "Multiples"/Rob Co row;
  row 133 is the ended plant, which (D165 (4)) then becomes a passed-on later receipt.
- **Brackets that do not hold a cross:** 3 names (a note in rows 279 and 482, one name in
  row 424), and one unclosed bracket (row 371).
- **Real database:** 3 plants. #1 and #2 are Individual with typed names and no marks; #3 is
  a Registered Cultivar made from parts, shown `Sarracenia xMoorei "Yellow Hornet"`, which is
  unchanged under the new rule. Only its `name_key` holds marks, so migration `0048` is
  needed for the keys only. No other table holds a quotation mark in a name, parent, value
  or note.
- The stripping rule had to treat two cases specially, found in the sheet: `x'Dragon Queen'`
  (a mark after the hybrid sign; gives "x Dragon Queen") and `x”Elvis` (a mark between two
  letters becomes a space).

## Recommendations (points 1–9)

1. Marks go around the Clone name part, made or found once (as whole words) in a typed
   name; from Cultivar upward a clone name is required (extends D105/D117).
2. Marks stored in `plants.name`, rewritten in `PlantStageService`'s three stage writes in
   the same transaction; no new column; `name_key` from the name without marks;
   `ParentName::key()` unchanged; no second history line.
3. Typed marks are taken out on saving, with a message; never refused.
4. One stripping rule (`Core\NameMarks::strip()`), keeping apostrophes inside words; the
   import strips column B only; typed cross parents and the ICPS name are stripped on saving.
5. Brackets: build nothing; the four rows listed for the owner.
6. Two new same-name groups; 495 plants.
7. No real name changes; migration `0048` for plant 3's key.
8. Form help, the made name, seed data and 13 test files' fixtures change; pages read the
   stored name and need nothing.
9. Two build sessions, A 5–7 points (rule and site, migration `0048`), B 2–3 (import, seed,
   documents); the rehearsal checks listed in section 9.

**No question needs the owner.**

## Checks

- The suite: **1223 passed, 0 failed** (with the line-endings test, which covers `docs`).
- All files written LF, UTF-8 without a byte-order mark.
- Usage (Max, `get_usage`): 5-hour 34% → 37%, weekly 9% → 9%, Fable weekly 5% → 5%.
  About 3 points, within the 2–3 estimate.
