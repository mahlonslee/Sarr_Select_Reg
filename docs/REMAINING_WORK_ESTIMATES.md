# The remaining work, with estimates

Written 2026-12-10 by the supervisor session, after Jobs A, B and C of D160. **Nothing here is
approved.** Each job needs the owner's yes before it starts, and runs in its own fresh session.

Estimates are points of a 5-hour window (1 point = 1%). As measured so far, 7 to 8 such points
make about 1% of the weekly limit. Steps of 6 to 13 points have come in close to their
estimates (Jobs A, B and C: 12, 13 and 9).

**State on writing:** 1069 tests pass; migrations up to `0043`; weekly usage 52% (resets
2026-12-15 06:00 UTC).

---

## 1. Small fixes, one job (3 to 5 points)

Each is ready to build once the owner says yes; none needs a migration.

| # | What | Est. | Owner input |
|---|---|---|---|
| 1a | Round the photo corners: `site.css` uses `var(--radius)` and never sets it (P9 finding 2) | under 1 | yes |
| 1b | The header pill reads "Lidless carrier"; make it "Lidless Het." to match the owner's words (Job B) | under 1 | yes |
| 1c | A receipt's history note still shows column names ("received_as division; from_name …"); plain words, like item 11 (Job B) | about 1 | yes |
| 1d | A grower's page says "Nothing private is shown" while its owner, Moderators and Admins see private photos marked "private" (P9 finding 1). **Wording** (under 1) or **behaviour**: hide them there too (1–2) | under 1 to 2 | which |
| 1e | "Who runs the registry" (`templates/pages/about-who-runs.php`, lines 17–19) still shows placeholder text | under 1 | the owner's words |
| 1f | The old entry in `storage/logs/php-errors.log`, "Array to string conversion" in `partial-date-input.php:14`: find the cause and fix it, with a test | about 1 | none |

## 2. The owner's walk-through (4 to 6 points before it, then the notes' own jobs)

| Step | What | Est. |
|---|---|---|
| 2a | A session tries the by-role check's five untried cases (private custom-field rows in a public report; a plant with every photo private; the Family strip for a parent or offspring; an unlisted member on Home and in "Plants picked out"; `/growers` and a grower's page at phone width), fixes anything small, and writes a **walk-through sheet**: each page, its address, what to look at, and a "your notes" box | 4–6 |
| 2b | The owner walks the site with the sheet (no usage) | — |
| 2c | The notes become jobs, each with its own estimate (like today's 25 items) | 1–2 to sort, then per job |

**2a done 2026-12-10:** the sheet is `docs/WALKTHROUGH_SHEET.md`; the five cases behave as
decided (`agent-reports/2026-12-10-walkthrough-prep.md`). Next is 2b, the owner's walk.

**Suggested before the import:** what the owner changes on the pages is cheaper to settle
before 500 rows are in.

## 3. The import (about 34 to 47 points, 7 sessions, over at least two 5-hour windows)

From `IMPORT_PLAN.md` section 5, adjusted for the page plan and Jobs A and B: makeup, traits,
name parts and "Received as" / "Number received" are now built-in fields, so step 1 is
smaller, and step 0 must first bring the plan up to date.

**Step 0 done 2026-12-10** (documents only; D163; `agent-reports/2026-12-10-import-step-0.md`).
The revised plan, `IMPORT_PLAN.md` sections 5 and 6, now puts what is still to spend at
**about 36–49 points**: a new step 1, each trait's inheritance type (5–7), then the import
in steps 2–6 (31–42). The table below is the estimate from before step 0; the plan's own
table wins.

**Plan made final 2026-12-10 (step 0b; `agent-reports/2026-12-10-import-plan-final.md`):**
Phase 10 import: 38–51 points still to spend (steps 1–6 of `IMPORT_PLAN.md` section 6; import
32–43, trait inheritance 6–8). The owner approved section 4a the same day (D163).
**Step 2 (the mapping) done 2026-12-10** (about 5 points; `agent-reports/2026-12-10-import-step-2.md`);
still to spend 30–41 (steps 1, 3–6).
**Step 1 done 2026-12-10** (D164). **Step 3 (joined rows, the import ledger `0047`, `--real`
built and not used) done 2026-12-10** (D165; `agent-reports/2026-12-10-import-step-3.md`;
5-hour window 22% → 28%, shared with split 4d). **Still to spend: 15–21**
(steps 4 the rehearsal 6–8, 5 the owner's look 4–6, 6 the real run 5–7).
**Step 4 (the rehearsal) done 2026-12-10** (about 3 points, 5-hour window 29% → 32%;
`agent-reports/2026-12-10-import-step-4.md`): 503 rows, 498 plants, 0 refused, second run
skipped all; the rehearsal record written; the test site left on for the owner's look.
**Run again 2026-12-10 after D166 (name marks, job 8f):** 495 plants (names without
quotation marks join two more groups of rows), the rehearsal record rewritten, the test site
on with it; report `agent-reports/2026-12-10-name-marks-b-rehearsal.md`.
**Still to spend: 9–13** (step 5 4–6, only if the owner asks for changes; step 6 the real
run 5–7, always with the owner's own yes at the time).
**Step 6, the real run, done 2026-12-10 (D168); step 5 left out. The import is finished:
nothing left to spend on section 3.** About 2 points (5-hour window 46% → about 49%); the
`--real` command was run by the owner (Claude Code refused it for the session); 495 plants,
the rehearsal's counts; report `agent-reports/2026-12-10-import-real-run.md`. The three
choices left from the rehearsal (rows 339 and 427, the four bracket names, the Plants list
order) are small edits on the site if the owner wants them.

| # | Step | Est. |
|---|---|---|
| 0 | The owner's answers to the eleven questions of section 2 recorded as a decision; **the plan updated to what is built now** (many questions are simpler: the trait words and "Received as" exist) | 2–3 |
| 1 | The remaining custom fields and lists (questions 4, 6, 9), through the Field Builder's services | 1–3 (was 6–8) |
| 2 | The mapping: values into the built-in fields and the custom fields | 8–10 |
| 3 | Joined rows, every row, the report and the real-run switch | 8–10 |
| 4 | The rehearsal on a fresh test copy with all 503 rows; the owner looks | 6–8 |
| 5 | What the owner's look turns up (left out if nothing) | 4–6 |
| 6 | The real run, with the owner at hand for the 20-row check | 5–7 |

Answers that change the size are listed in `IMPORT_PLAN.md` section 5 (question 4 as C or 5 as
B add 15–20 points each). **Needs first:** the owner's answers to section 2.

## 4. Files over the 400-line aim (about 24 to 32 points, 3 or 4 sessions)

Refactoring only: no behaviour changes, the suite as the guard, each class split along lines
it already has (for example a reader and a writer, or one service per action group).
Fourteen files are over 400 lines now (the handoff listed eight):

| Session | Files (lines) | Est. |
|---|---|---|
| 4a | **Done 2026-12-10** (report `agent-reports/2026-12-10-split-4a.md`): `Core/App.php` (756 → 273), `Plants/PlantController.php` (588 → 220), `Photos/PhotoController.php` (434 → 277) | 8–10 |
| 4b | **Done 2026-12-10** (report `agent-reports/2026-12-10-split-4b.md`): `Photos/PhotoRepository.php` (661 → 184), `Photos/PhotoService.php` (602 → 305), `Photos/PhotoReader.php` (459 → 309) | 8–10 |
| 4c | **Done 2026-12-10** (report `agent-reports/2026-12-10-split-4c.md`): `Collections/GrowerCopyService.php` (572 → 267), `Crosses/GrowoutService.php` (520 → 392), `Crosses/DirectionalCrossService.php` (451 → 328), `Plants/PlantRepository.php` (454 → 350) | 6–8 |
| 4d | **Done 2026-12-10** (`docs/agent-reports/2026-12-10-split-4d.md`): `FieldValueService` 442 → 280 (+ `FieldValueConverter` 197), `ReportService` 438 → 322 (+ `ReportDetails` 143), `AccountService` 415 → 355 (+ `AccountPreferenceService` 88), `OptionListService` 428 → 197 (+ `OptionItemService` 272). Refactoring only | ~~2–4~~ about 5% of the 5-hour window, shared |

Best done **when no other job is changing the same files**: before the import, or after it.

## 5. Tidy-up and tools (each its own small job)

| # | What | Est. | Owner input |
|---|---|---|---|
| 5a | `tools\backup.php restore <name> --to=<folder>`: restore a backup to a folder, with tests. **Done 2026-12-10, about 3 points** (`agent-reports/2026-12-10-5a.md`) | 3–4 | yes |
| 5b | ~~Waiting accounts pile up and a declined address is kept forever~~ **Done 2026-12-13 (D186):** declined accounts cleared after 6 months, waiting ones after 60 days | 2–3 | answered |
| 5c | Make all line endings one way (LF, as the rule says), with a test that keeps them so. **Done 2026-12-10, under 1 point** (`agent-reports/2026-12-10-line-endings.md`) | 1–2 | yes |
| 5d | A database integrity check (orphaned photos, broken links between records), read-only, run as a tool | 4–6 | approved 2026-12-10 (D161); now 8d, done 2026-12-10 |
| 5e | Delete the restore-rehearsal folder and the paused scheduled task | no cost | the owner does it, or says yes |

## 6. Before a public launch (`HOSTING_CHECKLIST.md` section 3)

None of this is needed while the site stays on this PC.

| # | What | Est. | Owner input |
|---|---|---|---|
| 6a | The owner reads `HOSTING_CHECKLIST.md` and answers its section 3 | no usage | decisions |
| 6b | **Done 2026-12-13 (D179), off unless switched on.** `http` to `https` redirect in the site itself (else at the host) | 1–2 | which |
| 6c | **Done 2026-12-13 (D179).** A start-up check of `proxy.trusted_addresses` | 1–2 | yes |
| 6d | Email of any kind (address check, notices, reset links): a mail setting, a sender class, templates, tests. The texts are agreed (`EMAIL_TEXTS.md`, D186) | 10–15 | when, and a mail service |
| 6e | Off-site backups: depends on the host chosen | 2–5 | the host |
| 6f | Privacy page (**done 2026-12-13, D186**, with closing an account), how to reach an Admin (**done, D187**: a setting), a problem-report form, a second Admin | 1–2 | the second Admin |

## 7. Decisions to confirm (no building; the owner reads)

The older "as built" decisions (D123 two points, D125–D127, D136–D140, D142–D148, D150,
D151, D153–D158), the three notes from the by-role check, and `REVIEW_QUEUE_PLAN.md`
section 9. A session can lay them out one by one, as today's 25 items: **2–4 points** of
the supervisor's time, best in one sitting.

**Done 2026-12-10:** answered and recorded as D161; what is to be built is section 8.

---

## 8. From the confirmed decisions (D161, 2026-12-10)

The owner said what to build; each job still needs its own start. Numbers in brackets are
D161's.

| # | What | Est. |
|---|---|---|
| 8a | **Done 2026-12-10** (`agent-reports/2026-12-10-8a.md`; no migration, 1098 tests pass). **Small batch, one session:** photo-view day at midnight Pacific (1); never remove the newest backup that passed its check (2); "My Growers page" link on My account (3); a Growout's losses earliest first (5); an ended holding's note for members only (7); an ended holding's reports and photos left out of the grower's counts (8); a removal reason for members only (9); an upload with appended content refused (10); a new form token at sign-in (11). Each with a test | 5–7 |
| 8b | **Done 2026-12-10** (`agent-reports/2026-12-10-8b.md`; no migration, 1104 tests pass). A public photo's page gets a link preview with that photo and may be indexed (4); Admin > Users paging, about 50 a page, with a search (6) | 2–4 |
| 8c | **Done 2026-12-10** (migration `0044`; `agent-reports/2026-12-10-jobs-8c-8d.md`). Database guards on the stage columns: triggers in one migration, a test that compares their list with `Stage::cases()` (12) | 2–3 |
| 8d | **Done 2026-12-10** (same report; the real database: nothing found). `tools/check-integrity.php`, read-only on the real database, report only (13; this is item 5d, now approved) | 4–6 |
| 8e | **Plan approved 2026-12-10 (D162, "Yes to all"); build step 1 (table and rules, migration `0045`) done 2026-12-10** (`agent-reports/2026-12-10-8e-build-1.md`); **step 2 (the pages) done 2026-12-10** (`agent-reports/2026-12-10-8e-build-2.md`, about 7 points of the 5-hour window on Max); **step 3 (making the change through the edit forms) done 2026-12-10** (`agent-reports/2026-12-10-8e-build-3.md`, about 6 points of the 5-hour window on Max, shared with another session): **8e complete**. Plan: `SUGGEST_CORRECTION_PLAN.md`. "Suggest a correction" (14): the build is three sessions (table and rules 2–3, pages 3–4, making the change through the edit forms 2–3), 7–10 points under the recommended answers, about 6–8 with the simpler choices of its questions 6 and 9 | plan 2–3 (done); build 7–10 |
| 8f | **Name marks (D166), approved 2026-12-10 as a batch of three jobs ('Yes, run it'). Done 2026-12-10.** Plan `NAME_MARKS_PLAN.md` (`agent-reports/2026-12-10-name-marks-plan.md`); build A, the rule and the site, migration `0048` (`agent-reports/2026-12-10-name-marks-build-a.md`, about 3 points); build B, the import, the seed and the documents, with the rehearsal again (`agent-reports/2026-12-10-name-marks-b-rehearsal.md`): 495 plants, the test site on for the owner's look. D167 | plan 2–3 (done); build 7–10 and rehearsal 3–4 (done, used about 3 + about 3) |

**Later, at the owner's word:** item 5b (waiting and declined accounts), when approval of
accounts is switched on.

**Section 8 together: about 34 to 50 points** (8a–8d 13–20, done; 8e 9–13, done; 8f 12–17, the plan done).

---

## Totals and a suggested order

| Order | Job | Est. |
|---|---|---|
| 1 | Small fixes (section 1) | 3–5 |
| 2 | Decisions to confirm (section 7) | 2–4 |
| 3 | Walk-through prep (2a), then the owner's walk | 4–6 |
| 4 | Files over 400 lines (4a–4c) | 22–28 |
| 5 | The import (section 3) | 34–47 |
| 6 | Tidy-up and tools (section 5), as wanted | 10–15 |
| 7 | Launch items (section 6), when a host is chosen | 16–28 |
| — | From the confirmed decisions (section 8), when the owner starts each; 8d replaces 5d in order 6 | 21–32 |

**Everything: about 91 to 133 points** before section 8, some 12 to 18% of the weekly limit, over five to
eight 5-hour windows; with section 8 (5d counted once), about 108 to 159. Orders 1 to 3 fit in one window.
