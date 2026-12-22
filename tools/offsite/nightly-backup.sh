#!/usr/bin/env bash
#
# The nightly backup on the web host, run by cron. Set-up: docs/OFFSITE_BACKUPS.md.
#
# It runs "tools/backup.php make", which copies the database and the photos into
# storage/backups, checks the copy, and removes old backups only when the new one
# passed (the newest good one is never removed). This script adds what cron needs:
#
#   - it says nothing when all went well, and prints what went wrong otherwise.
#     Cron emails whatever is printed, so an email means a problem;
#   - it does not trust the exit code alone: the new backup must be on the disk
#     with a passed check;
#   - it never runs twice at once, and it reports backups that were cut off;
#   - it adds each run to storage/logs/backup.log.
#
# It holds no password and sends nothing anywhere: the PC fetches the copies.
#
# Usage, as a cron line (3:15 every night):
#   15 3 * * * PHP=/path/to/php bash /home/<user>/<site>/tools/offsite/nightly-backup.sh
#
# PHP is the PHP the site runs on, 8.4 or newer; "php" when it is not given.
# Exits with 0 when a good backup was made, 1 otherwise.

set -u -o pipefail

php="${PHP:-php}"
site="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)" || exit 1
backups="$site/storage/backups"
log="$site/storage/logs/backup.log"

# Print a problem (cron emails it), with what the backup tool said, and stop.
fail() {
    local message
    message="$(date -u '+%Y-%m-%d %H:%M:%S') UTC  BACKUP PROBLEM on $(hostname): $1"
    printf '%s\n' "$message" "${output:-}" >> "$log"
    printf '%s\n' "$message" "${output:-}" "Site folder: $site"
    exit 1
}

output=''
mkdir -p "$site/storage/logs" "$backups" || fail 'the log or backups folder could not be made.'

# The lock is let go by the system when this script ends, however it ends.
exec 9> "$site/storage/logs/backup.lock" || fail 'the lock file could not be opened.'
flock --nonblock 9 || fail 'the backup of an earlier night is still running, so none was started.'

output="$(cd "$site" && "$php" tools/backup.php make 2>&1)"
exitCode=$?
[ "$exitCode" -eq 0 ] || fail "the backup tool ended with code $exitCode."

# Some hosts' "php" is not the command-line one: the tool then stops at once, with code 0.
name="$(printf '%s\n' "$output" | sed -n 's/^Backup \([0-9_-]*\) made in .*/\1/p')"
[ -n "$name" ] || fail 'the backup tool ended without making a backup. Is PHP= the command-line PHP?'
grep -q '"ok": true' "$backups/$name/verify.json" 2> /dev/null || fail "backup $name has no passed check."

# A backup that was cut off leaves a .partial folder, which takes up space until a person deletes it.
cutOff="$(find "$backups" -maxdepth 1 -name '*.partial' -mmin +1440)"
[ -z "$cutOff" ] || fail "backup $name was made and is good, but older ones were cut off. Delete these folders by hand: $cutOff"

printf '%s\n' "$(date -u '+%Y-%m-%d %H:%M:%S') UTC  Good backup: $name" "$output" >> "$log"
