# Sarracenia Selection & Registry (Sarr_Select_Reg)

A community website for tracking individual *Sarracenia* plants from a cross,
through growouts and selection, to Registered Cultivar.

## Start here

| Document | Read it for |
|---|---|
| `../CLAUDE.md` | The owner's goals for the project |
| `DECISIONS.md` | Every owner decision, dated. **Overrides the other documents.** |
| `REBUILD_PLAN.md` | The review of the old site, the overall design and the build phases |
| `PHASE5_PLAN.md`, `PHASE6_PLAN.md`, `PHASE7_PLAN.md`, `PHASE8_PLAN.md` | The plan of each later phase, with the owner's answers |
| `RESTORE_RUNBOOK.md` | Bringing the database and the photos back from a backup, step by step |
| `ARCHITECTURE.md` | How the code is organised and the rules for changing it |
| `ACCESSIBILITY.md` | How the site meets WCAG 2.2 AA, the tests that keep it so, and what is still open |
| `CHANGELOG.md` | What has been built, phase by phase |
| `EMAIL_TEXTS.md` | The texts of the emails the site will send once email is built (it sends none yet; D186) |
| `HOSTING_CHECKLIST.md` | Moving the site to a web host: requirements, pre-launch steps, what is not built yet (a draft) |

## Requirements

- PHP 8.4 or newer, with the `pdo_sqlite`, `mbstring`, `fileinfo` and `gd` extensions
  (all included in XAMPP). 8.4 is the oldest because the backups, the integrity check and
  the test copy open the database with `Pdo\Sqlite`, and the tests read pages with
  `Dom\HTMLDocument`; both are new in 8.4 (decision D177). GitHub is set up to run the
  tests on PHP 8.4 and 8.5 for every pull request (`.github/workflows/tests.yml`), but that
  workflow runs it on every pull request (see "The code on GitHub" below).
- Apache with `mod_rewrite` and `.htaccess` allowed (XAMPP's default).

## Running it on this PC (XAMPP)

1. Start **Apache** in the XAMPP Control Panel.
2. Open http://localhost/Sarr_Select_Reg/
3. Per-computer settings live in `config/config.local.php`. On this PC,
   `app.debug` is true, which shows full error details on screen.
   It must also hold `security.secret`, a private random text (how to make one is in
   `config/config.local.example.php`); sign-in and registration need it.

## Command-line tasks

Run these from the project folder (`C:\xampp\htdocs\Sarr_Select_Reg`):

| Task | Command |
|---|---|
| Apply database migrations | `C:\xampp\php\php.exe tools\migrate.php run` |
| See which migrations are applied | `C:\xampp\php\php.exe tools\migrate.php status` |
| Run the automated tests | `C:\xampp\php\php.exe tests\run.php` |
| Look for mistakes in the code without running it (`../tests/StaticAnalysis/README.md`) | `C:\xampp\php\php.exe tests\StaticAnalysis\run.php` |
| Run the browser tests (needs Node.js; `../tests/Browser/README.md`) | `npm test` in `tests\Browser` |
| Create an account (e.g. the first Admin) | `C:\xampp\php\php.exe tools\create-user.php --name="Name" --email=address --role=admin` |

`create-user.php` prints a random temporary password once. Sign in with it,
then change it on the My account page. `--role` can be `grower` (the default),
`moderator` or `admin`.

> Save PHP files as UTF-8 **without** a byte-order mark (BOM). Windows PowerShell's
> `Set-Content` adds one, and PHP then refuses `declare(strict_types=1)`.

## Running it on Linux without PHP 8.4 (a cloud workspace)

Dan's PC (XAMPP) and the GitHub test run already have PHP 8.4 or newer. A Linux workspace that
has an older PHP (a cloud thread's image has 8.3, which stops at `Pdo\Sqlite` and at
`new Foo()->bar()`) can run the tests and the test site in PHP's official 8.4 container
instead, from the project folder:

```
docker run --rm -v "$PWD":/app -w /app php:8.4-cli php tests/run.php
docker run --rm -v "$PWD":/app -w /app php:8.4-cli php tools/migrate.php run
docker run --rm -v "$PWD":/app -w /app php:8.4-cli php tools/test-env.php beside
docker run --rm -it --network host -v "$PWD":/app -w /app php:8.4-cli php tools/test-env.php serve
```

A fresh clone needs `config/config.local.php` first (copy `config.local.example.php`, give it
a `security.secret`, and set `app.environment` to `'development'` and `app.debug` to `true`: the
example is written for a public host, D204), and `tools/seed-test-data.php` fills the test copy
when run with `-e SARRREG_TEST_SITE=1` after `docker run`. If Docker is installed but not
running, start it first with `sudo dockerd &`. `--network host`
lets a browser in the workspace open http://localhost:8081/, which "serve" listens on. That
image has no `gd`, so the photo tests (about 36) fail there and photos cannot be uploaded; the
GitHub run has `gd`. Nothing here is needed on the PC.

## The code on GitHub

The code is kept in Git, in the GitHub repository `mahlonslee/Sarr_Select_Reg` (DECISIONS.md,
D170). As of 2026-12-22:

- **The repository is public**, so anyone can read everything committed to it (D170 describes
  it as private, as it was when it was made). Never commit a password, a secret, a member's
  details or a copy of the data.
- **The automatic test run is on** (GitHub: Actions > Tests): every pull request, and every
  merge to `main`, runs the suite on PHP 8.4 and 8.5, for ten minutes at most. The browser tests
  and the code checks (`tests/StaticAnalysis/`) do not run there: run them yourself.

## Backups of the code

GitHub holds the code (see above). `.gitignore` leaves out the live data in `storage/` and
this computer's `config/config.local.php`, so GitHub does **not** hold the plant records or
photos: back those up as the next section says.

A dated copy of the whole project folder on the other disk, **`D:\Sarr_Select_Reg\`** and not C:,
also keeps those left-out files:

```powershell
robocopy C:\xampp\htdocs\Sarr_Select_Reg "D:\Sarr_Select_Reg\Archive\2026-12-05_phase1-done" /E
```

Name the folder `<date>_<reason>`. To restore, copy the folder back.

## Backups of the data (the database and the photos)

The records and the photos are backed up by their own tool, into `storage/backups/`:

| To do this | Run this (from the project folder) |
|---|---|
| Make a backup (it is verified at once) | `C:\xampp\php\php.exe tools\backup.php make` |
| List the backups, newest first | `C:\xampp\php\php.exe tools\backup.php list` |
| Verify the newest backup again | `C:\xampp\php\php.exe tools\backup.php verify` |
| Verify one backup | `C:\xampp\php\php.exe tools\backup.php verify 2026-12-08_151341` |

- **What a backup is:** a folder named after the date and time it was made, in UTC
  (`2026-12-08_151341` is 8 December 2026, 15:13:41 UTC). Inside: `database.sqlite` (the whole
  database), `photos\` (every photo file), `manifest.json` (a list of what the backup holds:
  the rows in each table, the size and fingerprint of each file) and `verify.json` (the
  result of the last check).
- **It is safe to make one while the site is in use.** The tool only reads the database and
  the photos; it writes nothing outside `storage/backups/`.
- **Verified** means: every file is there and unchanged, the database copy passes SQLite's
  own checks, each table holds the rows the manifest says, and both files of every photo in
  the database are there. If a backup **FAILED**, the tool says what is wrong; do not rely on
  that backup, make a new one.
- **"Photos are missing"** means the site itself has lost photo files, so a new backup fails
  too, and no older backup is deleted meanwhile. `tools\check-integrity.php` names each photo.
  Copy its two files back into `storage\photos\` from an older backup, or, when no backup has
  them, take the photo down on the site.
- **The newest 14 are kept** (`backups.keep` in `config/config.php`; set another number in
  `config/config.local.php`). Older ones are deleted only after a new backup has verified.
- **While the test copy is on** (`tools\test-env.php on`) the tool makes no backup and says
  so: switch the test copy off first.
- **From the site:** an Admin can do the same under **Admin > Backups**
  (`/admin/backups`): "Back up now", the list of backups with the result of each one's last
  check, and "Verify" beside each. A backup made there is written to the change log with who
  made it. With many photos it can take a few minutes; the page waits up to ten. If it stops
  with an error, the host cut it short: use `tools\backup.php make` instead. A backup cannot
  be downloaded, deleted or restored from the site, because it holds every member's email
  address and password fingerprint; fetch the folder from the host.
- **"Not finished" on that page** names a folder ending `.partial`: a backup that was cut
  off part-way. It is not a backup. Once no backup is running, delete that folder by hand.
- **These backups are on the same disk as the site.** They protect against a mistake or a
  damaged file, not against losing the PC or the host. `OFFSITE_BACKUPS.md` sets up a
  nightly backup on a host and a weekly, checked copy on another disk; neither is installed yet.
- **Restoring** is done by hand, never from the browser: follow `RESTORE_RUNBOOK.md` step
  by step. It says how to choose and verify a backup, what to copy where, what to check
  afterwards and what a restore does not bring back. It was rehearsed on 2026-12-08.

## What an Admin does on the site (Phase 8)

All under **Admin** in the menu, for Admins only:

- **Users** (`/admin/users`): roles, blocking, a **temporary password** for a member who is
  locked out (shown once; the member must choose their own at the next sign-in), and, while
  approval is on, the accounts **waiting for approval** with Approve and Decline.
- **Settings** (`/admin/settings`): the site name, the three Cultivar evidence guidelines,
  the Registered Cultivar approval rule, and **"New accounts wait for an Admin's approval"**
  (on unless an Admin switches it off; D202). Each change is checked and logged, and each setting
  has "Back to the default". Every other setting stays in `config\config.local.php`.
- **Change log** (`/admin/change-log`): who changed what and when, with filters. The history
  of one record is linked from that record's page (Moderators and Admins).
- **Backups** (`/admin/backups`): described above.

## Hosting (later)

On a web host, point the site's web root at `public/` if the host allows it.
Otherwise upload the whole folder and keep the root `.htaccess`. Set
`app.debug` to false and `app.base_url` to the site's address in `config/config.local.php`,
and give the host its own new `security.secret` there.
The full list, a draft for the owner to review, is `HOSTING_CHECKLIST.md`: what a host must
offer, the steps before launch in order, and what is not built yet.
