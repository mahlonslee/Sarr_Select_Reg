# Import step 0b: the plan made final (2026-12-10)

Documents only. No code, database, test or migration touched; no import run. The spreadsheet
was read, not changed (through `Import\XlsxReader` in a scratch script outside the site
folder). No backup and no test run, as the brief said.

## 1. What changed

- `docs/IMPORT_PLAN.md`: the nine questions of section 9 marked answered in the owner's
  words and carried into the body (Seed stays "Received as: Seed"; the trait words with the
  percentage plus "Not present (0%)"; the inheritance type on each trait, all four
  Recessive; rows 118/289 and 357/436 two plants each, 498 plants; "Multiples" rows 228/229;
  every imported note public, 133 and 134 included; the note form's default; the import
  ledger for more of the owner's sheets; the column-finding script under "left out").
  New section 4a sorts the "Locale or Genetics" column. Section 6 is the final step list.
- `docs/DECISIONS.md`, **D163 only**: the three later confirmations (8: yes; 6: the
  recommendation; 7: rows 133/134 public) and the reading of answer 2 as not objected to,
  in the owner's words; the "not yet reworked" sentence replaced.
- `docs/IMPORT_ANSWERS.md`: marked fully carried into the plan and D163.

## 2. Locale or Genetics (plan section 4a)

503 cells: places 91 rows by rule ("Locale: …" 87, quoted 2, split at "Locale:" 2), makeup
in words 174, makeup with a code or remark 8, trait words 20, breeder codes and lineage 61,
remarks 14, mixed 7 (rows 92, 504, 20, 112, 461, 248, 160), nothing 128 (120 empty, 5 "?",
3 "Locale:" alone). There is **no built-in locale field**; "the plant's locale field" is the
custom field "Wild locale" (D159 b, section Origin), which the tests already use.

**Proposal, the one question left for the owner:** places to "Wild locale"; everything else,
as typed, to "Lineage note" (also Origin); the seven mixed rows as the plan's table says.
Recommended: yes. The tool's rule is only *"Locale:" or a whole quoted cell is a place*.

## 3. The note form's default

**Already so; nothing to build.** A new note or grow report opens with "Who can read it" =
Public (`ReportController`'s new-form defaults, `'visibility' => ReportVisibility::Public`);
the writer may pick Private or Draft (radio buttons, `templates/reports/form.php`); an
unknown value is stored Public (`ReportVisibility::fromInput()`). The rule is already **D44**
("Reports and photos are public unless marked private"); D163 now records that the owner's
answer confirms D44, so no new decision number is needed. A literal "Private" tick box would
cost about 1–2 points and drop Draft; not proposed. Only the importer differs today
(`SheetImporter` writes `PrivateToStaff`); step 2 changes it to `Public`.

## 4. The steps (plan section 6)

| # | Step | Migration | Beside 8e step 3 | Est. |
|---|---|---|---|---|
| 1 | Trait words, "Not present (0%)", inheritance type (all four Recessive) | `0046` | **yes**, kept out of `PlantFormController`, `PlantService`, `templates/plants/form.php` | 6–8 |
| 2 | The mapping (incl. the Locale rule and its seven rows) | none | **yes** | 8–10 |
| 3 | Joined rows, ledger, `--real` (not used) | yes, the next free (`0047` after step 1) | yes, after step 2 | 9–12 |
| 4 | The rehearsal | none | yes (no code) | 6–8 |
| 5 | What the owner's look turns up | unknown | decided then | 4–6 |
| 6 | The real run | none | no, alone | 5–7 |

**Total still to spend: 38–51 points** (import 32–43, step 1 6–8); was 36–49. Steps 1 and 2
can run beside 8e step 3 and beside each other; a step run beside another session leaves its
lines for the shared documents in its report.

## 5. Lines to paste (files this session was told not to edit)

**`docs/handoff.md`**, under "Start here":

> - **Import plan final (step 0b, 2026-12-10, documents only):** `IMPORT_PLAN.md` carries all twenty answers; D163 completed; `IMPORT_ANSWERS.md` marked carried. One yes left for the owner: section 4a (places in "Locale or Genetics" to the custom field "Wild locale", everything else as typed to "Lineage note", seven mixed rows as listed). The note form already defaults to Public (D44): nothing to build. Steps 1–6: 38–51 points (import 32–43; trait words and inheritance 6–8). Steps 1 and 2 can run beside 8e step 3. Next: the owner's yes to 4a, then step 1 and/or 2. Report: `docs/agent-reports/2026-12-10-import-plan-final.md`.

**`docs/REMAINING_WORK_ESTIMATES.md`**, the import's line (whatever form it has there):

> Phase 10 import: 38–51 points still to spend (steps 1–6 of `IMPORT_PLAN.md` section 6; import 32–43, trait inheritance 6–8), plan final 2026-12-10.

**`CHANGELOG.md`, `ARCHITECTURE.md`, `DATA_MODEL.md`:** nothing (no code changed).

**`usage-log.md`** (model-routing folder):

> 2026-12-10 import step 0b (plan made final, documents only): about 4 points of the 5-hour window (2% → 6%), 1 of the week (4% → 5%).

`docs/agent-backlog.md` was not touched; if it lists the import's steps, they now read as
`IMPORT_PLAN.md` section 6.

## 6. Usage

Before: 5-hour 2%, weekly 4%. After: 5-hour 6%, weekly 5%. **About 4 points**, at the top of
the 2–4 estimate, under the 8 stop.
