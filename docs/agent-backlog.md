# Agent backlog

Jobs a helper agent can do without decisions from the owner. None of them touch the real
database (`storage/database/registry.sqlite`), `config/config.local.php` (except through
`tools/test-env.php`), the owner's account, or anything outside this project, and none publish
anything. Rules: `C:\Users\mahlo\.claude\model-routing\REFERENCE.md`, section 7f. A job runs
only when the owner approves it, inside a step or a spare-capacity run with an approved cap.

Each job: agent and model, size estimate, the brief, and how to tell it is done. Agents write
their findings to `docs/agent-reports/<date>-<job>.md`, so the supervisor reads files instead
of carrying everything in the conversation. Finished jobs move to "Done" with the date and
measured usage.

---

## Plan for 2026-12-05 to the weekly reset (Mon 2026-12-07, 10 PM local)

Approved by the owner on 2026-12-05. Measured so far: about 1% of the weekly limit for every
6–7% of the 5-hour limit, so one full 5-hour window is about 15% of the weekly limit. Weekly
use was 27% when this plan was made.

**Start each night run in a NEW session.** The 2026-12-05 build session became very long and
every turn re-read all of it. A fresh session starting from this file, the project CLAUDE.md
and memory supervises far more cheaply.

| When | What | Who | Weekly (rough) |
|---|---|---|---|
| Sat 5:50 PM, watched (about 1 h) | Prep 1–3 below, then start Batch A | Supervisor | 27 → ~31% |
| Sat night, unattended | Batch A | Agents | ~31 → ~45% |
| Sun daytime | Read Batch A reports, fix findings, plan Phase 5 (plant records) incl. Copilot's questions | Owner + supervisor | ~45 → ~52% |
| Sun night, unattended (1–2 windows) | Batch B | Agents | ~52 → ~70% |
| Mon daytime | Review Batch B, log results, draft the first "when to delegate" rule (REFERENCE 7f) | Owner + supervisor | ~70 → ~77% |
| Mon 5–10 PM, optional | Batch C | Agents | → ~90% at most |

Each unattended window cannot use more than one 5-hour window (about 15% weekly): auto-continue
is off, so a run stops at the limit. That is each night's built-in cap.

### Rules for unattended runs
- The owner approves each batch and its cap before leaving it; nothing is added mid-run.
- Before leaving, run one short trial of each kind of action (browser on localhost, test sign-in,
  `tools/test-env.php`), so no permission prompt stalls the run overnight.
- `/usage` before and after each batch; per-job token counts from agent completion notices.
  Log both in `C:\Users\mahlo\.claude\model-routing\usage-log.md` with the kind of job.
- `tools/test-env.php off` at the end, even if a job failed.
- Browser jobs run one at a time (they share one browser). Non-browser jobs may run together
  when they do not edit the same files.

---

## Prep (Saturday 5:50 PM, supervisor, watched)

### Prep 1. Test environment tool
- Who: supervisor (new pattern, stays in the main session).
- Build `tools/test-env.php on|off|status`:
  - `on`: copy the real database with `VACUUM INTO` to `storage/database/test-copy.sqlite`,
    point the site at it (a clearly marked override that `off` removes), and create test
    accounts in the copy only: Admin, Moderator, Grower A, Grower B, and a blocked Grower.
    Passwords are random and saved to `storage/test-accounts.txt` (never web-served).
  - `off`: remove the override, delete the copy and the accounts file.
  - `status`: say which database the site is using.
- Done when: on/off/status work, the site shows the copy while on, the real database is
  unchanged afterwards, and tests pass.

### Prep 2. Phase 4 step 4 and growout fixes
- Who: supervisor.
- `/crosses` overview with search (by ID such as DC-4/SC-4/GO-4, and by parent name) and
  breadcrumbs.
- Growout fixes: block changing the sown date to after an existing loss; block clearing
  "germinated" while losses exist; Moderators and Admins can strike out a wrong loss entry
  (it stays visible and logged, but no longer counts).
- Done when: tests pass, browser check on the test copy, docs and backup updated.

### Prep 3. Trial run of each unattended action, then start Batch A.

---

## Batch A: Saturday night (quality checks and model comparison)

**Approved by the owner 2026-12-05, about 6:20 PM. Cap: these six jobs only; stop at 90% of the
5-hour limit.** Baseline before the run: 17% of 5h, 31% weekly. Estimate: 28–44% of 5h, 5–7% weekly.
`Explore`, `test-runner` and `deep-reviewer` have no Write tool: the supervisor writes their reports
from the text they return (a `test-runner` may also write with PowerShell).

A1–A3 can run together (A1 and A3 only read; A2 only adds test files). A4 runs after them,
one role at a time.

### A1. Docs-against-code check
- Agent: `Explore` (Haiku 5.5). Estimate: 1–3% of 5h.
- Brief: compare `docs/DATA_MODEL.md` with `database/migrations/*.sql`; compare routes in
  controller docblocks, `docs/CHANGELOG.md` and `docs/ARCHITECTURE.md` with `config/routes.php`;
  compare `docs/agent-backlog.md` file paths with what exists. List every mismatch with
  file:line. No edits.
- Done when: `docs/agent-reports/<date>-A1-docs-check.md` lists mismatches (or "none").

### A2. Tests for the cross controllers
- Agent: `fixer` (Sonnet 5.5). Estimate: 5–8% of 5h.
- Brief: add tests that send requests through `Core\App::handle()` with an in-memory database
  for `DirectionalCrossController`, `SeedCrossController` and `GrowoutController`: pages answer
  200/404/403/422 as expected, signed-out visitors are sent to sign-in, non-standard codes
  (`dc-1`) redirect, a grower cannot edit another grower's record, a Moderator can. If `App`
  cannot take an in-memory database and a signed-in user without a code change, stop and
  report what change is needed instead of making it. Only add files under `tests/`.
- Done when: `tests/run.php` passes with the new tests, `php -l` is clean, and a short report
  is in `docs/agent-reports/<date>-A2-controller-tests.md`.

### A3. Review of Phase 4
- Agent: `deep-reviewer` (Opus 5.5). Estimate: 5–8% of 5h.
- Brief: review `src/Crosses/`, `templates/crosses/`, `src/Core/RecordCode.php`, the
  PartialDate form helpers, migrations 0007–0010 and `tests/Crosses/` against
  `docs/ARCHITECTURE.md` and `docs/DECISIONS.md`. Look for: wrong permission checks, missing
  escaping or CSRF fields, rules that can be bypassed (duplicate crosses, loss totals, dates),
  change-log gaps, code a human would find hard to follow. No edits.
- Done when: `docs/agent-reports/<date>-A3-phase4-review.md` lists findings ranked by
  severity with file:line.

### A4. Browser role tests on the test copy (one model per role)
- Needs `tools/test-env.php on`; accounts from `storage/test-accounts.txt`. Sign in only with
  those test accounts, only on `http://localhost/Sarr_Select_Reg/`.
- A4a Visitor, signed out — `test-runner` (Haiku 5.5), estimate 2–4%: browse every crosses
  page; every form and edit page must send to sign-in; no edit links shown.
- A4b Grower — `fixer` (Sonnet 5.5), estimate 5–8%: as Grower A, record a full chain (cross →
  seed cross → growout → losses), including every validation error message; as Grower B, try
  to edit Grower A's records (must be refused).
- A4c Moderator — `deep-reviewer` (Opus 5.5, browser only, no edits), estimate 5–8%: edit
  others' records, link and unlink reciprocals by hand, check that every change appears in the
  change log (read it from the test copy).
- Done when: each writes `docs/agent-reports/<date>-A4x-<role>.md` with pass/fail per check
  and a screenshot path for each failure. The supervisor runs `tools/test-env.php off`.

---

## Batch B: Sunday night (volume and stress)

**Status 2026-12-05, 7:40 PM: proposed, NOT approved yet.** Batch A findings are fixed (review
fix steps 1–3; see CHANGELOG). Changes after Batch A:
- B3 is split into three smaller browser jobs (B3a–c), because Batch A's browser agents hit
  their turn limits (fixer 30 turns, deep-reviewer 25). Each browser job: report first, at
  most ~20 checks, write findings as it goes.
- B5 is new: the docs fixes A1 found ("Set 5").
- Run order: B1 first (others need its data), then B2, B3a, B3b, B3c one at a time (shared
  browser), with B4a, B4b and B5 alongside (no browser, no shared files).
- Total estimate: 27–44% of one 5-hour window, about 4–7% of the weekly limit.

### B1. Test data generator
- Agent: `fixer` (Sonnet 5.5). Estimate: 8–12% of 5h.
- Brief: write `tools/seed-test-data.php` that refuses to run unless `tools/test-env.php
  status` says the test copy is in use, then fills it through the services (not raw SQL) with
  realistic volume: 10 users, 200 crosses (some reciprocal pairs), 600 seed crosses, 1,500
  growouts, 3,000 losses, with partial and approximate dates. Generic species names only.
- Done when: it runs in under a few minutes, refuses on the real database, and is documented
  at the top of the file.

### B2. Page timing with large data
- Agent: `test-runner` (Haiku 5.5). Estimate: 2–4%.
- Brief: time every crosses page and the search on the B1 data; list pages over 300 ms and
  any query lacking an index. No edits.
- Done when: `docs/agent-reports/<date>-B2-timing.md`.

### B3. Multi-user browser test with search (three jobs, one at a time)
- Agent: `fixer` (Sonnet 5.5) for each. Estimate: 8–12% for all three.
- B3a Visitor and Grower B: what each can see; edit and link buttons hidden where they
  should be; Grower B cannot edit Grower A's records (try the edit addresses directly).
- B3b Grower A and Moderator: edit own records, the new rules (D14 sow vs harvest, loss cap,
  "No changes to save."), reciprocal link and unlink by hand, and that a hand link survives
  a parent-name edit (D16); strike out a loss.
- B3c Search and time zones: `/crosses` search on the large data (IDs, names, "x" forms);
  set a time zone on My account and check dates change (D13).
- No code edits. Done when: `docs/agent-reports/<date>-B3a…`, `…B3b…`, `…B3c…md`, pass/fail
  per check.

### B4. Review comparison on other areas
- B4a Phases 2–3 (`src/Users/`, `src/Fields/`, their templates) — `fixer` (Sonnet 5.5) with a
  read-only brief, estimate 5–8%.
- B4b `src/Core/` — `Explore` (Haiku 5.5), estimate 2–4%.
- Same instructions as A3, so the three models' reviews can be compared on similar work
  without repeating an area.
- Done when: `docs/agent-reports/<date>-B4a-…md` and `…B4b-…md`.

### B5. Docs fixes from A1 ("Set 5")
- Agent: `fixer` (Sonnet 5.5). Estimate: 2–4%. Edits docs and docblocks only, no code logic.
- Brief: work through `docs/agent-reports/2026-12-05-A1-docs-check.md`; check each finding
  against the code first (some are already fixed, e.g. the `{loss_id}` docblock). Main items:
  mark `deleted_at` / `merged_into_id` as planned; add a constraints note to DATA_MODEL;
  say the struck_* columns are set together in code; fix the Migrator docblock example;
  document the routes A1 listed (reciprocal unlink, option-list POSTs, field move, account,
  admin users, pages) in each controller's docblock; full path for `dependent-select.js`;
  mark `src/Plants/`, `src/Photos/` as planned; full path for `REBUILD_PLAN.md`; name the
  full path of `usage-log.md` in this file.
- Done when: the suite still passes and `docs/agent-reports/<date>-B5-docs-fixes.md` lists
  each finding as fixed or already fine.

---

## Schedule: Sun 2026-12-06 to Mon 2026-12-07 (approved by the owner 2026-12-05)

Start point: 41% weekly, the weekly limit resets **Mon 2026-12-07 10 PM Pacific**. A fully used
5-hour window costs about 12–13% of the week, so the 59% left covers about 4½ windows: spend
more on Sunday, less on Monday, end near 95%. Figures are estimates; if `/usage` runs ahead,
shorten Monday afternoon first. Each window is 2–3 steps with a `/usage` stop after each.

| Window | Owner there | Work | Weekly % (est.) |
|---|---|---|---|
| Sun 9 AM – 2 PM | yes | Open fixes: B4a M2–M5, rest of B4b (M2b, M3, M5, lows), `/crosses` paging. Then the Phase 5 plan (Individual Plant records, SARR- IDs) for approval. | 41 → ~51 |
| Sun 2 – 7 PM | yes | Phase 5 step 1: plant record build (new pattern, supervisor). | → ~62 |
| Sun 7 PM – midnight | approve by 9 PM | Night agent batch: review of the day's code, browser tests of the plant pages, controller tests; stop at the cap the owner sets (e.g. 90% of 5h). | → ~71 |
| Mon 7 AM – noon | yes | Read night reports, fix findings, Phase 5 step 2 (Candidate stage). | → ~81 |
| Mon noon – 5 PM | yes | Phase 5 step 3, or a smaller step if usage runs ahead. | → ~89 |
| Mon 5 – 10 PM | 5 PM, 9 PM | Light work (docs, backlog, small fix). At 9 PM decide on a night batch; anything after 10 PM counts against the new week. | → ~93–95 |

Notes:
- The night batch only runs while the app is open and the PC awake (offer keep-awake).
  An agent that needs a decision stops and waits for the morning.
- Phase 5 step 1 needs its plan approved in the first window; if not, fill the slot with
  fixes and tests.
- Delegation follows REFERENCE.md 7f (agent briefs: turn budget, one script per form,
  "stop, never work around", fixed report format).
- Gaps between windows push later windows back; the weekly cap is what matters.

## Batch C: Monday evening (optional)

Now part of the schedule above (Mon 5 – 10 PM window).

---

## Evening of Mon 2026-12-07: use the rest of the week (APPROVED by the owner, D133)

Written 2026-12-07 about 18:50 UTC (10:50 AM Pacific) at the owner's request: "review the plan
for us to use up the remaining weekly amount after 3pm today ... before it resets at 10pm".
**Approved by the owner 2026-12-07, about 18:55 UTC** (D133–D135): the plan as written, to
start at 3 PM Pacific; the sessions read usage themselves and carry on between jobs under
the stopping rules below, and **ask the owner for `/usage` if the tool does not return usable
figures**; the two D98 answers are yes (D134); question 5.1 is approved (D135). **Job 6 is
the exception: the owner was asked yes or no without a recommendation, so ask again before
starting it.** **Answered later the same day in the supervisor session: yes (D136).**

**The budget.** Weekly use is **88%** (reset 10 PM Pacific = 06:00 UTC Tuesday), so 12 points
are left. Today one weekly point bought 6 to 8 points of a 5-hour window (the batch of four:
20 window points for 3 weekly), so 12 weekly points are **about 75 to 90 window points of
work**. The present 5-hour window ends 12:50 PM Pacific. A new one starts with the first
message after that: started at 3 PM it runs to 8 PM, and the one after it covers 8 to 10 PM,
so the 5-hour limit does not get in the way.

**Usage can now be read by the session itself.** The desktop app has a tool,
`mcp__ccd_session_mgmt__get_usage`, that returns the 5-hour and weekly figures (tried
2026-12-07 18:46 UTC: 60% and 88%, the same as the owner's `/usage`). So the evening can run
without the owner sending `/usage` after every job, which the owner approved (D133). The global `CLAUDE.md` now says so.

**How to run it.** One fresh session for each job, started by the supervisor session, each
reading `docs/handoff.md` first (the session that wrote this plan is nearly full and should
not do the work). Estimates below are in points of a 5-hour window and are **already
doubled**, as today's real costs were twice the plan's; each also carries about 3 points for
starting a session. Standing rules as always: backup before and after, the suite, docs,
handoff, a row in `usage-log.md`, the real database only through `tools\migrate.php`, the
test site (`beside`, `serve`, `off`) for anything looked at in a browser.

| # | Job | Needs from the owner | Est. |
|---|---|---|---|
| 1 | **Look at today's work in the browser**, desktop and phone width: the plant page, Growout page, My collection (D128), the cross pages (D129), the Family strip (D130); the ICPS page at phone width; and fix the three small layout points left from the Phase 6 review (clones table at phone width, space under date help and radio groups, the full-width "Strike out" button) | nothing | 9–13. **Done** 00:15 UTC: 5 → 13 of the window, 90 → 91 weekly; six questions in `handoff.md` |
| 2 | **Self-pollinated crosses (D98)**: an `is_self` flag, "× Self" shown everywhere, the duplicate guard; one migration | two answers (recommended: yes to both): each plant record of the same name gets its own self; ticking "Self" removes a reciprocal link, with a log entry | 16–22. **Done** 00:28 UTC: 16 → 24 of the window, 91 → 92 weekly; migration `0030` applied; nine "as built" points in D137 |
| 3 | **Photo views counted once per visitor per photo per day**, bots skipped (item 5.1); one migration | approve question 5.1 as a new decision | 9–13. **Done** 00:37 UTC: 26 → 30 of the window, 93 → 93 weekly; migration `0031` applied; seven "as built" points in D138 |
| 4 | **Hosting safety, three small ones**: proof that test accounts and dev tools cannot run with debug off (4.3); refuse to start in production with a weak secret or debug on (4.4, adds an `app.environment` setting); a size cap for `php-errors.log` (4.7) | nothing | 8–12. **Done** 00:46 UTC: 32 → 37 of the window, 93 → 94 weekly; no migration; seven "as built" points in D139 |
| 5 | **Split the two long photo and report services**: listing methods of `PhotoService` (about 980 lines) and `ReportService` (about 555) into reader classes, as `StageRequestReader` was; no behaviour change, the suite is the safety net | nothing | 9–13. **Done** 00:57 UTC: 39 → 45 of the window, 94 → 95 weekly; `PhotoService` 961 → 602 lines (`PhotoReader` 417), `ReportService` 553 → 438 (`ReportReader` 164); 631 tests, no assertion changed |
| 6 | **Plants listed as "offspring" through their cross**: the Family strip and "Used as a parent" miss a plant whose cross has the parent linked (seen 2026-12-07) | **answered 2026-12-07: yes (D136)**, list them, with "Show more" as for the other sections | 5–8. **Done** 01:58 UTC: 47 → 51 of the window, 95 → 96 weekly; no migration; 638 tests (7 new); six "as built" points in D136 |
| 7 | **Trusted proxy setting** for `X-Forwarded-For` / `-Proto`, off by default, with tests (4.2) | nothing | 6–9. **Done** 02:06 UTC: 53 → 56 of the window, 96 → 97 weekly; no migration; 662 tests (24 new); nine "as built" points in D140 |
| 8 | (**Done 2026-12-07; a draft for the owner to review.**) **`docs/HOSTING_CHECKLIST.md`** drafted (4.8, 4.5): host requirements and the pre-launch list; a document only | nothing | 6–9 |

Jobs 1 to 5 come to about 51–73 points; with 6 to 8 the list is 68–99, a little more than
the budget on purpose, so the evening does not run out of approved work.

**Order and stopping rules (approved).**
- Order: 1, 2, 3, 4, 5, then 6, 7, 8 as room allows. Jobs 2 and 3 first among the big ones
  because they change the database and should not be the ones cut short.
- Before each job the session reads the usage itself. **No job with a migration starts
  above 93% weekly or after 9 PM Pacific.** Above 95% only jobs 7 and 8 or tests and docs
  start. Nothing starts above 98%.
- A job that would be cut off by the limit leaves the site working: migrations are applied
  only after the suite passes, and each job's "before" backup is there to go back to.
- Whatever is unfinished at 10 PM is written in `docs/handoff.md` and continues in the new week.

**Not proposed for tonight** (each needs a plan or answers first): the database group of
message 2 (questions 2.1, 2.2, triggers), remove and merge for crosses (5.4, needs its own
plan), new-member safeguards (5.5, question 5.3), "suggest a correction" (5.6), password
recovery (4.1), off-site backups (4.6, Phase 8).

---

## Phase 8: admin and audit (BUILT 2026-12-08; approved by the owner as D141)

The plan, its steps, estimates and rules are in `docs/PHASE8_PLAN.md`. Seven sessions in
order (steps 1, 2, 3, 4, 5a, 5b, 6), each fresh, started by the supervisor session with
Remote Control on. The supervisor reads usage between steps and stops to ask the owner if a
step passed twice its estimate, if the 5-hour window is past 75%, or if the phase has used
more than 8 points of the week.

---

## Planned 2026-12-07: the seven Copilot review messages

Planned, nothing built: `docs/REVIEW_QUEUE_PLAN.md` (session rules, database design, test
quality, hosting readiness, deep dive, Phase 7 steps 3–4, speed), each item with a
recommendation and an estimate, a proposed order (section 8) and every question for the owner
in one place (section 9). The owner's decisions from message 6 are D99–D103. Where to pick
up: `docs/handoff.md`. **Phase 7 step 3 waits for the owner's answers to questions 6.1–6.12.**

## To plan next: self-pollinated crosses (D98)

Recorded 2026-12-07, not built. Proposed to the owner in chat: an `is_self` flag on
`directional_crosses` with the pollen columns mirroring the pod (a CHECK keeps them equal), the
duplicate guard comparing the flag as well as the keys, one `pollenLabel()` for "× Self"
everywhere. Est. 8–11% of a 5-hour window in a fresh session, one migration. The backup of
2026-12-07 holds one cross and no "A × A", so there is nothing to ask the owner about.
Open questions put to the owner: selfs of two different plant records with the same name;
what ticking "Self" does to an existing reciprocal link.

## Done

- 2026-12-07, **the three missing photo tests** (job 4, the last of the night): hidden holder's name (D40), the 24-photo limit of a cross page, photos of private or struck reports in the galleries; tests only, 527 tests, no code found wrong; backups `2026-12-07_photo-tests-before` and `-done`; usage not read (est. 3–4).
- 2026-12-07, **the rest of L9** (job 5 of the night, approved by the owner: "Yes, after job
  4", then "proceed" while job 4 had not started; it was done before job 4, in the session
  that did job 3): new `Core\Text` (`oneLine()`, `manyLines()`) used in the 15 places that
  wrote the cleaning out; `Core\Controller::plantFrom()` in place of five copies. No
  behaviour changed; 524 tests, the same count, no test file changed. Backups
  `2026-12-07_l9-rest-before` and `-done`. Usage 87 → 92 of the window at 05:06 UTC (est.
  2–4; over by 1), 79 → 80 weekly, $1.43. L9 is
  closed. Job 4 (the three missing photo tests) is still to do.
- 2026-12-07, **two long service classes split** (review L9, part; job 3 of the four approved
  for the night): `StageRequestService` 449 → 318 lines with the new `StageRequestReader`
  (194), `decide()` 45 lines; `PlantService` 465 → 355 with the new `PlantInput` (156). No
  behaviour changed; 524 tests, the same count. Backups `2026-12-07_split-services-before`
  and `-done`. Usage 82 → 87 of the window at 04:59 UTC (est. 4–6; within), 78 → 79 weekly,
  $1.70. The owner then lifted the night's cap: "you may use up all of the 5 hour limit now".
  Still open from L9: the text cleaners written out five times, the four copies of
  `plantFrom()`. Job 4 follows: the three missing photo tests. After it, approved by the
  owner ("Yes, after job 4"): the rest of L9 as job 5, est. 2–4 points, in its own session.
- 2026-12-07 ~04:53 UTC, **direct tests for the stage rules** (review L7; job 2 of the four
  approved for the night): 18 tests (524), 17 of them in the new
  `tests/Stages/StageRequestRulesTest.php`, for the `StageRules` methods,
  `ApprovalRule::fromSettings()`, and that the site reads `review.registered_cultivar`.
  Tests only; none showed the code to be wrong. No agents, about 30 tool calls. Backups
  `2026-12-07_stagerules-tests-before` and `-done`. Usage 76 → 82 of the window at 04:53 UTC (est. 2–3;
  over by 3), 78 weekly unchanged, $1.56.
  Jobs 3 and 4 follow: the split of the two long files, the three missing photo tests.
- 2026-12-07 ~04:47 UTC, **the three fixes after the review of Phase 7** (job 1 of the four
  the owner approved for the night, under the cap of 95% of the 5-hour window): D122 ("what
  has changed" only after the latest decided request was a decline), D123 (a Moderator made
  a Grower or blocked: their ICPS suggestion is closed and their first approval lapses),
  D124 (strict session mode). 5 tests (506). No agents, about 30 tool calls. Backups
  `2026-12-07_p7-fixes-before` and `-done`. Usage 70 → 76 of the window at 04:47 UTC (est. 3–4; over by 2, and job 2 had already
  started), 77 → 78 weekly, $1.91. Jobs
  2–4 follow, one session each: direct `StageRules` tests, the split of the two long files,
  the three missing photo tests.
- 2026-12-07 ~04:38 UTC, **review after Phase 7 step 4 done and fixed**: one `deep-reviewer`
  agent (read only, 207K tokens, 39 tool calls) and role-by-role tests on the test copy (on
  for about ten minutes, off again). 0 high, 2 medium, 9 low; six things fixed, 7 tests (501).
  Report: `docs/agent-reports/2026-12-07-P7-review.md`. Backups
  `2026-12-07_phase7-review-before` and `-done`. Usage 47 → 70 of the window (est. 12–16; **7 over**,
  spent on the built-in browser's two sign-ins), 74 → 77 weekly, $7.75. Left open:
  - For the owner (report section 4): "what has changed" after an old decline when a later
    request was approved; a demoted Moderator's open suggestion; one read of the real
    database to check `plant_stage_history.request_id`; `session.use_strict_mode`.
  - Jobs, not approved: `StageRequestService` (447 lines) and `PlantService` (465) split as
    the report's L9 describes, est. 4–6%; a table-style test for each `StageRules` method
    and one that `App` reads `review.registered_cultivar` (L7), est. 2–3%.
  - Not seen: the ICPS page at phone width.
  - The app's built-in browser kept two sign-ins for the site at once during the tests;
    the site was shown not to be the cause. Role tests are more reliable with one cookie
    jar per role from the command line (see the report, section 2).
- 2026-12-07 ~04:20 UTC, **Phase 7 step 4b: the ICPS designation** (D100–D103, D112, D115):
  migration `0029` applied (tried on a copy first), `Plants\IcpsService` and
  `IcpsController`, the suggestion as a request of kind `icps`
  (`Stages\IcpsSuggestionService`), the "ICPS" label, search by the registered name,
  19 tests (494). **Step 4, and with it the building of Phase 7, is complete.** Backups
  `2026-12-07_phase7-4b-before` and `-done`. Open: the fourteen choices and four uncovered
  points in `PHASE7_PLAN.md`, "Step 4b as built", and the eleven of 4a; not looked at in a
  browser signed in. Usage 38 → 47 of the window, 73 → 74 weekly, $3.27.
  **Next: the review after step 4**, after `/usage` and the owner's yes.
- 2026-12-07 ~04:10 UTC, **Phase 7 step 4a: requests for Registered Cultivar** (D86, D99,
  D104, D110): migration `0028` applied, `Stages\ApprovalRule` and the setting
  `review.registered_cultivar`, first and second approval, taking a first approval back,
  17 tests (475). Step 4 was split because its estimate as one piece (20–28%) was over the
  25% gate. Backups `2026-12-07_phase7-4a-before` and `-done`. Open: the eleven choices and
  three uncovered points in `PHASE7_PLAN.md`, "Step 4a as built"; not looked at in a browser
  signed in. Usage 32 → 38 of the window, 72 → 73 weekly, $2.52.
  **Next: Phase 7 step 4b** (the ICPS designation, the Moderator's suggestion, search and
  filter; est. 8–12%), after `/usage` and the owner's yes.
- 2026-12-07 ~04:00 UTC, **Phase 7 step 3b: deciding a request, the review queue, My
  requests** (D83, D93, D94, D106, D107, D109, D113, D117, D118). A session started by the
  supervisor session, no agents. Migration 0027 applied. 458 tests (23 new). Backups
  `2026-12-07_phase7-3b-before` and `-done`. Step 3a (same day) is in `CHANGELOG.md`. Open:
  the eleven choices are confirmed (D119); the "Not covered" points in `PHASE7_PLAN.md`,
  "Step 3b as built"; not looked at in a browser signed in. Usage 16 → 29 of the window,
  70 → 71 weekly, $4.55. **Next: Phase 7 step 4**, after `/usage` and the owner's yes.
- 2026-12-07 ~01:05 UTC, **Phase 7 step 2 finished: the evidence summary** (D84, D85), under
  the owner's cap of 90% of the 5-hour window ("proceed up to 90%"); D96 recorded (earlier
  "as built" choices stand). Supervisor, no agents, no migration. 422 tests. Backup
  `2026-12-07_phase7-step2-done`. Open:
  - Done since: the four evidence choices confirmed (D97); the photo vote button's
    double-click fix (see CHANGELOG).
  - **Not looked at in a browser signed in or at phone width:** the stage form, the vote
    button, the Evidence card (ask before switching the test copy on).
  - **Next: Phase 7 step 3** (requests for Cultivar, the review queue, My requests), est.
    10–14% of a 5-hour window: for after the 03:20 UTC reset, with `/usage` and the owner's yes.
  - For the last 10% of this window, if unused near the reset: the three missing photo tests
    (est. 2–3%).
- 2026-12-07 ~00:55 UTC, **Phase 7 step 2, first half: votes of interest in a plant** (D88),
  under the owner's cap of 90% of the 5-hour window. Supervisor, no agents. Migration 0025
  applied. 418 tests. Backups `2026-12-07_phase7-step2a-before`, `…-done`. Open:
  - **Next: the second half of step 2, the evidence summary** on the plant page (D84, D85:
    collections, growing zones, public grow reports and their growers, public photos, votes,
    first year; the three guideline numbers in the settings file). Est. 4–6% of a 5-hour
    window. Needs `/usage` and the owner's yes.
  - Not looked at in a browser signed in: the vote button and the stage form of step 1.
  - The photo vote button can be given the same double-click-proof form (`vote=1` / `vote=0`).
- 2026-12-07 ~00:40 UTC, **Phase 7 step 1 built** (Select by hand, `Stages\StageRules`, the
  backup line on the plant page), after the owner's "Yes to all, proceed" (D79–D95).
  Supervisor, no agents, no migration. 412 tests. Backups `2026-12-07_phase7-step1-before`,
  `…-done`. Open from it:
  - **The owner's yes or changes** on the five "as built" choices (`PHASE7_PLAN.md`, "Step 1
    as built"); the first two limit what D80 gives a Moderator.
  - **Not looked at in a browser signed in:** the new stage form on the plant page (ask
    before switching the test copy on).
  - **Next: Phase 7 step 2** (votes of interest in a plant, the evidence summary), est. 7–10%
    of a 5-hour window, after `/usage` and the owner's yes.

- 2026-12-07 ~00:25 UTC, **Phase 7 plan written** (stage progression and community review):
  `docs/PHASE7_PLAN.md`, proposed, 16 questions for the owner (Q1–Q16). Supervisor in a new
  session, no agents, no code. Backups `2026-12-07_phase7-plan-before`, `…-done`.
  - The owner asked for the plan and for it to be built ("Yes write the plan and enact it").
    **Next: the owner's answers to Q1–Q16, recorded in `DECISIONS.md` from D79, and `/usage`;
    then Phase 7 step 1 (Select by hand, `Stages\StageRules`), est. 6–9% of a 5-hour window.**
  - Still open from Phase 6 (below): three photo tests, the double-clicked vote button, the
    galleries not seen in a browser with real photos. The plan folds them into the review
    after step 4 unless the owner wants them sooner.

- 2026-12-07 ~00:15 UTC, **review of Phase 6 step 4 done and fixed**: one `deep-reviewer`
  agent (read only) and the supervisor's signed-in browser tests on the test copy (on for
  about four minutes, off again). Seven findings fixed, 404 tests. Left open:
  - Done since (D78): the watermark name is stored with the photo (migration 0024).
  - Done since (2026-12-07): the double-clicked "Vote" button; the form now says give or take back.
  - Tests still missing: a hidden holder's name (D40) on the photo page and cross gallery;
    the 24-photo limit of a cross page; photos of private or struck reports in the galleries.
  - Not seen in a browser with real content: the cross, Seed Cross and Growout galleries and
    the Family strip (the test copy had no photos there); they rest on the tests.

- 2026-12-07 ~00:30 UTC, **Phase 6 step 4 built** (framing, votes, views, order, main photo
  and pinning, family gallery), supervisor in the review session, no agents. Migrations 0022
  and 0023 applied to the real database; the ten real thumbnails rebuilt as squares. 404 tests.
  - The owner confirmed the nine choices in `PHASE6_PLAN.md` "Step 4 as built" (D76, D77).
  - **Not looked at in a browser signed in:** the photo page, voting, pinning, the thumbnail
    form. The owner is using the real site: ask before switching the test copy on.
  - **Next in the plan, not approved:** the review after step 4 (code review and signed-in
    browser tests, est. 15–18% of a 5-hour window).

- 2026-12-06 ~23:35 UTC, D74 built (a date box for each photo on the upload form), D75
  recorded (step 4 approved, to start after the owner's HEIC test from the desktop).
  Supervisor, no agents. 396 tests. The new date boxes were **not** looked at in a browser.
  The owner is testing on the real site (first real plant record added 23:30 UTC):
  **do not switch the test copy on without asking while that test is going on.**
  **Next: the owner's HEIC result, then step 4.**

- 2026-12-06 ~23:50 local, the owner's changes to step 3's choices built: D69 (save the
  usable photos), D70 (date taken read from the photo), D71 (Moderators see a removed
  plant's photos), D72 (watermark on the thumbnail); D68 and D73 recorded. Supervisor, no
  agents. 396 tests. Backups `2026-12-06_step3-changes-before`, `…-done`. Open:
  - **The owner's HEIC test** is still the only check of a real HEIC photo, now also of
    whether its date is found.
  - **For step 4 (D73):** order photos by votes, then views; decide what counts as a view
    and when a new photo is shown ahead of the order. Step 4 is not approved yet.

- 2026-12-06 ~23:20 local, **Phase 6 step 3 (photos) built**, supervisor in the review
  session, no agents. D66 (heic-to 1.6.7) and D67 (watermark tick-box) recorded. Migrations
  0020 and 0021 applied. 393 tests. Backups `2026-12-06_phase6-step3-before`, `…-done`.
  Usage: see `usage-log.md`. Open from it:
  - **The owner's test:** upload real iPhone HEIC photos from the phone and from a desktop
    folder (D45). The converter was only checked to load and start under the site's
    security header; no real HEIC file was converted.
  - **The owner's yes or no** on the 13 "as built" choices (`PHASE6_PLAN.md`, "Step 3 as built").
  - Not looked at in a browser: the upload form with clones listed, photos under a report,
    the Growout page's photos, a Moderator's view of the edit page (all covered by tests).
  - Later: the watermark font on the real host; backups copy `storage/photos` whole each time.
  - **Next: Phase 6 step 4 (framing, votes, family gallery), not approved yet;** then the
    review after step 4.

- 2026-12-06 ~23:15 UTC, D63 built (the Moderator's reason on parent links, reciprocal links
  and Growout losses), D64 recorded (the "as built" choices confirmed), D65 recorded (step 3
  approved). Supervisor, no agents. 375 tests. Backups `2026-12-06_d63-before`, `…-done`.
  **Next: Phase 6 step 3 (photos), approved; first the owner's choice of HEIC conversion and
  of how the watermark is offered, then `/usage`.** Step 3 also takes in D60 (a photo can be
  marked as one clone).
- 2026-12-06 ~22:55 UTC, D59, D61 and D62 built (owner: "Yes, build them"), supervisor in the
  review session, no agents. 375 tests. Backups `2026-12-06_d59-d62-before`, `…-done`. Usage:
  see `usage-log.md`. Open from it:
  - Answered by the owner and done: D63 (reason on the remaining actions), D64 ("as built" confirmed).
  - For step 3: D60, a photo can be marked as showing one clone of the copy.
  - Not looked at in a browser at phone width: the reason box inside the clone fold-outs.
- 2026-12-06 ~22:25 UTC, review of Phase 6 steps 1 and 2, finished (supervisor in a new
  session after the 5-hour reset, no agents: about 2,000 lines to read, cheaper read directly
  than briefing a cold agent). Read the rest of the code; browser tests signed in on the test
  copy as two Growers and a Moderator, desktop and 375 px. One fix (a date box sent as a list
  gave a 500 on every date form), 370 tests, backup `2026-12-06_phase6-review-done`. Usage:
  see `usage-log.md`. Phase 6 steps 1 and 2 are reviewed. **Next: step 3 (photos), which needs
  the owner's own yes**, and first the HEIC conversion library and how the watermark choice
  is offered (`PHASE6_PLAN.md` section 6).
  - Method worth keeping for browser tests: sign the test accounts in with a curl script that
    reads the password from `storage\test-accounts.txt` itself (so it is never shown), fill
    the set-up forms with curl, and use the browser for looking. The browser takes a curl
    session by setting the cookie in JavaScript with a longer path than the site's own
    (`path=/Sarr_Select_Reg/copies`, `/plants`, ...), because the site's cookie is HttpOnly.
  - Open, small, no decision needed (for a tidy-up step; none is a bug). **Points 1 to 3
    were fixed on 2026-12-07** (evening job 1, see `CHANGELOG.md`); 4 and 5 are still open:
    1. Phone width: the clones table on the copy page keeps three columns, so labels and the
       "No longer held, date: note" text wrap into narrow columns. Stack each clone as a block
       under about 500 px.
    2. Forms: the help line under a date ("Year alone is fine...") and the last radio button
       of "Who can read it" sit tight against the next label; a little more space below both.
    3. The "Strike out" button inside its fold-out is full width, unlike the other small buttons.
    4. A report dated by year only ("2026") is listed below every dated entry of that year
       ("Jun 14, 2026"), because the list sorts the stored text. Harmless; say if a whole-year
       report should come first.
    5. Still open from parts 1–3: (b) no database CHECK against `is_public` = 1 with
       `is_draft` = 1; (c) draft and private report text is in `change_log`, so a page that
       shows the log must filter it; `changeKind` to Note keeps the custom values, hidden.
  - The owner answered the review's questions the same evening: D59 (the last clone ended ends
    the copy), D60 (no clone numbers on the plant page; a photo can be marked as one clone, step 3),
    D61 (a Moderator's reason also on copies, plants and crosses), D62 (Moderators see hidden
    holders' names on the plant page). **Recorded in `DECISIONS.md`, not built: building D59, D61
    and D62 needs the owner's yes.** Still unanswered: the "as built" choices of steps 1 and 2
    in `PHASE6_PLAN.md` section 4 (the owner asked what they are; listed for them in chat).
- 2026-12-06, review of Phase 6 steps 1 and 2, parts 1 and 2 (supervisor's own read of the
  rules, then of the controllers and templates; three fixes, see CHANGELOG). Still open from it, for the rest of the review or a later step:
  (b) no database CHECK
  against `is_public` = 1 with `is_draft` = 1; (c) draft and private report text goes into
  `change_log`, so a future page that shows the log must filter it; (d) helper-agent code
  review and signed-in browser tests, after the 5-hour reset.
- 2026-12-06, report changes from the owner's answers on step 2 (D55-D58: period, drafts,
  label change with a note, Moderator's reason; migration 0019), supervisor in the same side
  session, no agents. 368 tests. Next: the review of steps 1 and 2, approved, to start after
  the 5-hour reset.
- 2026-12-06, Phase 6 step 2 (notes and grow reports on copies and Growouts; migration 0018)
  and D53 (only the Growout's own grower picks out), supervisor in the same side session, no
  agents. 360 tests. Usage: see `usage-log.md`.
- 2026-12-06, Phase 6 step 1 (grower copies, clones, My collection, "Held in N collections",
  plant lists on the cross pages; migration 0017), supervisor in a side session, no agents.
  337 tests. Usage: see `usage-log.md`.
- 2026-12-05, Prep 1 (test environment tool), supervisor. Accounts: `test-*@example.test`.
  Usage: see `usage-log.md`.
- 2026-12-05, Prep 2 (Phase 4 step 4: /crosses search and counts; growout fixes incl. strike-out,
  migration 0010), supervisor. Usage: see `usage-log.md`.
- 2026-12-05, Prep 3 (sub-agent trial of unattended actions), test-runner Haiku: all PASS, no prompts.
- 2026-12-05, Batch A, run from the main session; reports in `docs/agent-reports/2026-12-05-*`:
  - A1 docs check: Explore Haiku, 113K tokens, 2 min
  - A2 controller tests: fixer Sonnet, 130K tokens, 10 min, +40 tests (176). Used test workarounds; see its report.
  - A3 Phase 4 review: deep-reviewer Opus, 136K tokens, 3 min; top finding medium
  - A4a visitor: test-runner Haiku, 62K tokens, 42 s, 19/19 PASS
  - A4b grower: fixer Sonnet, 85K tokens, 3 min, PARTIAL (30-turn limit, resumed once)
  - A4c moderator: deep-reviewer Opus, 78K tokens, 2 min (25-turn limit, resumed once)
  - Usage: see `C:\Users\mahlo\.claude\model-routing\usage-log.md`.
  - Lesson: browser jobs need a higher turn limit or smaller pieces.
- 2026-12-05 evening, review of Batch A (decisions D13–D16), then fix steps 1–3, supervisor:
  step 1 rules and bugs (migration 0011), 40 → 52% of 5h; step 2 per-user time zone
  (migration 0012), 52 → 59%; step 3 test clean-up, 59 → 63%. 197 tests. Backups
  `2026-12-05_fix-step1-done`, `…step2-done`, `…step3-done`.
- 2026-12-05 ~8:00 PM, Batch B part 1 (owner: "run it now"; split because 5h was at 63%):
  - B1 test data: fixer Sonnet, 105K tokens, 3.9 min, PASS (tool + run on copy, 13.8 s)
  - B5 docs fixes: fixer Sonnet, 77K tokens, 2.5 min, PASS (comments/docs only, checked)
  - B4b Core review: Explore Haiku, 154K tokens, 3.7 min, 0 high / 5 medium / 13 low
  - Still to run (part 2, after the 10:50 PM reset, needs approval): B2, B3a–c, B4a.
    B2 and B3 first re-run `tools\seed-test-data.php` on a fresh copy (about 15 s).
- 2026-12-05 ~8:30 PM, review fixes B4b M1, L1, M4, M2a (supervisor), then Batch B part 2:
  - B2 timing: test-runner Haiku, 68K tokens, 47 s, PASS (all pages 8–12 ms; no paging on /crosses)
  - B4a Phases 2–3 review: fixer Sonnet (read-only), 145K tokens, 4.2 min, 0 high / 5 medium / 11 low
  - B3a visitor + Grower B: fixer Sonnet, 62K tokens, 52 s, 15/15 PASS
  - B3b Grower A + Moderator: fixer Sonnet, 95K tokens, hit 30 turns after 3 checks, resumed
    once ("one script per form"), 15/15 PASS
  - NOT run: B3c (search and time zones in the browser): stopped near the 5-hour limit.
  - Lesson: browser form-filling field by field costs about 10 turns a form; brief agents to
    fill each form with one javascript call from the start.
  - B3c search + time zones: fixer Sonnet, 64K tokens, 55 s, 12 PASS / 1 FAIL. FAIL = "A x B"
    search needs the exact stored text ("flava × purpurea" misses "S. flava × S. purpurea").
    To fix: split at ×, pod part in pod parent, pollen part in pollen parent (CrossSearch).
  - Batch B complete. Open work for the next session: B4a M1–M5, B4b M2b/M3/M5 + lows,
    the × search fix, /crosses paging.
  - Late fixes (supervisor): the × search fix and B4a M1 are done (201 tests pass).
    Still open: B4a M2–M5 + lows, B4b M2b/M3/M5 + lows, /crosses paging.
- 2026-12-06 ~9:25 AM, Window 1 step 1 (supervisor): B4a M2, M3, M4 fixed in
  `FieldDefinitionService` and `OptionListService` (see CHANGELOG). 208 tests pass. Backups
  `2026-12-06_w1-step1-before`, `2026-12-06_w1-step1-done`. Usage: see `usage-log.md`.
  Still open: B4a M5 + lows, B4b M2b/M3/M5 + lows, /crosses paging.
- 2026-12-06 ~9:40 AM, Window 1 step 2 (supervisor): B4a M5 and B4b M5 tests, B4b M3 keyed
  rate-limit hashes (`security.secret`), B4b M2b migration checksums (migration 0013, applied).
  225 tests pass; the suite now takes about 11 s. Backups `2026-12-06_w1-step2-before`,
  `2026-12-06_w1-step2-done`. Usage: see `usage-log.md`.
  Still open: B4a lows, B4b lows, /crosses paging (step 3).
- 2026-12-06 ~10:05 AM, Window 1 step 3 (supervisor): `/crosses` shown 50 a page
  (`Core\Pagination`, reusable); 235 tests pass; browser check on the test copy. Phase 5 plan
  written for approval: `docs/PHASE5_PLAN.md` (13 questions; "Copilot's questions" were not
  found in any project file). Backups `2026-12-06_w1-step3-before`, `2026-12-06_w1-step3-done`.
  Usage: see `usage-log.md`. Still open: B4a lows, B4b lows.
- 2026-12-06 ~10:10 AM: the owner approved the Phase 5 plan ("yes to all"); answers recorded
  as D17–D28 in `DECISIONS.md`. Window 1 used 0 → 18% of 5h and 41 → 44% weekly (planned
  41 → ~51). Next: Phase 5 step 1 (plant records, `docs/PHASE5_PLAN.md` section 4), which
  needs its own go-ahead.
- 2026-12-06 ~10:20 AM, Phase 5 step 1 (supervisor, started early with the owner's yes):
  Individual Plant Records built (`src/Plants/`, migration 0014 applied, `/plants`, pick out
  from a Growout, direct entry, edit, search). 258 tests pass. Backups
  `2026-12-06_phase5-step1-before`, `2026-12-06_phase5-step1-done`. Usage: see `usage-log.md`.
  For the night batch: review `src/Plants/` and browser-test the plant pages, including the
  add and pick-out forms signed in (their layout has not been looked at in a browser).
  Next: Phase 5 step 2 (Candidate stage and stage history), needs its own go-ahead.
- 2026-12-06 ~10:50 AM, Phase 5 step 2 (supervisor, with the owner's yes): Candidate stage with
  a required note, stage history (`plant_stage_history`, migration 0015 applied), stage pill
  in the plant heading, stage filter on `/plants`. 269 tests pass. Backups
  `2026-12-06_phase5-step2-before`, `2026-12-06_phase5-step2-done`. Usage: see `usage-log.md`.
  For the night batch, add to the plant review: `PlantStageService`, and the stage form on the
  plant page signed in (not yet looked at in a browser).
  Next: Phase 5 step 3 (parent links, same-name warning, remove and merge), needs its own go-ahead.
- 2026-12-06 ~11:15 AM, Phase 5 step 3 (supervisor, with the owner's yes): parent links on
  crosses and plants, same-name warning, remove / restore / merge for Moderators (migration
  0016 applied). 292 tests pass. Phase 5 is complete. Backups `2026-12-06_phase5-step3-before`,
  `2026-12-06_phase5-step3-done`. Usage: see `usage-log.md`.
  For the night batch, add to the plant review: `ParentLinkService` (the ancestor check),
  `PlantRemovalService` (merge), and the link forms and Moderator tools signed in (not yet
  looked at in a browser). The six choices listed in `CHANGELOG.md` were confirmed by the owner (D29–D34).
  Open idea: detect duplicate crosses by linked parent records, not only by typed names.
- 2026-12-06 ~12:10 PM, Phase 5 review batch (owner: "Yes, review Phase 5"); reports in
  `docs/agent-reports/2026-12-06-P5-*`:
  - P5 plants review: deep-reviewer, 151K tokens, 3.3 min, 0 high / 3 medium / 6 low
    (M1–M3 and L1, L2 checked against the code by the supervisor: all real)
  - P5 browser, grower: fixer, 84K tokens, 1.8 min, 9/9 PASS, layout notes
  - P5 browser, moderator: fixer, 71K tokens + one resume (30-turn limit), 9/9 PASS
  - Open: fixes for M1 (owner decided: keep the links, show them as removed, D35), M2, M3, L1–L6 and the layout notes;
    not started, needs the owner's go-ahead. Usage: see `usage-log.md`.
- 2026-12-06 ~12:45 PM, Phase 5 review fixes (supervisor, with the owner's yes): M1 (D35),
  M2, M3, L1–L4 and the layout notes fixed; 300 tests pass. Backups
  `2026-12-06_p5-review-fixes-before`, `…-done`. Still open: L5 tidy-up (duplicated logic,
  long `PlantController`); a look at the layout changes in a browser.
- 2026-12-06 ~12:55 PM, Phase 6 plan written (supervisor): `docs/PHASE6_PLAN.md`, proposed,
  17 questions for the owner (Q1–Q17), answered the same day: D36–D52 (own answers on Q3, Q10, Q11, Q12). Nothing built. Clones within a copy: one line each (D38). Step 1 approved by the owner ("you may proceed"), to run in a new session. Next: the owner's answers, recorded
  in `DECISIONS.md`; then Phase 6 step 1 (grower copies), which needs its own go-ahead.
