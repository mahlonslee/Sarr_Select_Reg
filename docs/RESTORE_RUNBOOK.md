# Restore runbook: bringing the data back from a backup

How to put the database and the photos back from one of the backups made by
`tools\backup.php` or Admin > Backups. Written 2026-12-08 after a rehearsal (section 7).
What a backup is and how it is made: `README.md`, "Backups of the data".

**A restore replaces every record and photo on the site with those of the backup.** It is
done at the computer or host, never from the browser (D141). `tools\backup.php restore`
(added 2026-12-10) prepares and checks the restored files in a folder outside the site; putting
them in place stays a step done by hand. Read the whole page once before starting.

## 1. When to restore

- The database is damaged (pages fail with a database error, or a backup made now fails its
  check with an integrity message).
- Records or photos were deleted or changed by mistake, on a scale too big to mend by hand.
- The site moves to a new computer or host, or the disk was lost.

Not for one wrong record: mend that on the site. A restore takes everything back to the
moment of the backup.

## 2. What a restore does not bring back

- **Anything done after the backup was made:** records, photos, votes, new accounts, password
  changes, settings changed on Admin > Settings. An account approved after the backup waits
  again; a temporary password issued after it no longer works.
- **The code.** A backup holds only data. The code is in the dated copies of the whole
  folder (`C:\xampp\Sarr_Select_Reg_backups\<date>_<reason>`).
- **The config files** (`config\config.local.php`, with the site's secret). They are in the
  dated folder copies, not in a backup. Keep a copy of the host's `config.local.php`
  somewhere safe; without the secret every member is signed out, nothing worse.
- **The logs** in `storage\logs\`.

The backup does bring back the settings saved on the settings page and which accounts are
approved, waiting, declined or blocked, as they were at the backup.

## 3. Choose a backup and verify it first

```
cd C:\xampp\htdocs\Sarr_Select_Reg
C:\xampp\php\php.exe tools\backup.php list
C:\xampp\php\php.exe tools\backup.php verify 2026-12-08_165449
```

Take the newest backup made **before** the trouble, and go on only if verify says
"Verified". A backup fetched from somewhere else is first copied, as its whole folder, into
`storage\backups\` and then verified the same way. `manifest.json` in the folder says which
migration the database had reached (`last_migration`) and how many rows each table holds.

## 4. The steps on this PC

`<backup>` is the backup's folder name. Run the commands in PowerShell.

0. **Restore the backup into a folder outside the site**, while the site still runs:
   ```
   cd C:\xampp\htdocs\Sarr_Select_Reg
   C:\xampp\php\php.exe tools\backup.php restore <backup> --to=C:\xampp\Sarr_Select_Reg_restore\<backup>
   ```
   It verifies the backup first, copies its database to `database\registry.sqlite` and its
   photos to `photos\` in that folder, and checks the copies (the number of files, every
   file's fingerprint, and that the database opens with the right row counts). Go on only
   when it ends with "Checked: every file matches the backup". It refuses a folder that is
   not empty or that is inside the site, so it can never write over the live data.
   `<restore>` below is that folder.
1. **Stop the site:** stop Apache in the XAMPP Control Panel. Nobody may use the site during
   a restore. The test copy must be off (`C:\xampp\php\php.exe tools\test-env.php off`).
2. **Keep what is there now**, even if it is damaged, by copying the whole folder:
   ```
   robocopy C:\xampp\htdocs\Sarr_Select_Reg "C:\xampp\Sarr_Select_Reg_backups\<date>_before-restore" /E
   ```
3. **Remove the old database and its two helper files.** All three, or SQLite may mix the
   old helper files into the restored database:
   ```
   cd C:\xampp\htdocs\Sarr_Select_Reg
   Remove-Item storage\database\registry.sqlite, storage\database\registry.sqlite-wal, storage\database\registry.sqlite-shm -ErrorAction SilentlyContinue
   ```
4. **Put the restored database in its place:**
   ```
   Copy-Item <restore>\database\registry.sqlite storage\database\registry.sqlite
   ```
5. **Replace the photos.** `/MIR` makes `storage\photos` hold exactly the backup's files and
   removes any other file there; check the two paths before pressing Enter:
   ```
   robocopy <restore>\photos storage\photos /MIR
   ```
6. **End every sign-in:** `Remove-Item storage\sessions\sess_*`. Section 5 says why.
7. **Bring the database up to the code:** `C:\xampp\php\php.exe tools\migrate.php run`. It says
   there is nothing to do when the backup is as new as the code. (If the code is *older*
   than the backup, take the code from a newer folder copy first.)
8. **Start Apache** and do the checks of section 6.

If a step goes wrong, the copy of step 2 is the way back: copy its `storage\database` and
`storage\photos` over the site's. When the checks of section 6 pass, the `<restore>` folder can
be deleted.

## 5. The steps on a host

The same steps, with the host's tools. Differences:

- **Stop the site** with the host's maintenance switch, or by renaming `public\index.php`
  for the length of the restore (every page then fails, which is the point). **Reload the home page
  until it fails before you go on:** PHP keeps the file in memory, and in the rehearsal the site
  answered as usual for about 2.5 more seconds. A host may keep it longer.
- **A new or empty host:** put the code and `config\config.local.php` there first
  (`HOSTING_CHECKLIST.md` section 2), then upload the backup's whole folder into
  `storage/backups/`, verify it there, and follow steps 3 to 8. `storage/database/`,
  `storage/photos/` and `storage/logs/` must exist and be writable by the web server.
- With a command line (SSH): `php tools/backup.php restore <backup> --to=$HOME/restore-<backup>`
  (a folder outside the site), then `rm -f storage/database/registry.sqlite*`,
  `cp $HOME/restore-<backup>/database/registry.sqlite storage/database/registry.sqlite`,
  `rsync -a --delete $HOME/restore-<backup>/photos/ storage/photos/`,
  `php tools/migrate.php run`. Rehearsed on Linux 2026-12-22 (section 7).
- **Then end every sign-in, before the site is opened again:**
  `find storage/sessions -name 'sess_*' -delete`. A sign-in is kept by the account's number. After a
  restore that number can belong to someone else, and an old sign-in then opens that person's
  account: in the rehearsal it opened an Admin's.
- The restored copy needs as much disk space again as the backup; delete it when section 6 passes.
- Without a command line: skip step 0 and do steps 3 to 5, taking the files straight from
  `storage/backups/<backup>/` (`database.sqlite` becomes `registry.sqlite`), in the host's
  file manager or over SFTP, and check the result on Admin > Backups ("Verify" on the backup you used still passes) and with
  section 6. Migrations then need the host's way of running a PHP command.
- Check the owner of the restored files: they must belong to the user the web server runs as.

## 6. Check afterwards

1. The home page, the plant list, one plant's page and one photo open.
2. Sign in as an Admin. Admin > Backups lists the backups; Admin > Change log ends at the
   time of the backup.
3. The numbers agree with the backup: the plant count on the site against `"plants"` in
   `manifest.json`, and the number of files in `storage\photos` against the backup's
   "photo files".
4. **Make a new backup at once** (`tools\backup.php make`): it verifies the restored data and
   starts a clean line of backups.
5. Tell the members what was lost: everything entered after the time of the backup.

## 7. Rehearsals

**2026-12-08 (Phase 8 step 6), on this PC, into a scratch folder; the real site was not
touched.**

- Backup `2026-12-08_165449` made and verified: 4.8 MB, 20 photo files, 71 rows in 24
  tables, database at `0033_add_account_approval.sql`, 0.1 seconds.
- A copy of the code and config, without `storage\database`, `storage\photos`,
  `storage\backups` and `storage\logs`, was put in
  `C:\xampp\Sarr_Select_Reg_backups\2026-12-08_restore-rehearsal\site`. The backup's folder
  was copied into its `storage\backups\` and verified there with the copy's own tool:
  "Verified". Steps 4 and 5 were then done as written (step 5 without `/MIR`, into an empty
  folder).
- Served with PHP's own web server on port 8097 (`router.php` in that folder), under the
  same address prefix as the real site: `/`, `/plants`, `/sign-in`, `/plants/SARR-000001`,
  the thumbnail `/photos/10/thumb` (a JPEG of 51,784 bytes) and the style sheet all answered
  200; `/admin/backups` sent a signed-out visitor to sign in, as it should.
- `check-counts.php` in that folder compared the restored database with the manifest: all 24
  tables match (71 rows). 20 photo files restored. The server was stopped afterwards.
- **Not rehearsed:** steps 1 to 3 and 6 on the real site (stopping Apache, removing a live
  database and its helper files, `/MIR` over a full photo folder), signing in on the
  restored copy, and everything in section 5. Rehearse again on the host before launch
  (`HOSTING_CHECKLIST.md` section 3) and add a dated note here.

**2026-12-10 (job 5a), on this PC, `tools\backup.php restore` into a scratch folder; the real
site was not touched.**

- `restore 2026-12-11_014855 --to=<scratch folder>` verified the backup, restored 21 of 21
  files (20 photo files and the database, at `0045_create_correction_suggestions.sql`) and
  reported "Checked". Run again into the same, now full, folder it refused ("is not empty").
  Targets inside the site folder (`storage\x`, and the site folder written with `..` and in
  other letters) were refused before anything was written. The scratch folder was deleted.
- **Not rehearsed:** steps 1 to 7 with the restored folder; they are the same as before,
  with `<restore>` in place of `storage\backups\<backup>`.

**2026-12-22, section 5 on Linux, in a cloud container laid out like shared hosting (Apache 2.4,
PHP-FPM 8.4), made-up data; not a real host, and the real site was not touched.**

- A backup of 10,000 plants and 100,128 photo files (651 MB) was made on one copy of the site, taken to
  a second one that already had its own database, verified there, and put in place with the commands
  of section 5 as written. The site worked, and the plants and photo files matched the manifest.
- Seconds taken: backup and check 11.5, restore and check 10.8, putting the photos in place 7.1. A real
  host will be slower. A backup made while 30 people used the site took 40.4 and verified.
- Found and added above: the site stays open for a moment after the rename, and old sign-ins must be
  ended. `tools/backup.php` was missing from the upload list (`HOSTING_CHECKLIST.md` 2.4).
- **Not rehearsed:** a real host, SFTP, the host's maintenance switch, and a host with no command line.
