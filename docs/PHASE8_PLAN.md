# Phase 8 plan: admin and audit

**Status: approved by the owner 2026-12-08** ("i approve all steps for phase 8 build, you may
proceed"), with the five choices of section 2 as recommended. Recorded as D141 in
`DECISIONS.md`, which wins if this file ever disagrees. Each step adds its "as built" line
to section 4. **Phase 8 is built: all seven steps, 2026-12-08.** D142 to D148 wait for the
owner's confirmation.

Source: `REBUILD_PLAN.md` section 2.8, Phase 8: "Users, change-log browser, settings, backups
(command line and web, with verify), restore runbook". Items 4.1 and 5.5 of
`REVIEW_QUEUE_PLAN.md` are brought into this phase (step 5).

## 1. Where it starts

- **Users:** `/admin/users` (roles, blocking) is built. `Users\TemporaryPassword` and
  `tools\create-user.php` exist; no Admin page issues a temporary password.
- **Change log:** every service writes to `change_log` through `Audit\ChangeLog::record()`.
  No page shows it; `ChangeLog::forEntity()` is called by nothing.
- **Settings:** the table `settings` (migration `0001`) is read and written by nothing. Every
  setting is in `config/config.php` and `config.local.php`.
- **Backups:** no tool. `storage/backups/` is empty. `Core\TestEnvironment` already copies
  the database safely with `VACUUM INTO`.

## 2. The owner's choices (D141)

1. The full change-log browser is for **Admins only**. The history of one record is for
   Moderators and Admins (the history of a user account: Admins only).
2. The settings page holds: the Cultivar evidence guidelines (`evidence.cultivar.*`), the
   Registered Cultivar approval rule (`review.registered_cultivar.*`) and the site name
   (`app.name`). The secret, debug, environment, proxy, paths and database stay in the files.
3. **No download of a backup through the browser** (it holds every member's email and
   password hash). The page makes, lists and verifies; files are fetched from the host.
4. Step 5 is in this phase: an Admin issues a temporary password (answers question 4.1 with
   option a), and an Admin approves new accounts (answers question 5.3).
5. The off-site copy (item 4.6) waits for Phase 11; step 2 makes the files to be copied.

## 3. The steps, one fresh session each

Estimates are points of a 5-hour window.

| # | Step | What done looks like | Est. |
|---|---|---|---|
| 1 | **Change-log browser** | `/admin/change-log`, Admin only: newest first, paged (`Core\Pagination`), filters for member, kind of record, action and dates; each row shows when (the viewer's time zone), who ("command-line tool" when nobody), what, the record with a link to its page where one exists, field, old and new value, note. A "History" page or section for one record, for Moderators and Admins. The lists live in a reader class (`Audit\ChangeLogReader`); `ChangeLog` stays the writer. Indexes only where `EXPLAIN QUERY PLAN` shows a query needs one. A card on the Admin home and a link in `partials/admin-nav.php`. Tests for who may see what, the filters, paging. | 5–8 |
| 2 | **Backup tool, command line** | `tools\backup.php` (make, list, verify), its rules in a class under `src/Backups/` so step 3 can call them. One backup is a dated folder in `storage/backups/` holding the database (`VACUUM INTO`), the photo files and a manifest (when, migration reached, rows per table, size and SHA-256 of each file). Verify: `PRAGMA integrity_check` and `foreign_key_check` on the copy, the row counts, every file against the manifest. The newest 14 are kept (a setting). Tried on a scratch copy first, then one real backup made and verified. | 5–8 |
| 3 | **Backups page** | `/admin/backups`, Admin only: each backup with its date, size, photo count and verify result; "Back up now" and "Verify" buttons (POST, CSRF). No download, no delete, no restore from the browser. Making a backup is written to the change log. | 4–6 |
| 4 | **Settings page** | `/admin/settings`, Admin only. One class reads a fixed list of settings from the `settings` table on top of the config files (order: `config.php`, `config.local.php`, the table); nothing else reads the table. Each value validated; each change logged with old and new value; "back to the default" for each. `Stages\ApprovalRule`, the evidence guidelines and the site name take their values through it. | 4–6 |
| 5a | **Temporary password from the Users page** | An Admin issues one for a member (not for their own account); it is shown once; the member must choose a new password at the next sign-in; logged. | 3–4 |
| 5b | **Admin approval of new accounts** | A setting on the settings page, **off by default** (owner, 2026-12-08, D147; the plan first said on); every account that exists today counts as approved. A new account waits: it cannot sign in and the sign-in page says why. The Users page lists waiting accounts with Approve and Decline, and the Admin menu shows a count. One migration. | 4–6 |
| 6 | **Restore runbook, rehearsal, review** | `docs/RESTORE_RUNBOOK.md`: restoring a backup step by step, rehearsed on a scratch copy served with the test-site router, with what was seen. `HOSTING_CHECKLIST.md` section 3, `README.md`, `ARCHITECTURE.md` and `DATA_MODEL.md` brought up to date. A review of the phase's code against `ARCHITECTURE.md`, written to `docs/agent-reports/`. | 3–5 |

All of it: about 28–43 points, some 4–6 points of the week.

### Rules for every step

- Read `docs/handoff.md`, `docs/ARCHITECTURE.md` and `docs/DECISIONS.md` first. Read usage
  with `mcp__ccd_session_mgmt__get_usage` before and after, and put both in the handoff.
- Backup of the site folder before and after (`C:\xampp\Sarr_Select_Reg_backups\2026-12-08_phase8-stepN-before` and `-done`).
- Tests first where a rule is added; the whole suite must pass at the end.
- The real database is changed only through `tools\migrate.php`: a migration is tried on a
  copy first and applied before the code that needs it, when the old code can live with it.
  **From step 2 the backup tool may also read the real database** (D141); it writes only
  into `storage/backups/`.
- Anything looked at in a browser uses the test site (`tools\test-env.php beside`, `serve`,
  then stop it and `off`). The owner keeps the real site.
- A choice the plan left open is made the simple way, built, and written as a numbered
  "as built" decision for the owner to confirm. A choice that changes a rule the owner has
  decided stops the step with a question.
- At the end: `CHANGELOG.md`, the other docs the change touches, a short new block at the
  top of `handoff.md`, a row in `usage-log.md`, and a line in section 4 below.
- **Stop and report, without starting more work,** if the step passes twice its estimate,
  if the 5-hour window passes 75%, or if the suite fails and two different fixes do not
  mend it.

## 4. As built

- **Step 1, the change-log browser: built 2026-12-08** (D142, for the owner to confirm; `CHANGELOG.md`).
  `/admin/change-log` and `/history/<kind>/<number>`; no migration; 677 tests. Usage 5% → 15% of the
  5-hour window (estimate 5–8 points, used 10), weekly 2% → 3%.
- **Step 2, the command-line backup tool: built 2026-12-08** (D143, for the owner to confirm; `CHANGELOG.md`).
  `tools\backup.php make | list | verify`, rules in `src/Backups/` (`App::backupService()`); setting
  `backups.keep` (14); no migration; 694 tests. One real backup made and verified: 4.8 MB, 0.1 seconds.
  Usage 17% → 22% of the 5-hour window (estimate 5–8 points, used 5), weekly 3% → 4%.
- **Step 3, the Backups page: built 2026-12-08** (D144, for the owner to confirm; `CHANGELOG.md`).
  `/admin/backups` (list, "Back up now", "Verify"; no download, delete or restore); a backup made
  from the page is logged, one from the command line is not; ten minutes for a long backup; no
  migration; 709 tests. Usage 24% → 33% of the 5-hour window (estimate 4–6 points, used 9), weekly 4% → 5%.
- **Step 4, the settings page: built 2026-12-08** (D145, for the owner to confirm; `CHANGELOG.md`).
  `/admin/settings` (the site name, the three Cultivar guidelines, the Registered Cultivar approval rule;
  each checked, logged, with "Back to the default"); new `src/Settings/` (`App::settings()`); no
  migration; 738 tests. Usage 34% → 44% of the 5-hour window (estimate 4–6 points, used 10), weekly 5% → 7%.
- **Step 5a, a temporary password from the Users page: built 2026-12-08** (D146, for the owner to confirm; `CHANGELOG.md`).
  "Temporary password…" on `/admin/users`, shown once; the member is signed out everywhere and must choose a
  new password at `/account/new-password` before anything else; migration `0032`; 749 tests.
  Usage 46% → 52% of the 5-hour window (estimate 3–4 points, used 6), weekly 7% → 8%.
- **Step 5b, Admin approval of new accounts: built 2026-12-08** (D147 off by default; D148, for the owner to confirm; `CHANGELOG.md`).
  The setting "New accounts wait for an Admin's approval" on `/admin/settings`; a waiting account cannot sign in
  and is told why; "Waiting for approval" with Approve and Decline on `/admin/users`, a count in the admin menu;
  migration `0033`; 760 tests. Usage 54% → 63% of the 5-hour window (estimate 4–6 points, used 9), weekly 8% → 9%.
- **Step 6, the restore runbook, a rehearsal and the review: done 2026-12-08** (`CHANGELOG.md`). `RESTORE_RUNBOOK.md`;
  a backup restored into a scratch folder and served there (every page tried answered 200, all 24 tables matched
  the manifest); the review is `agent-reports/2026-12-08-P8-review.md`. No code changed;
  760 tests. Usage 65% → 70% of the 5-hour window (estimate 3–5 points, used 5), weekly 10% → 10%.
