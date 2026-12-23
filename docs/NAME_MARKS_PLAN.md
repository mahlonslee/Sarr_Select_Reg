# Plan: quotation marks in plant names (D166)

**Changed by D207 (2026-12-22):** single marks at Registered Cultivar too. Where this plan says
double marks at Registered Cultivar, read single marks.

**Status: plan written 2026-12-10, job 1 of the name-marks batch the owner approved on
2026-12-10 ("Yes, run it": 1 this plan, 2 the build, 3 the rehearsal again). Built and
rehearsed again on 2026-12-10 (section 10): the batch is done.**
D166 wins if this file ever disagrees. No question here needs the owner (section 11), so
under batch approval the supervisor may go on to the build.

Source: the owner, 2026-12-10, looking at the rehearsal of the import (D166):

- *"One big problem I see is parentheses being used for plants other than registered
  cultivars."* Asked which marks: *"cultivars should be single quotation marks, registered
  cultivars double quotation marks, round brackets denote a cross or multiple crosses if
  multiple sets of brackets are used."*
- (1) a plant below Cultivar (Individual, Candidate, Select) with a clone name gets **no
  marks**; (2) **the site adds the marks itself from the plant's stage** (single at
  Cultivar, double at Registered Cultivar), so they change when a plant moves up, and the
  clone name is stored without marks; (3) the import **strips all quotation marks** from the
  sheet's names: every plant comes in at Individual with a plain name.
- This amends D159 (a) (the clone name in double marks at every stage). The supervisor told
  the owner that the international code and the ICPS write registered cultivar names in
  single marks; the owner kept the rule, so it is the site's own convention.

Read for this plan: D20, D105, D117, D159, D163, D165; `ARCHITECTURE.md` "A plant's name in
parts"; `Plants\PlantName`, `PlantInput::nameColumns()`, `CultivarNameRule`,
`Crosses\ParentName`, `templates/plants/form-identity.php`, `PlantStageService`,
`IcpsService`, the import's name path (`SheetRowMapper` → `PlannedRecord::$plantName` →
`RowJoiner` → `SheetImporter::import()`). Facts counted read-only on the rehearsal copy and
the real database on 2026-12-10.

**In one paragraph.** Marks are put around the **clone name** and nowhere else; the site
works them out from the stage and stores the result in `plants.name`, so every page, list,
preview and cross page goes on reading one text. Below Cultivar a name has no marks at all.
A plant can reach Cultivar only when the site knows its clone name: the Clone name part is
filled and is either part of the made name or found once, as whole words, in the typed
name. Marks typed by anyone (forms, import) are taken out by one rule that keeps
apostrophes inside words. The name key (what "Same name", the name rule and the search
compare) is always worked out from the name without marks. The import strips the sheet's
names, which makes two pairs of rows newly one name: the rehearsal will have **495 plants,
not 498**.

---

## 1. Where the clone name is

The site can only place marks around words it knows are the clone name. Of the rehearsal's
498 plants none is made from parts (all are typed whole names); of the real site's 3, only
plant 3 ("Yellow Hornet") is.

| Option | What it does | Against it |
|---|---|---|
| A. Marks only for made names | A name made from the parts gets marks by stage; a typed whole name is shown as typed, never with marks | A plant at Cultivar with a typed name (every imported plant the owner promotes) would show no marks, against the owner's rule, with no sign anything is missing |
| B. The importer cuts the quoted text into the clone name | `Flava MK F195 'Kimber Red Ruffles'` comes in with clone name "Kimber Red Ruffles" | Ruled out by D159 (a): "nothing is cut into parts by a tool"; and the owner's answer (3) says strip all marks, every plant at Individual with a plain name. Many marked texts are not clone names (`Psittacina "Yellow" AF`, `x(Oreophila “Centre, AL” ...)`, a place, a colour) |
| **C. The clone name, made or found (recommended)** | The Clone name part says which words are the clone name. In a made name it is the last part, as now. In a typed name the site finds it: the clone name must occur **exactly once, as whole words** (capitals and spacing ignored), and the marks go around that run of the typed text as it was typed | Needs the clone name filled before a plant reaches Cultivar (below) |

**Recommended: C**, with one new check that makes the owner's rule hold everywhere: **from
Cultivar upward a plant must have a clone name, and its name must hold it** (made from the
parts, or typed with the clone name in it once). It extends D105 (a plant has a name from
Cultivar upward) and lives in `CultivarNameRule`, so it is asked at the same places: asking
for Cultivar or above, approving, a move by hand, the ICPS designation, and a rename or
clearing of the clone name of a plant already at Cultivar or above. The refusal says what
to do, for example: *"SARR-000086 has no clone name. From Cultivar upward the site puts the
clone name in quotation marks: fill "Clone name" on the plant's Edit page (the words of the
name that are the clone's own)."* or *"The clone name "Pastel" is in the name twice ..."*
or *"... is not in the typed full name"*.

How the owner promotes an imported plant: on its Edit page they fill Clone name with the
words of the name that are the clone ("Kimber Red Ruffles"), leave the typed name as it is,
then ask or move it up. `Flava MK F195 Kimber Red Ruffles` becomes, at Cultivar,
`Flava MK F195 'Kimber Red Ruffles'`; nothing else in the typed name changes.

**What a plant at Cultivar or above with only a typed whole name shows:** after the build,
none can come about through the site. One already there (none today: plant 3 is made from
parts) would be shown exactly as typed, without marks, and the integrity check lists it
(section 9, step 2) so it can be put right.

## 2. What is stored and what is worked out

**The marks live in `plants.name`.** It stays the one text every page, list, search result,
link preview, cross page and history line reads; adding marks on display instead would
mean changing every one of those readers and every SQL that sorts or shows a name. One
function works the shown name out, `PlantName::forStage(plain name, clone name, stage)`, and
it is called wherever a name or a stage is written, inside the same transaction.

- **The plain name is not a new column.** It is the stored name with its marks taken out by
  the stripping rule of section 4 (`NameMarks::strip()`), which gives back exactly what was
  there: the site's marks only ever sit around the clone name, and typed marks are never
  stored any more. A made name is simply made again from its parts. So no column is added.
- **`name_key`** is the key of the **plain** name (`ParentName::key(NameMarks::strip($name))`),
  the same at every stage. So **"Same name"** (D20, D33), **`CultivarNameRule`** (D105,
  D117) and **the search** compare names without marks: `Flava 'Pastel'` and `Flava Pastel`
  are one name, and a plant moving up never starts or stops matching another.
  `ParentName::key()` itself is **not** changed: the cross keys (and their UNIQUE rule of
  migration 0007) stay as they are.
- **The search** takes the marks out of the searched text too (`PlantListFilter`, and the
  cross search's parent text), so typing `'Pastel'` finds Pastel.
- **Where the stage changes:** every stage write is in `PlantStageService`: the move by hand
  (`change()`), an approved request (`moveByRequest()`, which
  `StageRequestService` calls) and the ICPS designation set or cleared (`moveForIcps()`, which
  `IcpsService` calls). Each writes `['stage' => ..., 'name' => PlantName::forStage(...)]`
  through one private method. A new plant starts at Individual, so `PlantService::create`
  never adds marks. An edit of the name or its parts (`PlantService` update) works the name
  out for the plant's current stage.
- **The history:** the stage change keeps its one change-log line and stage-history entry,
  as now. The name that follows from it is not logged as a second change, because no person
  changed it; the plant's page shows the new name. Earlier history lines keep the text as
  it was then. A name changed on the Edit page is logged as now, with the shown names.
- **The ICPS registered name** (`icps_name`) is shown as typed, after "Registered with the
  ICPS as"; its typed marks are taken out on saving like a name's.

## 3. Marks typed from now on

**Taken out on saving, with a line saying so; never refused.** One rule for the forms and
the import (section 4), applied to the full name, the clone name and the other parts, the
typed parents of a plant, a cross's typed parents, and the ICPS registered name. The plant
form's help under Identity says: *"Do not type quotation marks: the site puts the clone
name in single marks at Cultivar and double marks at Registered Cultivar, and leaves them
off below."* When marks were taken out the saved page says *"The quotation marks you typed
were left out; the site adds them from the plant's stage."* Refusing would make a grower
retype a name for a mark the site would remove anyway; apostrophes inside words are kept,
so nothing a person meant is lost. (`PlantName::cleanPart()` already takes marks from
around a clone name; that becomes the general rule.)

## 4. The stripping rule, and names inside a cross

**The rule** (`Core\NameMarks::strip()`, one place, used by the forms, the key and the
import):

1. The marks are: straight `"` and `'`; curly `“ ” „ ‘ ’`.
2. A straight `'` or curly `’` **between two letters or digits is an apostrophe and stays**
   (`Kimber's`, `Doreen’s`, `Orgel's`), except straight after a lone hybrid sign `x` or `×`
   that starts a word (`x'Dragon Queen'`), where it is a mark.
3. Every other mark is taken out. A mark standing **between two letters or digits** becomes
   a space (`x”Elvis` → `x Elvis`, `x'Dragon` → `x Dragon`); anywhere else it is simply
   removed.
4. Spaces are tidied as everywhere (`ParentName::clean()`): `Flava " Waccamaw"` →
   `Flava Waccamaw`.

Unmatched or mixed marks need no pairing: each mark is judged alone. The one thing the rule
cannot tell is a possessive apostrophe at a word's end (`Jones'`); none is in the sheet,
and it would lose its apostrophe.

**The tricky names in the sheet** (all 193 are in `NAME_MARKS_NAMES.md`):

| In the sheet | After stripping |
|---|---|
| `Flava 'Kimber's Sister'` | Flava Kimber's Sister |
| `xMoorei 'Wilkerson's Red"` (single opening, double closing) | xMoorei Wilkerson's Red |
| `xMoorei 'Wilkerson's White Knight" BG` | xMoorei Wilkerson's White Knight BG |
| `x'Dragon Queen'` | x Dragon Queen |
| `xMoorei (Leucophylla “Covington” x”Elvis Wilkerson”)` | xMoorei (Leucophylla Covington x Elvis Wilkerson) |
| `x(Oreophila “Centre, AL” X Flava ‘Waccamaw")` | x(Oreophila Centre, AL X Flava Waccamaw) |
| `xSoperii (Alata ‘Night’ X Flava " Waccamaw")` | xSoperii (Alata Night X Flava Waccamaw) |
| `xExcellens (Prometheus” x Leuco HCW F)` (closing only) | xExcellens (Prometheus x Leuco HCW F) |
| `(Alata "Night" x Alata "Black Orgel's Orchids") FTK` | (Alata Night x Alata Black Orgel's Orchids) FTK |
| `Flava 'Bulloch Co BV' X Flava 'Pastel' - Red selections` | Flava Bulloch Co BV X Flava Pastel - Red selections |
| `Flava ‘Goldie’ x Flava Ornata BV “Bulloch Co”` | Flava Goldie x Flava Ornata BV Bulloch Co |
| `Leucophylla "Vigorous,White, Shapely"` | Leucophylla Vigorous,White, Shapely |
| `x((Doreen’s Colossus x purpurea heterophylla) x Grendel’s Sister) JA` | unchanged (apostrophes) |

**What the import strips:** only the plant's name (column B), by this rule, in
`SheetRowMapper` where `plantName` is set. The import ledger keeps the row's name as typed
in the sheet (`row_name`), because it is the record of the sheet; its "same name" test
compares keys, and is unaffected. The other cells are as `IMPORT_PLAN.md` section 4a says
(a whole Locale cell in marks already loses them).

**Parent names on cross records** (`ParentName`, typed pod and pollen parents of a
Directional Cross and of a plant): stripped on saving by the same rule (section 3). The real
database holds **no** typed parent with a mark, and the import makes no crosses (every
imported plant is "not from a recorded cross"), so nothing stored has to change. A parent
**linked** to a plant shows that plant's name, marks and all.

## 5. Round brackets

The owner's rule: round brackets denote a cross (several sets for a cross of crosses). Of
the rehearsal's 132 names with brackets, these hold something that is **not a cross**:

| Code | Row | Name | What the brackets hold |
|---|---|---|---|
| SARR-000278 | 279 | `xAerolata het. for AF (? unknown pollen parent)` | a note |
| SARR-000421 | 424 | `xMoorei (Leah Wilkerson)` | one name, no cross sign |
| SARR-000479 | 482 | `Leuco A x B (Hybrid? Doesn't look like Franklin Co)` | a note (the cross is outside the brackets) |
| SARR-000368 | 371 | `xExornata (Alata Bulbous Jasper x Purp Montana Select MW` | a cross, but the bracket is never closed |

The rest are crosses written in brackets, including `Purpurea Venosa AF ( x self)` and
`HCW(1x2)` (clone 1 × clone 2). (The row numbers are read from the copy's import ledger.)
**Recommended: build nothing for brackets now.**
A name is the grower's own text below Cultivar (D20); the list is for the owner, who may
tidy those four rows in the sheet before the real run. The import takes the names as they
are.

## 6. Rows that stripping makes the same name

By the rule of `IMPORT_PLAN.md` section 3 and D165 (1), rows of one name Received as
Division are one plant. Stripping makes two groups newly one name (every row Division; none
is in `RowJoiner::KEPT_APART`; no other row and none of the 3 real plants meets them):

| New name | Rows (rehearsal plant) | In the sheet |
|---|---|---|
| xMoorei Wilkerson's Red | 102 (SARR-000104), 229 (SARR-000228) | `xMoorei "Wilkerson's Red"`; `xMoorei 'Wilkerson's Red"` |
| Flava Rubricorpora Claret MK F25C | 133 (SARR-000134), 199 (SARR-000199), 207 (SARR-000207) | `... "Claret" MK F25C`; `... Claret MK F25C`; `... 'Claret' MK F25C` |

**So the import's 498 plants becomes 495** (503 rows still, every row in the ledger). Two
things follow from rules already decided:

- Row 229 is the "Multiples" row whose source is "Rob Co" (D163, question 6). Joined, row 102
  is the plant's first receipt and row 229 a later receipt from Rob Co.
- Row 133 is the ended plant (count 0, SARR-000134 in the rehearsal). Joined with rows 199
  and 207, which are still held, the plant is not ended: by D165 (4) row 133 becomes a later
  receipt with the line "Count 0 in the sheet: this receipt was passed on." That also
  settles the rehearsal's point "the ended plant says Not recorded in any collection yet".

Recommended: join them, as the rule says; the rehearsal lists them and the owner can still
say "keep apart" (one line in `KEPT_APART`). `F2` and `F3` names (`xMoorei 'Wilkerson's Red'
F2`) stay plants of their own. From row 199 on, the rehearsal's SARR numbers are lower (one less after row 199, two less after row 207, three less after row 229).

## 7. The three plants on the real site

Read-only from `storage/database/registry.sqlite`, 2026-12-10:

| Plant | Stage | Name parts | Shown today | After the build |
|---|---|---|---|---|
| SARR-000001 | Individual | none; typed `xMoorei Hot Lips` | xMoorei Hot Lips | the same |
| SARR-000002 | Individual | none; typed `Alata (R/B x Dark Streak)` | Alata (R/B x Dark Streak) | the same |
| SARR-000003 | Registered Cultivar, ICPS registered as "Yellow Hornet" | species or hybrid `xMoorei`, clone name `Yellow Hornet`, made from parts | Sarracenia xMoorei "Yellow Hornet" | the same (double marks at Registered Cultivar) |

**No stored name changes.** One stored key does: plant 3's `name_key` is
`sarracenia xmoorei "yellow hornet"` and becomes `sarracenia xmoorei yellow hornet`. Only
`tools\migrate.php` may change the real database, so **migration `0048`** recomputes
`plants.name_key` for rows whose key holds a mark (SQL `REPLACE` of the double marks, and of
single marks next to a space or an end; the integrity check of step 2 proves nothing is
left). No other table on the real site holds a quotation mark in a name, parent, value or
note (checked). The test copy is made afresh from the real database for the rehearsal.

## 8. Other places that write names with marks

| Place | Now | After |
|---|---|---|
| `PlantName::fromParts()` | clone name always in double marks | no marks; `forStage()` adds them |
| `templates/plants/form-identity.php` | help: "the clone name in quotation marks", "No quotation marks: the full name adds them" | the new help line of section 3 |
| `templates/plants/show/identity.php` (the Identity card) | shows the clone name part as stored (plain) | unchanged |
| Plant pages, lists, Home's featured plant, cross pages' linked parents, grower pages, link previews and descriptions (D154), the change log | read `plants.name` | unchanged code: they show the stored name, marks by stage |
| Grow reports, notes, photos | hold no plant name of their own | nothing to do |
| About and the help pages (`templates/pages`) | say nothing about marks | nothing; a sentence on About ("How a plant moves up": a Cultivar's clone name is written in single marks, a Registered Cultivar's in double) is offered to the owner at the walk-through, not added now |
| `FILL_IN_WORDS.md` | no name with marks | nothing |
| Seed data (`tools/seed-test-data.php`) | names `Load Cultivar N` at Cultivar and above, no clone name, written straight to the table | give those plants a clone name and the name `PlantName::forStage()` gives, so the integrity check stays clean on a seeded site |
| Tests | `PlantNameTest`, `PlantNamePartsTest` expect double marks at Individual; 13 test files move plants to Cultivar or above with typed names and no clone name | updated in the build (section 9) |
| The ICPS page | shows the registered name as typed | marks typed there are taken out on saving |

## 9. The build

**Two sessions, 7–10 points in all** (the supervisor's rough figure was 6–10 in one). The
new clone-name check touches the fixtures of 13 test files, which makes one session long;
splitting after the site's own rule keeps each under the hand-off limit. No session uses
the test site; the test site stays as the owner left it until job 3.

**Session A, the rule and the site (5–7 points).** Owns `src/Core/NameMarks.php` (new),
`src/Plants/PlantName.php`, `PlantInput.php`, `PlantService.php`, `PlantStageService.php`,
`CultivarNameRule.php`, `IcpsService.php`, `PlantListFilter.php`, the cross forms' input
(where `ParentName::clean()` takes a typed parent: `Crosses\DirectionalCrossService` and the
plant parent columns), `src/Crosses/CrossSearch.php` (the searched text),
`templates/plants/form-identity.php`, the plant forms' saved message, migration
`database/migrations/0048_name_keys_without_marks.sql`, and their tests.

1. `NameMarks::strip()` (section 4) with a test table of the sheet's tricky names; `PlantName`:
   `fromParts()` without marks, `forStage()`, finding the clone name once as whole words in a
   typed name, `plain()` (strip); tests. (1–2)
2. `CultivarNameRule`: the clone-name requirement from Cultivar upward (section 1), asked at
   every place it is asked now; `PlantInput` / `PlantService`: marks stripped from every
   typed name part, name and parent, `name` by stage, `name_key` from the plain name;
   `PlantStageService`: the three stage writes rewrite `name`; `IcpsService`: the registered
   name stripped; the search texts stripped; the form help and the saved message;
   migration `0048`; a check in `tools\check-integrity.php` that every plant's stored name
   and `name_key` are the ones `PlantName` gives for its stage (it lists a Cultivar with no
   clone name). Tests: a move up adds single marks, Registered Cultivar double, a move down
   or a cleared designation takes them off, a request approved does the same, a typed name
   with the clone name found once / twice / not at all, "Same name" across stages, search
   with marks typed; then the 13 test files' fixtures given clone names. (4–5)

**Session B, the import, the seed and the documents (2–3 points).** Owns
`src/Import/SheetRowMapper.php`, `ImportReport.php` (a line counting names whose marks were
taken out), `tools/seed-test-data.php`, their tests, and the documents: `ARCHITECTURE.md`
("A plant's name in parts"), `IMPORT_PLAN.md` (section 3's count, 495), `CHANGELOG.md`,
D166's "as built" line here (section 10).

3. The import strips the name (section 4), the report says so; `RowJoinerTest` with the two
   new groups (section 6); a `SheetRowMapperTest` row for `x'Dragon Queen'` and
   `xMoorei 'Wilkerson's Red"`. (1)
4. The seed gives its Cultivars a clone name; the integrity check clean on a seeded copy
   (run on a throw-away copy only while the test site is on: the session must not seed the
   owner's test site). Documents. (1–2)

**Migration:** one, `0048` (keys only, section 7). Run on the real database by
`tools\migrate.php run` with a backup first, as every migration.

**Job 3, the rehearsal again, must check:** a fresh copy (the owner's test site switched
off and on again by that job only); the two fields made through Admin > Fields;
`--rows=all`: 503 rows, **495 plants**, 0 refused, 503 ledger lines; the second run skips
all; no imported name holds `"`, `“`, `”`, `„`, `‘`, or a `'`/`’` that is not between two
letters (one SQL query); the tricky names of section 4 as listed; rows 102 + 229 one plant,
rows 133 + 199 + 207 one plant still held, with the "passed on" line on row 133's receipt;
the integrity check clean but for the photo files; on the copy, one imported plant moved to
Cultivar by hand is refused without a clone name, then shows single marks after the clone
name is filled, double marks at Registered Cultivar, none after a move back to Select; the
rehearsal record written again for the same fingerprint (the old one replaced), so `--real`
still needs the owner's yes to this rehearsal.

## 10. As built

(Each build session adds its line here.)

- **Session A, 2026-12-10 (Opus 5.5):** built as section 9 steps 1 and 2: `Core\NameMarks`,
  `PlantName` (plain names, `forStage()`, `key()`, `cloneRun()`), the clone-name requirement in
  `CultivarNameRule`, marks stripped in the forms, parents, ICPS name and search, stage writes
  rewriting the name, migration `0048` applied to the real database (plant 3's key), the
  check `Integrity\PlantNameCheck`. 1248 pass, nothing failed for session B. One point not
  foreseen: a mark after `×` (not a letter) is removed, not turned into a space. Report
  `agent-reports/2026-12-10-name-marks-build-a.md`.
- **Session B and job 3, 2026-12-10 (Opus 5.5, one session):** built as section 9 steps 3
  and 4: the import strips the name (`SheetRowMapper`), joins and picks rows by the plain name
  (`RowJoiner::nameKey()`), the report counts the rows stripped (196); the seed's Cultivars
  get a clone name (a large seed's name check clean); the documents. 1251 pass. Then the
  rehearsal again on a fresh copy: 503 rows, **495 plants**, 0 refused, 503 ledger lines, the
  second run skipped all, no imported name with a mark, the tricky names of section 4 as
  listed, rows 229 + 102 and 207 + 199 + 133 one plant each (row 133 a later receipt "passed
  on"), the integrity check clean but for the photo files, SARR-000266 refused at Cultivar
  without a clone name, then `Flava 'Kimber's Sister'`, `Flava "Kimber's Sister"`, and plain
  at Select. Not as section 6 foresaw: row 229, not 102, was received first (D167). Report
  `agent-reports/2026-12-10-name-marks-b-rehearsal.md`.

## 11. Questions

| # | Question | Recommendation | Kind |
|---|---|---|---|
| 1 | Where the clone name is | C: the Clone name part, made or found once in the typed name (section 1) | follows from the owner's rule |
| 2 | A plant moved to Cultivar or above without a clone name in its name | refused with a sentence saying what to fill; extends D105 / D117 (section 1) | follows from the owner's rule (the only way every Cultivar shows its marks); the owner can loosen it at the rehearsal |
| 3 | Marks stored or added on display | stored in `plants.name`, rewritten with every stage change in the same transaction; no new column (section 2) | follows from the owner's rule |
| 4 | What "Same name", the name rule and search compare | the name without marks (`name_key` from the plain name); `ParentName::key()` unchanged (section 2) | follows from the owner's rule |
| 5 | A stage change's effect on the name in the history | no second log line; the stage line stands (section 2) | follows from the owner's rule |
| 6 | Marks typed in the forms | taken out on saving with a message, never refused; apostrophes kept (section 3) | follows from the owner's rule |
| 7 | The stripping rule, including `x'Dragon Queen'` → "x Dragon Queen" and `x”Elvis` → "x Elvis" | section 4 | follows from the owner's rule |
| 8 | Typed cross parents and the ICPS registered name | stripped on saving like names (sections 3, 4) | follows from the owner's rule |
| 9 | Brackets that hold a note or one name (4 rows, section 5) | build nothing; the owner may tidy the sheet | follows from the owner's rule |
| 10 | The two groups newly one name (rows 102 + 229; 133 + 199 + 207) | joined by the existing rule: 495 plants (section 6) | follows from the owner's rule (D163 (7), D165); the owner can keep them apart at the rehearsal |
| 11 | Registered cultivars in double marks although the ICPS writes single | the owner's rule stands as the site's convention; it was said (D166) | the owner's decision, recorded |
| 12 | A sentence about the marks on About | offered at the walk-through, not added now (section 8) | follows from the owner's rule |
| 13 | One build session or two | two: A 5–7 points, B 2–3 (section 9) | for the supervisor |

**None needs the owner.**
