# Handoff

Written at the end of a session for the next one. **Replace the "Start here" block at the end
of each step; do not stack a new block on top of the old one.** History belongs in
`CHANGELOG.md` and `agent-reports/`. The handoff as it stood up to 2026-12-08, with every
step's block, is in `handoff-archive.md`: read it only when a detail of one past step is needed.

Keep this file under about 150 lines. A session's brief should name the sections of the other
documents it needs (`ARCHITECTURE.md`, `DECISIONS.md`, a plan); no session should read
`DECISIONS.md` or `CHANGELOG.md` whole (search for the decision number or the date).

## Start here (a new conversation)

**2026-12-14 security choices (D202, merged on the PC only; GitHub is suspended, so not
pushed):** approval of new accounts on by default, at most 100 photos a member a day, sign-ins
end after 8 idle hours, session files in `storage/sessions/`. Waiting for the GitHub account:
push `main`; pull request 40 (the review's password fixes S1 and S2, not on this PC); secret
scanning, push protection, Dependabot alerts and protection of `main` (S10); the noreply
commit email (S11). Not yet built, as the review left them for later: S7, S12, S13.

**2026-12-13 update (D171 to D199, `CHANGELOG.md` of 2026-12-12 and 2026-12-13):** the owner's
walk-through has begun; the plan and its state are `WALKTHROUGH_FIX_PLAN.md` in the project's
shared folder. **Built and merged:** round 1 of the owner's notes (D171 to D176); wave 3 (D177
tests on every pull request and PHP 8.4, D178 sortable Crosses and Growers lists, D179 proxy
check and optional https redirect); wave 4, the fixes from the first browser review (D180 to
D185, and breadcrumbs, D191); the Privacy page and account retention (D186); and **wave 5, the
fixes from the second browser review** (D187 to D190; the reviews are
`agent-reports/2026-12-13-wave3-W3.md` and `-review2.md`).
**How work is done now (D170, D177):** each job on its own branch with a pull request; GitHub
runs the whole suite, photo tests included, on PHP 8.4 and 8.5, and it must be green before a
merge. **On the owner's PC:** bring `C:\xampp\htdocs\Sarr_Select_Reg` up to `main`, back up, then
run `tools\migrate.php` (**migrations `0049`, `member_visits`, and `0050`, account retention**;
the next is `0053`), and run the whole suite there once. **Classification (plan section
10.6):** D193 eight species, 25 varieties on the makeup's shares, traits by species (migration
`0051`, run on the owner's database 2026-12-12); D194 Browse by classification, the Variety
filter and the classification line; D195 Admin > Varieties from names (migration `0052`, run on the owner's database 2026-12-12);
D196 the classification on About. The classification batches are complete; the owner decides
the proposals on Admin > Varieties from names himself. **Wave 6, the fixes from the third
browser review** (D197 to D199, `agent-reports/2026-12-13-review3.md`), is merged; no migration.
Still the owner's: the words of "How to reach an Admin" (Admin > Settings; Admin home reminds).
**Next:** the owner's round 2 notes: the Growout page, a plant's page, Parts B and C of the
sheet, and the rest of About (which quotes only the Cultivar guidelines; the Registered
Cultivar ones now exist, D184).
**For the owner to confirm or reword:** D172 points (3) and (4); D179; the first paragraph of
"Who runs the registry" (a draft); and from wave 5, built as the review recommended: the Stage
card under Origin on a plant's page (D189; to put it back last, move the one
`plants/show/stage` call in `templates/plants/show.php` and the mark in `PlantPageCardsTest`),
the menu item "Suggestions (1 to decide)", the wording when a stage is asked for below Select,
and the one-line help texts on Add a plant (D190; listed in `agent-reports/2026-12-13-wave5-X4.md`).
**Small things noted, not done:** the Crosses list is about 50 px too wide at 1024 px (X1
report; likely a nowrap sort link in its parents heading, as the Plants list had); the
breadcrumb could become a `<nav aria-label="Breadcrumb">` (V7 report); a `NATURAL` collation in
`Core\Database` would serve both the Growers list and Admin > Users (V2 report);
`withBackLink()` on the other refusals (V5a); the pagination line still writes bare numbers
(V1); nothing checks that the Registered Cultivar guideline numbers are at or above the
Cultivar ones (V5b); `tests/run.php` stops with no report when a `setUp()` fails and its
`tearDown()` then throws (W1); the Add a plant form still uses only the left 520 px (X4).

**2026-12-11 update (D169, report `agent-reports/2026-12-11-owner-items.md`):** the 20-row
comparison was done for the owner (all 20 match the sheet). By the owner's yes: SARR-000002
merged into SARR-000421; SARR-000333's details and note copied onto SARR-000003, then 333
merged into it; SARR-000365's bracket closed. **496 live plants.** The Plants list stays newest
first (a "Sort" choice is a proposed later job). Left: the owner's walk-through. XAMPP's Apache
was started by that session and left running. Backups: data `2026-12-11_204215` (before) and
`2026-12-11_204508` (after); site folder `2026-12-11_owner-items-before` and `-done`.

Last updated 2026-12-10 by **import step 6, the real run** (report
`agent-reports/2026-12-10-import-real-run.md`, decision **D168**). No other session ran beside it.

- **Batch approval is in force** (the owner, 2026-12-10; REFERENCE.md 7j). One yes approves
  a listed batch of jobs; the supervisor checks each job, reads usage and starts the next
  without asking. It stops and asks only when a check fails, a job passes 1.5 times its
  estimate or the batch its total, the 5-hour window passes 70% (wait for the reset) or the
  week 60%, only the owner can answer, or the next job writes real data or is hard to undo.
  Up to **5 sessions side by side**. Supervisor on Fable, every work session
  `model: "claude-opus-5-5"` (REFERENCE.md 7i).
- **The import is done (D168).** The owner's `DB Sample.xlsx` (503 rows) is in the real
  database: **495 plants SARR-000004 to SARR-000498**, all at Individual, all held by the
  owner, 9 later receipts, 473 public notes, 374 field values, 503 ledger lines, 0 refused,
  no imported name with a quotation mark: exactly the rehearsal's counts. The 20 check rows
  have the rehearsal's SARR numbers. The tool's report:
  `storage\imports\reports\2026-12-11_053408_real_f3b88fdd4559.txt`.
- **How it ran:** the session made the custom fields "Wild locale" and "Lineage note" on the
  real site (Origin, public; the owner's one-time word, D168 (1)). **Claude Code's permission
  check refused the session's `--real` command, so the owner ran `tools\backup.php make` and
  the `--real` command themselves in PowerShell.** From now on a real run is done that way: a
  session prepares and checks, the owner runs it; no session tries to get round the refusal.
- **State:** the real database holds **498 plants** (3 real + 495 imported), 2 custom fields,
  migrations to **`0048`** (the next is `0049`); integrity clean (11 checks); the suite **1251
  pass**. **The test site is OFF** (copy deleted, server on :8081 stopped); the rehearsal
  record stays in `storage\imports\rehearsals`. Backups: site folder
  `2026-12-10_real-run-before` and `-done`; data `2026-12-11_053313` (the owner's, just
  before the import; restoring it undoes the import, `RESTORE_RUNBOOK.md`, only while nothing
  else is entered) and `2026-12-11_053938` (after).
- **What the owner should look at on the real site** (`http://localhost/Sarr_Select_Reg/`):
  the Plants list and their grower page (495 plants); the 20-row table of the report, section
  4, against the sheet; the joined plants SARR-000104 and SARR-000134 (new since D166) and
  SARR-000077, -000100, -000114, -000121, -000126; how to promote a plant (Edit, fill Clone
  name, Save; then "Change the stage"); the ten notes naming a price (public, as all notes).
- **Next:**
  1. **The owner's walk-through** (step 7) with `WALKTHROUGH_SHEET.md`, now on the real
     site with the imported plants: notes page by page, turned into jobs with estimates.
  2. **Three choices left from the rehearsal** (small edits on the site, the owner's to
     make or ask for): rows 339 and 427 imported as separate plants beside real plants 3 and
     2 (SARR-000333 `xMoorei Yellow Hornet HP`, SARR-000421 `Alata (Red/Black 9501
     Botanique x Dark Streak)`); the four names whose brackets are not a cross (SARR-000275,
     -000418, -000476, -000365), as typed; the Plants list order (newest first, so the sheet's
     last rows show first).
  3. The open items under "Waiting for the owner" below.
- **Worth checking on the walk-through:** from 8b, Admin > Users' search and page links, a
  public photo's page no longer "noindex"; from 8a, an unlisted member's My account wording,
  the "motion photo" refusal, a member listed with 0s; from 8e, "My suggestions", "Suggest a
  correction" and "Make this change"; from D166, a sentence on About about the marks (plan
  section 8). Still open from the prep: the Growers table scrolls sideways on a phone. From
  earlier: B9 of the walk-through sheet; the photo-caption question from 8b.
- **File ownership when sessions run side by side:** each brief names the files the session
  owns; the shared documents (`handoff.md`, `DECISIONS.md`, `CHANGELOG.md`,
  `ARCHITECTURE.md`, `DATA_MODEL.md`, `REMAINING_WORK_ESTIMATES.md`, `usage-log.md`) stay
  with one session, the others leave paste-ready lines in their reports; a step with a
  migration does not run beside another that uses the test site.
- **The integrity check:** `C:\xampp\php\php.exe tools\check-integrity.php` (`--all`,
  `--help`); exit 0 clean; 11 checks. On a test copy it reports the photo files as missing.
- **The migration tool:** only `tools\migrate.php run` applies; `status` lists. With the
  test site "beside", a command uses the copy only when `SARRREG_TEST_SITE=1` is set (and is
  refused when it is set with no copy on). curl needs a browser's name (`-A`); the sign-in
  page is `/sign-in` and its token is `_csrf`.
- **Usage (Max plan, read with `get_usage`) at the end of this job:** 5-hour 49% (46% at the
  start; resets 2026-12-11 07:00 UTC), weekly 10%, Fable weekly 6% (reset 2026-12-15 06:00 UTC).

### The import, in short

- **The spreadsheet is `C:\Users\mahlo\Downloads\DB Sample.xlsx`** (503 rows, fingerprint
  `f3b88fdd4559…`). The tool is `tools\import-sheet.php` (`src/Import/`); without `--real` it
  runs only on the test copy; `--real` (D163 (11), D165) needs a rehearsal, a verified backup
  under ten minutes old, `--holder` naming an Admin and the typed words; the ledger makes a
  second run skip every row already imported. Steps 0–4 and 6 of `IMPORT_PLAN.md` section 6
  are done (step 5 left out); the plan is finished. The owner's wider aim (D163): only their
  own sheets for now; a script that finds which column feeds which field is a later job.

## Waiting for the owner

- **`docs/FILL_IN_WORDS.md`:** filled by the owner on 2026-12-10; built in Job B.
- **The import:** done 2026-12-10 (D168). Left to the owner: the 20-row comparison against
  the sheet and the three choices listed in "Start here".
- **The jobs from D161** (the older "as built" decisions, answered 2026-12-10):
  `REMAINING_WORK_ESTIMATES.md` section 8: 8a–8d done 2026-12-10; 8e done (D162, all three build steps).
- **"Who runs the registry"** (`templates/pages/about-who-runs.php`) holds a draft written
  on 2026-12-10; the owner may reword it.
- **From the Phase 8 review:** read `RESTORE_RUNBOOK.md` once and say whether the rehearsal folder
  `C:\xampp\Sarr_Select_Reg_backups\2026-12-08_restore-rehearsal` may be deleted.
- **`HOSTING_CHECKLIST.md`** is a draft to review; its section 3 lists the decisions a public
  launch waits for (password recovery, off-site backups, new-member safeguards, the `http`
  to `https` redirect).
- **Line endings: done 2026-12-10 (item 5c, batch job 2).** Every text file is LF;
  `tests/Core/LineEndingsTest.php` fails on a carriage return outside `storage\`, the
  third-party `public/assets/vendor/` and `config/*.local.php`; `.editorconfig` added.

## What is next

Under batch approval (REFERENCE.md 7j) one yes covers a listed batch; work outside a batch
needs the owner's own yes first. **All of the remaining work, with estimates and a
suggested order, is in `docs/REMAINING_WORK_ESTIMATES.md`** (written 2026-12-10).

1. The import: **done 2026-12-10** (D168). The owner compares the 20 rows and decides the
   three choices left ("Start here").
2. The owner's walk-through (step 7) with `docs/WALKTHROUGH_SHEET.md`: notes page by page,
   turned into jobs with estimates. The prep, with the five untried cases, is done.
3. Files past the 400-line aim (`REMAINING_WORK_ESTIMATES.md` section 4): 4a, 4b and 4c done
   2026-12-10, and 4d too (beside import step 3).

## Things the next session should know

- **Standing rules** (also in both `CLAUDE.md` files and `agent-backlog.md`): the real
  database only through `tools\migrate.php`, a migration tried on a copy first; a site-folder
  backup before and after each piece of work in `C:\xampp\Sarr_Select_Reg_backups\<date>_<reason>`
  (when copying, do not exclude folders by the name `photos`: Windows also drops
  `src/Photos`); an estimate before any work; usage read with
  `mcp__ccd_session_mgmt__get_usage` before and after.
- **Do not ask the owner for `/usage` or `/cost`:** read usage with the tool
  (`mcp__ccd_session_mgmt__get_usage`) and log "cost not read" in `usage-log.md`.
- **A real run of the import (`--real`) is run by the owner in PowerShell** (D168 (3)):
  Claude Code refuses it for a session. A session prepares and checks, before and after.
- **Models (2026-12-10, REFERENCE.md 7i):** the supervisor runs on Fable and does no job
  itself; every work session is started with `model: "claude-opus-5-5"`, and on Fable only
  with the owner's explicit yes for that session.
- **How the owner works now:** one fresh session per step, started by the supervisor session,
  with Remote Control confirmed on (`get_session` shows `remoteControlState` "on"). Over
  Remote Control a session can be started only on a turn that begins with the owner's
  message. Step estimates in Phase 9 were about right (6 to 9 points a step).
- **The suite** takes about 45 seconds; run it directly:
  `C:\xampp\php\php.exe C:\xampp\htdocs\Sarr_Select_Reg\tests\run.php`. A new page goes in
  the list in `tests/Pages/AccessibilityTest.php`; a new pair of colours in
  `tests/Pages/ThemeContrastTest.php`.
- **The test site:** `tools\test-env.php beside`, then `serve`; switch it `off` afterwards
  (`config\test-site.local.php` must be gone). To seed while "beside", set
  `SARRREG_TEST_SITE=1` first. `tools\seed-test-data.php --size=large` gives the large data,
  with a "big copy" of 30 reports and 60 photos. The test copy has no real photo files and
  no custom fields or dropdown lists. It needs `app.debug` on.
- **Signing in as several roles:** the built-in browser kept two sign-ins at once and refused
  forms as expired. What works: one sign-in per role from the command line with `curl` and a
  cookie jar per role; the browser only for looking. Never script a sign-in in the browser
  and move on before its page has loaded. The test copy makes one Moderator; a second is
  made as the Test Admin on `/admin/users`.
- **In the browser:** photos are `loading="lazy"`, so a dark thumbnail has only not loaded
  yet. Many pages can be measured from one by loading each in an `<iframe>` (step 4a's
  method; details in `handoff-archive.md`, the step 4a block).
- **Code habits that tests enforce:** settings are read with `$this->app->settings()`, never
  from the config; the visitor's address and HTTPS only through `App::connection()`; a page
  asks a reader, an action is a service; a public page opens with
  `PageMeta::open('One sentence.', $imagePath)` and every other page is "noindex" by default.
- PHP files are UTF-8 without a byte-order mark. In Git Bash count carriage returns with
  `tr -cd '\r' < file | wc -c`.
- **Test site's variable with no copy on is now refused (2026-12-10, migrate-guard).** With
  `SARRREG_TEST_SITE=1` set and neither "beside" nor "on" in use, every tool that loads
  `bootstrap.php` (`migrate.php run` and `status`, seed, import, check-integrity, backup,
  create-user, rebuild-thumbnails) stops with "Refused: … no test copy is switched on.
  Nothing was read or changed." and exit 1; `test-env.php` ignores the variable. A failed
  `test-env.php on`/`beside` now deletes its half-made copy and ends "The test copy is NOT
  on". The 2026-12-10 slip (0045 applied to the real database) cannot repeat this way. A
  clean pre-`0045` database is still in `2026-12-10_small-fixes-2-before` and
  `2026-12-10_8e-1-before`; whether to restore one is the owner's call (`0045` is now wanted
  by 8e anyway). Report: `docs/agent-reports/2026-12-10-migrate-guard.md`.
- **Restore tool (job 5a, 2026-12-10):** `tools\backup.php restore <name> --to=<folder>`
  restores a backup into a folder outside the site and checks it; `RESTORE_RUNBOOK.md` step 0.
  Tried for real on 2026-12-11_014855; the steps that put it in place on the live site are
  still not rehearsed.
- A scheduled task, "Sarr_Select_Reg: new supervisor session after the 7:20 PM reset", is
  paused and out of date; the owner can delete it.
- **Usage history** is in `C:\Users\mahlo\.claude\model-routing\usage-log.md`, one row a job.
