# Off-site backups: setting them up

The site makes its own backups (`README.md`, "Backups of the data"), but on the same disk as
the site. These two scripts add a schedule and a copy somewhere else.

| Script | Runs on | What it does |
|---|---|---|
| `tools/offsite/nightly-backup.sh` | the web host, every night | Makes a backup and checks it. Prints something only when there is a problem, which cron then emails. |
| `tools/offsite/copy-backups.ps1` | your PC, every week | Copies the newest backups to `D:\Sarr_Select_Reg\Backups\` and checks every file. |

The PC fetches; the host sends nothing and holds no password or key to the PC. **Nothing is
installed until you do the steps below.** Part A can be done now; Part B waits for a host.

A backup holds every member's email address and password fingerprint. Keep the D: folder to
yourself, and never put a backup in a shared or synced folder.

## Part A. Now: from C: to D: on this PC

Run the commands in PowerShell.

1. **Check that no photo is missing today.** A backup now fails when the site has lost a photo:
   ```
   cd C:\xampp\htdocs\Sarr_Select_Reg
   C:\xampp\php\php.exe tools\check-integrity.php
   ```
2. **Test the script on this PC** (made-up data in a temporary folder, about a minute). It
   must end with "0 failed":
   ```
   powershell -NoProfile -ExecutionPolicy Bypass -File tests\offsite\copy-backups.tests.ps1
   ```
3. **Make the settings file.** Its first part is already right for this PC:
   ```
   New-Item -ItemType Directory -Force D:\Sarr_Select_Reg\Backups
   Copy-Item tools\offsite\settings.example.psd1 D:\Sarr_Select_Reg\Backups\settings.psd1
   ```
4. **Run it once by hand.** `-MakeFirst` makes a new backup before copying. It must end with
   "Finished without a problem", and `D:\Sarr_Select_Reg\Backups\ThisPC\` then holds the copies:
   ```
   powershell -NoProfile -ExecutionPolicy Bypass -File tools\offsite\copy-backups.ps1 -From ThisPC -MakeFirst
   ```
5. **Schedule it.** The first task copies every Sunday at 10 AM. The second looks every day
   whether the newest copy is recent, so you hear of it when the first one stops running. Both
   run while you are signed in, and catch up when the PC was off:
   ```
   $script = 'C:\xampp\htdocs\Sarr_Select_Reg\tools\offsite\copy-backups.ps1'
   $run = "-NoProfile -WindowStyle Hidden -ExecutionPolicy Bypass -File `"$script`" -From ThisPC"
   $late = New-ScheduledTaskSettingsSet -StartWhenAvailable -AllowStartIfOnBatteries
   Register-ScheduledTask -TaskName 'Sarr backup copy (ThisPC)' -Settings $late `
       -Action (New-ScheduledTaskAction -Execute powershell.exe -Argument "$run -MakeFirst") `
       -Trigger (New-ScheduledTaskTrigger -Weekly -DaysOfWeek Sunday -At 10am)
   Register-ScheduledTask -TaskName 'Sarr backup check (ThisPC)' -Settings $late `
       -Action (New-ScheduledTaskAction -Execute powershell.exe -Argument "$run -CheckOnly") `
       -Trigger (New-ScheduledTaskTrigger -Daily -At 11am)
   ```
   Try it: `Start-ScheduledTask 'Sarr backup copy (ThisPC)'`, then read the end of
   `D:\Sarr_Select_Reg\Backups\log.txt`.

C: and D: are in the same PC. This protects against a failed C: disk, not against theft or fire.
Copy the newest folder to a USB disk kept elsewhere now and then.

## Part B. When there is a host

### B1. The nightly backup

1. Upload `tools/backup.php`, `tools/check-integrity.php` and `tools/offsite/nightly-backup.sh`
   with the site.
2. Each backup is a full copy of all photos. So that they fit, keep three on the host, in its
   `config/config.local.php`: `'backups' => ['keep' => 3],`
3. Over SSH, find the PHP 8.4 (or newer) the site runs on. The launch plan expects
   `/usr/local/php84/bin/php` on DreamHost; `<that path> -v` must say "(cli)".
4. Run it once by hand. **It prints nothing when all went well:**
   ```
   PHP=/usr/local/php84/bin/php bash ~/<site-folder>/tools/offsite/nightly-backup.sh
   tail ~/<site-folder>/storage/logs/backup.log
   ```
5. Add the first of those two lines as a cron job in the host's panel
   ([DreamHost's page](https://help.dreamhost.com/hc/en-us/articles/215088668)), every night at
   3:15 AM, with your email address for its output. **An email from it means a problem.**
6. Check that the email arrives: put a wrong PHP path in the job for one night.

### B2. The weekly fetch

1. **Make a key for this job only,** on the PC. Leave the passphrase empty, or the task cannot
   use it while you are away:
   ```
   ssh-keygen -t ed25519 -f $HOME\.ssh\sarr_backup
   ```
2. **Put the public half on the host.** Add one line to `~/.ssh/authorized_keys` there: the text
   below, a space, and then the one line in `sarr_backup.pub`:
   ```
   restrict,command="internal-sftp -R"
   ```
   With it the key can only read files, never change or delete any. It can read everything that
   host user can, so treat the file `sarr_backup` like a password. It stays on the PC.
3. **Meet the host once,** and compare the fingerprint it shows with the one in the host's panel
   or help pages before typing "yes". The script refuses a host it does not know:
   ```
   sftp -i $HOME\.ssh\sarr_backup <user>@<address>
   ```
   Then try `ls <site-folder>/storage/backups`, and `mkdir test`, which must be refused. If the
   sign-in itself is refused, the host may not allow the line of step 2: ask its support, rather
   than leaving the line out.
4. **Fill in the `Host` part** of `D:\Sarr_Select_Reg\Backups\settings.psd1`.
5. **Run it once by hand,** then schedule it as in step A5, with `ThisPC` changed to `Host`
   everywhere and without `-MakeFirst`:
   ```
   powershell -NoProfile -ExecutionPolicy Bypass -File tools\offsite\copy-backups.ps1 -From Host
   ```
6. When the host is the live site, remove the two `ThisPC` tasks (`Unregister-ScheduledTask`).

## When there is a problem

You see it as a note on the Desktop, **"BACKUP PROBLEM - Sarr Select Reg"**, or an email from the
host. While a problem lasts no old copy on D: is deleted. The Desktop note goes away after the
next good copying run.

| It says | What to do |
|---|---|
| Photos are missing | The site has lost photo files. `README.md`, "Backups of the data", says how to put them back. |
| "... holds 5 photo files, and ... held 20" | Something large was removed. If it was not you, the older copy holds it: `RESTORE_RUNBOOK.md`. If it was, move the older folders out, for example to `D:\Sarr_Select_Reg\Archive\`. |
| No longer being made there | Look at the host's cron job and at `storage/logs/backup.log`. |
| The copying has stopped | Open Task Scheduler and look at the last result of "Sarr backup copy". |
| The copy did not pass its check | Usually a broken connection. Run it again; if it repeats, verify the backup at the source (`tools/backup.php verify`). |
| The copy made earlier is damaged now | Move that folder away and run it again. If it happens twice, suspect the D: disk. |
| sftp ended with code 255 | The host did not answer, or refused the key. Do step B2.3 by hand to see which. |

Nothing can tell you when both tasks are gone. Once a month, look at the date of the newest
folder on D:.

## Getting the data back from D:

Copy the whole dated folder into the site's `storage\backups\` and follow `RESTORE_RUNBOOK.md`
from section 3. Once a year, restore one into a spare folder to see that it works.

## What has been tested

On 2026-12-22, on Linux with made-up data, `tests/offsite/`: the nightly script with the site's
real backup tool; fetching from a real SFTP server with a read-only key; the C: to D: copy;
restoring a fetched copy; and the failures in the table above. **Not tested:** anything on
Windows (Windows PowerShell 5.1, its own `sftp`, Task Scheduler, the Desktop note), a real cron
job and its email, and DreamHost itself. Steps A2, A4, B1.4 to B1.6 and B2.3 to B2.5 are those tests.
