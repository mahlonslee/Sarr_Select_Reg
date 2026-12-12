# Name marks, build session A (2026-12-10)

Batch job 2a of the name-marks batch (D166). Builds `NAME_MARKS_PLAN.md` section 9, session
A (steps 1 and 2). Model: Opus 5.5.

**Result: the suite is fully green, 1248 pass, 0 fail** (1223 before; 25 new tests). No test
under `tests/Import/` or a seed test failed, so nothing waits for session B because of this
build. Migration `0048` is applied to the real database; `tools\check-integrity.php` exits 0
with the new check (11 checks, nothing found). The real site answers on `/`, `/plants` and
`/plants/SARR-000003` (200), and plant 3's page still shows `Sarracenia xMoorei "Yellow
Hornet"`. The test site answers on `/plants` (200); it was not touched (no `test-env.php`
change, no seed or import, the test copy not written).

## What was built

- **`Core\NameMarks`** (new): `strip()` is the rule of plan section 4, judging each mark
  by the characters on either side of it in the text as typed; `has()` says whether
  stripping would change a text. Test table `tests/Core/NameMarksTest.php` holds all 13
  tricky names of section 4 and their results.
- **`Plants\PlantName`**: `fromParts()` / `full()` give the plain name (no marks);
  `clean()` (was `cleanPart($part, ...)`) strips marks from the full name and every part;
  `plain()`; `key()` (the `ParentName::key()` of the plain name, so `name_key` is the same
  at every stage); `forStage(plain, clone, stage, madeFromParts = false)`; `cloneRun()` and
  `cloneCount()` (whole words, capitals ignored; in a made name the clone name is the end).
  `MARKED_FROM = Stage::Cultivar`.
- **`Plants\CultivarNameRule`**: from Cultivar upward a plant needs a name, a clone name its
  name holds (made: the end; typed: once, as whole words), and a name no other Cultivar or
  above has; compared by `PlantName::key()`. `problemFor(plant, stage)` is what every former
  caller now asks (stage move by hand, request asked / shown / approved, ICPS set by hand or
  by suggestion); `changeErrors()` (keyed `name` or `clone_name`) for an edit;
  `takenProblem()` alone for a restore. The three refusal sentences of plan section 1.
- **`PlantInput`**: the name is worked out for the plant's stage (`columns()` takes the
  stage); `name_key` from the plain name; parents stripped; `hasMarks()`; the edit form shows
  a typed name without the site's marks, so saving it unchanged changes nothing.
- **`PlantService`**: new plants at Individual (plain names), an edit at the plant's own
  stage; `guardRename()` asks `changeErrors()`, so changing or clearing the clone name of a
  Cultivar is checked too; `sameNamed()` by the plain key.
- **`PlantStageService`**: the three stage writes (`change()`, `moveByRequest()`,
  `moveForIcps()`) go through one private `writeStage()` that writes `stage` and the name
  `forStage()` gives, in the caller's transaction. The name is not logged as a change of its
  own (plan section 2).
- **`IcpsService`**: the registered name stripped on saving.
- **Search**: `CrossSearch::searchKey()` strips the searched text; `PlantListFilter` reads it
  from there, so `/plants` and `/crosses` both find `'Pastel'` as Pastel.
- **`DirectionalCrossService`**: typed pod and pollen parents stripped.
- **`PlantFormController`**: after an add, a pick-out or an edit with marks typed in a name,
  part or parent, the info line *"The quotation marks you typed were left out; the site adds
  them from the plant's stage."*; the same-name warning compares plain keys.
- **`templates/plants/form-identity.php`**: the help line of plan section 3, and that a
  plant from Cultivar upward needs its clone name.
- **Migration `0048_name_keys_without_marks.sql`**: recomputes `plants.name_key` where it
  holds a mark (plain SQL `replace`s: every double mark and opening single mark, a single
  mark next to a space, a bracket or an end; apostrophes inside words stay). Real database:
  plant 3's key `sarracenia xmoorei "yellow hornet"` → `sarracenia xmoorei yellow hornet`;
  no name changed.
- **`Integrity\PlantNameCheck`** (new) and `IntegrityCheck::plantNames()`: every plant's
  stored name is the one `forStage()` gives (a made name made again from its parts),
  `name_key` is `PlantName::key(name)`, and a plant at Cultivar or above whose clone name
  cannot be placed is listed.

## Files changed

New: `src/Core/NameMarks.php`, `src/Integrity/PlantNameCheck.php`,
`database/migrations/0048_name_keys_without_marks.sql`, `tests/Core/NameMarksTest.php`,
`tests/Plants/NameMarksStageTest.php`.

Changed: `src/Plants/PlantName.php`, `PlantInput.php`, `PlantService.php`,
`PlantStageService.php`, `CultivarNameRule.php`, `IcpsService.php`, `PlantRemovalService.php`
(restore asks only `takenProblem()`), `PlantFormController.php`;
`src/Stages/IcpsSuggestionService.php`, `StageRequestReader.php`, `StageRequestService.php`
(one call each: `problem($plant, $to, $plant->name)` → `problemFor($plant, $to)`);
`src/Crosses/CrossSearch.php`, `DirectionalCrossService.php`;
`src/Integrity/IntegrityCheck.php`; `templates/plants/form-identity.php`.

Tests changed: `tests/Plants/PlantNameTest.php` (rewritten for plain names and marks by
stage), `PlantNamePartsTest.php` (plain names and key at Individual; the Cultivar rename
test gives the clone name), `CultivarNameRuleTest.php` (fixtures `pick()` / `rename()` give
the whole name as clone name; marked names at Cultivar), `IcpsDesignationTest.php`,
`tests/Integrity/IntegrityCheckTest.php` (one new test), `tests/Pages/PageMetaTest.php`
(the escaping test: a name can no longer hold `"`, so it checks the angle brackets), and the
fixtures of `tests/Stages/StageDecisionTest.php`, `StageRequestRulesTest.php`,
`StageRequestTest.php`, `StageRulesTest.php`, `FormerReviewerTest.php`,
`RegisteredCultivarRequestTest.php`, `tests/Settings/SettingsPageTest.php` and
`IcpsDesignationTest.php` (a typed name `X` given `'clone_name' => X`). `HomePageTest` moves
plants by SQL and needed nothing.

`PlantService.php` is now exactly 400 lines (403 before). The seven test files over 400
lines were over before this job; no line was added to them.

## Not foreseen by the plan, and how it was settled

1. **`×` before a mark.** Rule 3 turns a mark between two letters into a space; `×` is a
   symbol, not a letter, so `×’Big’` becomes `×Big`, while `x’Big’` becomes `x Big`. None is
   in the sheet. Kept to the plan's wording, with a test. *Line for D167 if wanted: "A mark
   right after the sign × is simply removed (× is not a letter), so ×'Big' becomes ×Big;
   after the letter x it becomes a space."*
2. **The field of a refusal on the Edit page.** A missing or misplaced clone name is shown
   at "Clone name", a taken or missing name at "Full name" (`changeErrors()`).
3. **Restoring a removed Cultivar** asks only whether its name is taken, as before; a plant
   removed before D166 without a clone name is not kept removed for that.
4. **The name's length** is measured without the stage's two marks (they are the site's),
   so a name of 100 characters is stored as up to 102 at Cultivar. No column limits it.
5. **A made name whose clone name appears earlier too** (`Sarracenia Flava Flava`): the
   marks go on the end, which is where a made name's clone name is.

## For session B

- Nothing failed in `tests/Import/` or the seed tests, so there is no list of failures.
- `PlantName::cleanPart($part, $text)` is now `PlantName::clean($text)`; `fromParts()` gives
  no marks. `src/Import/` does not call either (checked).
- The import can use `Core\NameMarks::strip()` for column B and `NameMarks::has()` to count
  names whose marks were taken out.
- The seed must give its Cultivars and above a clone name and the name
  `PlantName::forStage()` gives, or the new integrity check lists them on a seeded copy
  (each "is shown without quotation marks: its clone name is empty").

## Paste-ready lines

**CHANGELOG.md** (top):

```
## 2026-12-10 — Name marks, build A: the rule and the site (D166)

Quotation marks in plant names follow the stage: none below Cultivar, single around the
clone name at Cultivar, double at Registered Cultivar, worked out by `PlantName::forStage()`
and stored in `plants.name` wherever a name or a stage is written (the three stage writes of
`PlantStageService` go through one `writeStage()`). From Cultivar upward a plant needs a
clone name its name holds (made: the end; typed: once, as whole words), asked by
`CultivarNameRule` everywhere it was asked before and on an edit of the clone name. Marks
typed in a name, a part, a plant's or cross's parent, or the ICPS registered name are taken
out by the one rule of new `Core\NameMarks` (apostrophes inside words stay), with an info
line on the saved page; the form help says so. `name_key`, "Same name" and the search compare
the plain name. Migration `0048` (keys only; on the real site plant 3's key). New integrity
check `Integrity\PlantNameCheck`. 1248 pass. Report `agent-reports/2026-12-10-name-marks-build-a.md`.
```

**ARCHITECTURE.md**, "A plant's name in parts", replace the sentence "the typed name, or
`Sarracenia` and the filled parts with the clone name in double quotation marks" and add
after the bullet's first sentence:

```
the typed name, or `Sarracenia` and the filled parts, both plain; then
`PlantName::forStage()` puts the clone name in single quotation marks at Cultivar and double
at Registered Cultivar (D166): in a made name the clone name is the end, in a typed one it
must be there once as whole words (`cloneRun()`), else the name is shown as typed. Marks
typed anywhere are taken out by `Core\NameMarks::strip()` (one rule for the forms, the
search and the import); `PlantName::plain()` is the stored name without marks and
`PlantName::key()` its `ParentName::key()`, which is `name_key` at every stage.
`PlantInput::columns()` takes the plant's stage; every stage write
(`PlantStageService::writeStage()`) rewrites `name` in the same transaction, unlogged.
`CultivarNameRule` asks for a clone name its name holds from Cultivar upward
(`problemFor()`, `changeErrors()` for an edit, `takenProblem()` alone for a restore).
`tools\check-integrity.php` checks every stored name and key against `PlantName`
(`Integrity\PlantNameCheck`).
```

**DATA_MODEL.md**, the "(name in parts)" row, replace "`name` / `name_key` hold the full
name either way." with:

```
`name` holds the full name with the clone name in quotation marks by stage (none below
Cultivar, single at Cultivar, double at Registered Cultivar; D166, `Plants\PlantName::forStage()`);
`name_key` is the compared form of the name without marks (`PlantName::key()`), the same at
every stage. `0048_name_keys_without_marks.sql` rewrote the keys that held a mark.
```

**usage-log.md**:

```
| 2026-12-10 | Sarr_Select_Reg | Name marks, batch job 2a, build session A: Core\NameMarks (stripping rule, 13-name test table), PlantName plain/forStage/key, CultivarNameRule clone-name requirement from Cultivar up, marks stripped in forms/parents/ICPS/search with saved-page line, stage writes rewrite the name, migration 0048 on the real database (plant 3's key), new integrity check; 13 test files' fixtures given clone names; 1248 pass, integrity clean, both sites answer; nothing for session B to fix; backups 2026-12-10_name-marks-a-before and -done | Opus 5.5 | 5-hour 37% -> 40%, weekly 9% -> 9% | estimate 5-7 points, used about 6 |
```

## Usage

- Before: 5-hour 37 %, weekly (all models) 9 %.
- After: 5-hour 40 %, weekly (all models) 9 %.

## Backups

- Site folder: `C:\xampp\Sarr_Select_Reg_backups\2026-12-10_name-marks-a-before` and
  `2026-12-10_name-marks-a-done`.
- Real data before `0048`: `tools\backup.php make` → `storage/backups/2026-12-11_043528`
  (verified; database at `0047`).
