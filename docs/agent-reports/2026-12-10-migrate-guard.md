# 2026-12-10 — migrate guard: refuse when SARRREG_TEST_SITE=1 but no test copy is on

## What changed

The test site's variable is read in one place, `Core\Config::load()` (through
`TestEnvironment::forTestSite()`). The guard is there now:

- `src/Core/Config.php`: when the variable is `1`, the test settings are asked for
  (`withTestEnvironment` true), this is a development PC with `app.debug` on, and **neither**
  `config/test-site.local.php` ("beside") nor `config/test-env.local.php` ("on") was read, it
  throws the new `Core\TestSiteNotOnException` instead of handing back the real settings.
  On a public host nothing changes (the test files are never read there, D-rule from 4.3).
  `Config::load(..., withTestEnvironment: false)` (used by `TestEnvironment::forProject()`
  and `test-env.php` to read the real settings on purpose) never refuses.
- `src/Core/TestSiteNotOnException.php` (new): the message.
- `bootstrap.php`: catches it before any database is opened. On the command line it prints
  `Refused: SARRREG_TEST_SITE=1 is set, which asks for the test copy of the database, but no
  test copy is switched on. Nothing was read or changed. Switch the test copy on with
  "tools\test-env.php beside" (or "on") and check that it says READY or ON; or, to work on the
  real database, run the command in a window where SARRREG_TEST_SITE is not set (PowerShell:
  Remove-Item Env:SARRREG_TEST_SITE).` and exits **1**. For a web request (only the test-site
  router sets the variable, and it already checks the file first) it answers 503 plain text.
- `tools/migrate.php`: header comment only; the refusal comes from bootstrap, for `run` and
  `status` alike.
- `tools/test-env.php`:
  - unsets the variable at its top, so `on`, `beside`, `off`, `status` and `serve` work in a
    window that has it set (it manages the copy and never works on it);
  - a failed `on`/`beside` now cleans up and says so. **Why it failed quietly before:** only a
    `ValidationException` from making the test accounts was cleaned up. Any other error (on
    2026-12-10 a `PDOException`, "no such table: correction_suggestions", because the copy
    lacked a table the half-built 8e code already used) went to the outer catch: it printed
    `Stopped: SQLSTATE...` and exited 1, but left the half-made `test-copy.sqlite` behind
    and never said the copy was not on. Now any error after the copy is made deletes it (and
    any test files) and the message ends `The test copy is NOT on (no test site): the
    half-made copy was deleted and nothing was switched over to it.` Exit code stays 1. A
    copy already in use is still refused before anything is touched, with nothing deleted.

The real site was checked with `status` only: with the variable set, `migrate.php status`
refused with exit 1; without it, it listed 0001…0045 applied, exit 0; `test-env.php status`
with the variable set said "Test copy OFF", exit 0. `migrate.php run` was not run on the
real database. The real test site was never switched on by this job.

## Tools that honour the variable, and how each behaves now (variable = 1, no copy on)

| Tool | Before | Now |
|---|---|---|
| `tools/migrate.php run` | **used the real database** (the 2026-12-10 trap) | refused, exit 1, nothing opened |
| `tools/migrate.php status` | described the real database | refused, exit 1 |
| `tools/seed-test-data.php` | refused by its own `refusalToWrite` check | refused earlier, by bootstrap, same exit 1 |
| `tools/import-sheet.php` | refused by its own check | refused by bootstrap, exit 1 |
| `tools/check-integrity.php` | **checked the real database** and its photos | refused, exit 1 |
| `tools/backup.php` | backed up the real database (that part was right, but the window's variable said the copy) | refused, exit 1; its own message already said to use a window without the variable |
| `tools/create-user.php` | **would make the account in the real database** | refused, exit 1 |
| `tools/rebuild-thumbnails.php` | **worked on the real photos** | refused, exit 1 |
| `tools/test-env.php` (all commands) | ran | runs as before (variable ignored) |
| `tools/test-site-router.php` (web) | 503 when the "beside" file is missing | unchanged (its own check comes first) |
| `tests/run.php` | ran | refused if started from a window with the variable set and no copy; the suite never needs the variable (tests set it themselves inside scratch folders) |

With the variable set and a copy on ("beside" or "on"), every tool uses the copy, as before.
Without the variable, nothing changes for any tool or for the website.

## Tests

Added to `tests/Core/DevelopmentToolsTest.php` (scratch project in a temp folder, real tools
run with the same PHP; the site's database, config and test site are never touched):

- `testEveryToolIsRefusedWhenTheVariableAsksForATestCopyThatIsNotOn` — the 8 commands above,
  each exit 1 with the message, nothing printed to stdout, no database file created.
- `testMigrateUsesTheRealDatabaseWithoutTheVariable` — `run` applies a scratch migration to
  the scratch "real" database.
- `testMigrateUsesTheCopyWhenTheVariableIsSetAndTheCopyIsBesideOrOn` — both uses; the copy
  gets the migration, the "real" file is never created.
- `testTheTestCopyToolStillRunsWithTheVariableSet` — `test-env.php status`.
- `testAFailedBesideLeavesNoCopyAndSaysSo` — a "real" database with no tables makes the
  account step fail; exit 1, "The test copy is NOT on", no copy, no `test-site.local.php`,
  no accounts file.

Suite: first run 1017 passed, 125 failed, every failure in the other session's half-finished
8e work (undefined `$correctionLink` / `$correctionPagination` in templates); none in `Core`,
`Backups`, `Import` or `Integrity`, and all 5 new tests passed. Final run, after that session
caught up: **1164 passed, 0 failed.**

Backups: `C:\xampp\Sarr_Select_Reg_backups\2026-12-10_migrate-guard-before` and
`2026-12-10_migrate-guard-done`.

Usage: 5-hour limit 4% before, 7% after (the account is shared with two other running
sessions, so not all of the 3 points are this job); weekly 4% → 5%.

## Paste-ready lines (not applied: those files belong to the supervisor)

**handoff.md — replace the bullet "Before any `migrate.php run` meant for the copy…" with:**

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

**ARCHITECTURE.md — after "…needs the variable set first: `$env:SARRREG_TEST_SITE = '1'`.":**

With the variable set but no test copy on, `Config::load()` throws
`Core\TestSiteNotOnException` (on a development PC only), and `bootstrap.php` turns it into a
plain refusal, exit 1 on the command line or a 503 on the web, before any database is opened.
So a command meant for the copy can never fall back to the real database. `tools/test-env.php`
unsets the variable at its top, because it switches the copy on and off rather than using it.

**CHANGELOG.md:**

- 2026-12-10 — Guard: with `SARRREG_TEST_SITE=1` and no test copy on, `Config::load()`
  refuses (`Core\TestSiteNotOnException`, caught in `bootstrap.php`), so `migrate.php`, seed,
  import, check-integrity, backup, create-user and rebuild-thumbnails stop with exit 1 instead
  of using the real database. `test-env.php` ignores the variable; a failed `on`/`beside`
  deletes its half-made copy and says the copy is NOT on. Five tests in
  `DevelopmentToolsTest`.

**usage-log.md (one row):** 2026-12-10 | migrate-guard | Opus | 5-hour 4% → 7% (shared with
2 running sessions), weekly 4% → 5% | estimate 1–3% | done, 5 new tests pass.
