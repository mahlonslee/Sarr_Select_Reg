# Handoff

The current state of the project, what is waiting and what to know before changing anything.
**Replace what is out of date; do not stack a new block on top of the old one**, and keep this
file under about 150 lines. History belongs in `CHANGELOG.md` and `agent-reports/`. Older
handoffs, with every step's notes, are in `handoff-archive.md`: read it only when a detail of
one past step is needed.

`DECISIONS.md` overrides this file. It and `CHANGELOG.md` are long: search them for a decision
number or a date instead of reading them whole.

## Where things stand (2026-12-22)

- **Code:** GitHub `main` was `138106c` when this was written: D200 to D203, the fixes of
  2026-12-16, and a time limit on the automatic test run. The holiday work below goes on top of it.
- **The site has never run on a real host.** It runs on the owner's PC under XAMPP, with the
  real data.
- **The PC's copy** was last seen on 2026-12-19 with its `main` still at `f4b6125`. Check with
  `git log -1`, and bring it up to date with `git switch main` and `git pull --ff-only`.
- **Database:** migrations up to **`0052`** are applied to the real database. **`0053`** (D210) is
  written and must be run on the PC, after a backup; so are wave 4's `0054` and `0055` (other names,
  D227, D228), `0057` (generation, D230) and `0059` (spreadsheet import, D233). `0056` and `0058` were
  not needed. The next new one is `0060`.
  The 495 plants of the owner's sheet were imported on 2026-12-10 (D168).
- **GitHub** is back after a suspension from 2026-12-13 to 2026-12-16. The repository is public,
  and the automatic test run is on again (`README.md`, "The code on GitHub"). Secret scanning,
  push protection and Dependabot alerts are off too (S10 of the security review).
- **Built and finished:** the phases up to the import, round 1 of the owner's walk-through
  (D171 to D176), the fixes from three browser reviews (waves 4 to 6), the classification
  (D193 to D196), the Privacy page (D186) and the security choices before launch (D202).
- **The holiday work of 2026-12-21 and 22** (D204 to D210, D220, D225 to D235,
  `CHANGELOG.md`) comes in three pull requests: the first without a migration, the second with `0053`,
  the third with `0054`, `0055`, `0057` and `0059`.
  `config\config.local.php` on the PC stays as it is.

## Waiting for the owner

- **Round 2 of the walk-through** (`WALKTHROUGH_SHEET.md`): the Growout page, a plant's page,
  parts B and C of the sheet, and the rest of About.
- **Before a launch** (`HOSTING_CHECKLIST.md`, a draft to review): the host and the domain; which
  data goes live; a second Admin; the words of "How to reach an Admin" (Admin > Settings).
- **The approval wait:** the register page and the page after it say "sign in after [TBD]"
  (`templates/partials/approval-wait.php`). It needs a real time or other words before launch.
- **The off-site backups** are written and not installed: `OFFSITE_BACKUPS.md`. Part A (from C: to
  D: on the PC) can be done now, Part B needs a host.
- **Registered Cultivars keep their old double marks** until each is saved once (D207);
  `tools\check-integrity.php` lists them.
- **To confirm, built on 2026-12-22:** D204, D205, D206, D208, D210, D220 and D225 to D234.
- **Who may import a spreadsheet** (D235): Admins only as built; a switch in Admin > Settings opens it to members.
- **Whether a merge should move holders' collection records** to the kept plant. D64 says no, and the
  merge form now says so; a finished change that moves them is
  `plans/holiday/combined-wave4/optional-merge-moves.patch` in the project's shared folder.
- **The proposals on Admin > Varieties from names:** the owner decides them himself.
- **To confirm or reword:** D172 points (3) and (4); D179; the first paragraph of "Who runs the
  registry" (`templates/pages/about-who-runs.php`, a draft); and from D189 and D190 the place of
  the Stage card on a plant's page, the menu item "Suggestions (1 to decide)", the wording when a
  stage is asked for below Select, and the help texts on Add a plant
  (`agent-reports/2026-12-13-wave5-X4.md`).
- **May be deleted, at the owner's word:** the restore-rehearsal folder
  `C:\xampp\Sarr_Select_Reg_backups\2026-12-08_restore-rehearsal`.

## Open in the code

The holiday reviews' findings that are not mended are listed in
`plans/holiday/combined-wave4/report.md` in the project's shared folder. The browser
tests' own list is `tests/Browser/support/known-problems.js`.

The designs of D209 are accepted. Other names (D227 to D229) and F1 and backcross (D230 to D232) are
built. The pedigree view and the cultivar records are wave 5 and wait for the owner's go.

Larger work not built: email of any kind and the other launch items
(`HOSTING_CHECKLIST.md` section 3; `REMAINING_WORK_ESTIMATES.md` section 6).

## Rules for changing things

- **The real database** is changed only through the site and `tools\migrate.php`; try a migration
  on a copy first, and make a backup before it (`tools\backup.php make`).
- **A real run of the import** (`tools\import-sheet.php --real`) is started by the owner, in
  PowerShell (D168 point 3).
- **Each job has its own branch and pull request.** Run the whole suite before a merge.
- **Few writes to GitHub:** one Claude session at a time, with daily limits and a ledger. The
  rules are `policies/git-host-rules.md` in the project's shared folder.
- **When copying the site folder,** do not exclude folders by the name `photos`: Windows then
  also drops `src/Photos`.

## Good to know

- **The suite** takes about 45 seconds: `C:\xampp\php\php.exe tests\run.php` from the project
  folder. A new page goes in the list in `tests/Pages/AccessibilityTest.php`; a new pair of
  colours in `tests/Pages/ThemeContrastTest.php`; a new route in
  `tests/Permissions/RoutePermissionsTest.php`, or that test fails.
- **The code check** (`tests/StaticAnalysis/README.md`, D220) needs only PHP; run it beside the tests.
- **The browser tests** (`tests/Browser/README.md`) need Node.js. A new page goes in their
  `support/pages.js`.
- **Two older test pages**, `tests/Browser/photo-selection.html` and `search-suggestions.html`, are
  run by hand in a browser, from a local web server that serves the whole project folder;
  `tests/run.php` does not run them.
- **The integrity check:** `tools\check-integrity.php` (`--all`, `--help`), exit 0 when clean, 18
  checks. On a test copy it reports the photo files as missing.
- **The test site:** `tools\test-env.php beside`, then `serve`; switch it `off` afterwards
  (`config\test-site.local.php` must be gone). It needs `app.debug` on. To seed it, set
  `SARRREG_TEST_SITE=1` first; `tools\seed-test-data.php --size=large` gives the large data. With
  that variable set and no test copy on, every tool stops and changes nothing.
- **Signing in as several roles** at once: one sign-in per role from the command line with
  `curl`, a browser's name (`-A`) and a cookie jar each. The sign-in page is `/sign-in`, its
  token `_csrf`. The test copy makes one Moderator; make a second on `/admin/users`.
- **In the browser** photos are `loading="lazy"`: a dark thumbnail has only not loaded yet.
- **Code habits that tests enforce:** settings are read with `$this->app->settings()`, never from
  the config; the visitor's address and HTTPS only through `App::connection()`; a public page
  opens with `PageMeta::open('One sentence.', $imagePath)`, every other page is "noindex".
- **Restoring:** `tools\backup.php restore <name> --to=<folder>` restores into a folder outside
  the site and checks it. The steps that put it in place on the live site have not been
  rehearsed (`RESTORE_RUNBOOK.md`).
- Every text file ends its lines with LF, and PHP files are UTF-8 without a byte-order mark.
