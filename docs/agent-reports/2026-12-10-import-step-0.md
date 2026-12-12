# Import step 0: the owner's answers worked into the plan (2026-12-10)

Documents only. No code, database, test or migration was touched; the spreadsheet was read,
not changed (through `Import\XlsxReader` in a scratch script outside the site folder). No
backup and no test run, as the brief said.

## 1. What changed

- `docs/IMPORT_PLAN.md` revised: the eleven questions marked answered (section 2); the
  repeated names by the owner's rule (section 3); the value mapping (section 4); the run and
  the steps with new estimates (sections 5 and 6); nine questions still open (section 9).
- `docs/IMPORT_ANSWERS.md`: a pointer to the revised plan, nothing else.
- `docs/agent-reports/2026-12-10-import-plan-before-step-0.md`: the plan as it was, kept
  unchanged (the option tables of the eleven questions), since the folder has no Git.

## 2. The biggest finding

**Most of what the plan meant to build as custom fields was built since, as built-in
features, with the plant page (D159, D160):** hybrid class and species shares (makeup),
the four traits with six states worded by the owner, "Received as" and "Number received" on
the collection record, and later receipts. The import's old step 1 ("the fields") goes; only
"Locale or Genetics" needs a custom text field, which the owner makes under Admin > Fields.

## 3. The seven points of the brief

1. **Notes public or private: already possible.** `Reports\ReportVisibility` (Public,
   Private, Draft) is set per note; the author, Moderators and Admins change it on
   `/reports/{id}/edit` (`ReportService::update()`, `guardEditable()`). The importer sets it
   in `SheetImporter::import()` (now `PrivateToStaff`); step 2 passes `Public`. Nothing to
   build. The owner is the notes' author (question 1), so the owner switches any one.
2. **Trait values as percentages.** The sheet's values (2, 1, 0.66, 0.5, 0.25, "?") map
   one-to-one onto the built-in `Plants\TraitState` (Homozygous, Heterozygous (Het.), 66% /
   50% / 25% pHet., "?"). No cell holds 0. A custom number field could carry a percentage
   but would sit outside the Traits card and lose its pills and filters: not advised.
   Options for 0 and other percentages: plan section 9, question 2.
3. **Inheritance type.** Belongs on each trait of the system list "Plant traits"
   (`option_items` of list `traits`); a custom field cannot carry it (custom fields belong
   to records). Options and costs: plan section 9, questions 3 and 4.
4. **Repeated names.** By the rule, 21 rows make 14 plants (503 rows → 496 plants); pairs
   118/289 and 357/436 flagged (the owner's own notes ask "Same or different?"; 436 is called
   a sibling). Plan section 3 and section 9, question 5.
5. **"Multiples".** Row 228: two clones, "Clone A from Sprouse … Clone B from Danny Powell".
   Row 229: one division "from Rob Co". Plan section 9, question 6.
6. **Many spreadsheets.** What is tied to this sheet, and (a) 2 points, (b) 10–14,
   (c) 30–45 plus a security review: plan section 9, question 9. Found in passing: the
   "already imported" check reads the first line of a note, which becomes fragile once
   notes are public and editable; an import ledger replaces it in step 3.
7. **"Seed".** Still open; 62 of 146 seed rows speak of seedlings, clones or potting up,
   none of sowing. Plan section 9, question 1, recommending "Received as: Seedling".

Other facts checked in the sheet: no Pure row has two species; no row's shares pass 100%
(so the makeup rules refuse no row); 10 notes name a price.

## 4. Estimates

Still to spend with the recommendations: **about 36–49 points** (step 1, trait inheritance,
5–7; steps 2–6, the import, 31–42). The first plan said 38–51 for the import alone; the
built plant page saved its field step, and the joined rows, the ledger and the inheritance
step add some back.

## 5. Lines to paste (files this session was told not to edit)

**`DECISIONS.md`**, the next free number (D163 when this was written; D162 was the last):

> | D163 | (owner, 2026-12-10, answering the eleven questions of `IMPORT_PLAN.md` section 2: *"3. notes should be able to be set for public or private. The rest go with your suggestions"*; then *"Start public"*; *"no those are not the same"* (EBAY / Cooks EBAY, FTK / FlavaKing); *"Multiples should be the same plant unless its seed from a cross, or a growout before any individual plant records are assigned"*; *"yes in percentage, homozygous = 200%, heterozygous = 100%, possible het from 1-99%, 0= not present"*; traits labelled by inheritance type, Recessive, Dominant, Incompletely Dominant; *"we will try many spreadsheets"*, `DB Sample.xlsx` the first test sheet.) **The import of the owner's spreadsheet follows `IMPORT_PLAN.md` as revised on 2026-12-10.** (1) The owner's own account adds and holds every record. (2) Holdings show their holder. (3) Each row's Notes become one note on the collection record, **public to start**; the owner switches any note to private on its Edit page (already possible, `ReportVisibility`). (4) Class, species shares and traits go to the plant's built-in makeup and traits (D159); Received as and Number received to the collection record; "Locale or Genetics" to a custom text field the owner makes. (5) A seed row is one plant record with its count. (6) The count is "Number received"; a count of 0 is a holding that has ended, "Passed on". (7) Rows of one name are one plant, except seed rows; later rows become later receipts on the one collection record. (8) Sources stay typed names, tidied by the owner in the sheet; EBAY and Cooks EBAY, FTK and FlavaKing are different sources. (9) Trait values are percentages: 200% homozygous, 100% heterozygous, 1–99% possible het, 0 not present; the sheet's 2, 1, 0.66, 0.5, 0.25 are 200%, 100%, 66%, 50%, 25%, and "?" is Unsure. Each trait is to carry an inheritance type (Recessive, Dominant, Incompletely Dominant). (10) Unsure rows the owner does not settle come in as "Unsure". (11) **An exception to the rule that only `tools\migrate.php` changes the real database:** `tools\import-sheet.php --real` may write it, only after a rehearsal of every row on a copy, the owner's yes to that rehearsal, and a verified backup made minutes before. The tool is to serve more spreadsheets than this one. **Still the owner's to give:** the nine questions of `IMPORT_PLAN.md` section 9. **Not approved by this decision: any building.** Each step of `IMPORT_PLAN.md` section 6 needs its own estimate and yes. |

**`docs/handoff.md`**, under "Start here":

> - **Import, step 0 done (2026-12-10, documents only):** `IMPORT_PLAN.md` revised for the owner's answers; nine questions for the owner in its section 9 (Seed means seedling?; trait 0% and other percentages; where the inheritance type lives and each trait's type; two flagged name pairs 118/289 and 357/436; "Multiples" rows 228/229; notes of rows 133/134 private; the Locale field; what "many spreadsheets" covers). Estimate still to spend: 36–49 points (import 31–42, trait inheritance 5–7). Proposed decision wording in `docs/agent-reports/2026-12-10-import-step-0.md`. Next: the owner's answers, then step 1 or 2.

**`docs/agent-backlog.md`** is not on the do-not-edit list but was left alone; if it lists
the import's steps, they now read as `IMPORT_PLAN.md` section 6.

**`usage-log.md`** (model-routing folder): see section 6 below for the figure.

## 6. Usage

Before: 5-hour 22%, weekly 3%. After: 5-hour 25%, weekly 4%. **About 3 points**, inside the
3–5 estimate. For `usage-log.md`: "2026-12-10 import step 0 (plan revision, documents only): about 3 points of the 5-hour window, 1 of the week."
