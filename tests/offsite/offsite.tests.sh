#!/usr/bin/env bash
#
# Tests of the nightly backup and of fetching it from a host, from start to end:
# a copy of the site with made-up photos, tools/offsite/nightly-backup.sh, a real
# SFTP server on this computer, and tools/offsite/copy-backups.ps1 -From Host.
#
#   PHP=/path/to/php PWSH=/path/to/pwsh tests/offsite/offsite.tests.sh
#
# For Linux, as root, with an OpenSSH server installed (it is started on port 2229 for
# these tests only). Needs PHP 8.4 or newer and PowerShell 7. Everything is written to a
# new temporary folder; the site's own storage/ and ~/.ssh are not touched.

set -u
php="${PHP:-php}"
pwsh="${PWSH:-pwsh}"
repo="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
work="$(mktemp -d)"
site="$work/site"
backups="$site/storage/backups"
copies="$work/copies/Host"
note="$work/BACKUP PROBLEM - Sarr Select Reg (Host).txt"
passed=0
failed=0
trap 'kill "$(cat "$work/sshd.pid" 2> /dev/null)" 2> /dev/null; rm -rf "$work"' EXIT

check() { # check <what> <command...>
    local what="$1"; shift
    if "$@"; then passed=$((passed + 1)); else failed=$((failed + 1)); printf 'FAIL  %s\n%s\n' "$what" "$output"; fi
}
says() { [[ "$output" == *"$1"* ]]; }
ended() { [ "$code" -eq "$1" ]; }
count() { [ "$(find "$1" -maxdepth 1 -name '20*' | wc -l)" -eq "$2" ]; }
sql() { "$php" -r '$d = new PDO("sqlite:" . $argv[1]); $d->setAttribute(3, 2); $d->exec($argv[2]);' "$site/storage/database/registry.sqlite" "$1"; }
nightly() { output="$(PHP="$php" bash "$site/tools/offsite/nightly-backup.sh" 2>&1)"; code=$?; }
fetch() {
    output="$(PATH="$work/bin:$PATH" "$pwsh" -NoProfile -File "$repo/tools/offsite/copy-backups.ps1" \
        -From Host -Settings "$work/settings.psd1" -NoteFolder "$work" 2>&1)"
    code=$?
}

# ---- A small site with two photos ---------------------------------------------

mkdir -p "$site/storage/database" "$site/storage/photos"
cp -r "$repo"/{bootstrap.php,config,database,src,tools} "$site"
rm -f "$site/config/config.local.php"
cat > "$site/config/config.local.php" << EOF
<?php return ['app' => ['environment' => 'production', 'debug' => false], 'backups' => ['keep' => 3],
    'security' => ['secret' => '$(od -An -N32 -tx1 /dev/urandom | tr -d ' \n')']];
EOF
"$php" "$site/tools/migrate.php" run > /dev/null || exit 1
sql "INSERT INTO users (id, display_name, email, password_hash, created_at) VALUES (1, 'Test', 'test@example.org', 'x', '2026-01-01 00:00:00')"
for name in "$(printf 'a%.0s' {1..32})" "$(printf 'b%.0s' {1..32})"; do
    sql "INSERT INTO photos (entity_type, entity_id, file_name, width, height, uploaded_by, created_at)
         VALUES ('growout', 1, '$name', 1, 1, 1, '2026-01-01 00:00:00')"
    head -c 300000 /dev/urandom > "$site/storage/photos/$name.jpg"
    head -c 20000 /dev/urandom > "$site/storage/photos/${name}_thumb.jpg"
done

# ---- The nightly backup --------------------------------------------------------

nightly
check 'a good night ends with 0' ended 0
check 'a good night prints nothing, so cron sends no email' [ -z "$output" ]
check 'a backup was made' count "$backups" 1
check 'the log names it' grep -q "Good backup: $(ls "$backups")" "$site/storage/logs/backup.log"
good="$(ls "$backups")"

mv "$site/storage/photos" "$site/storage/photos-gone"
sleep 1; nightly
check 'missing photos end with 1' ended 1
check 'and are explained' says 'Photos are missing: the database needs 4 photo files and 4 of them'
check 'the good backup is still there' [ -d "$backups/$good" ]
mv "$site/storage/photos-gone" "$site/storage/photos"
rm -rf "${backups:?}/$(ls "$backups" | tail -1)"

real_php="$php"; php=/no/such/php; nightly; php="$real_php"
check 'a wrong PHP path ends with 1' ended 1
# As a host whose "php" is not the command-line one: it says so and ends with 0.
printf '#!/bin/sh\necho "Run this from the command line."\n' > "$work/web-php"; chmod +x "$work/web-php"
php="$work/web-php"; nightly; php="$real_php"
check 'the wrong kind of PHP ends with 1' ended 1
check 'and is explained' says 'without making a backup'

exec 8> "$site/storage/logs/backup.lock"; flock 8
nightly
check 'a second run at the same time ends with 1' ended 1
flock -u 8

mkdir "$backups/2026-01-01_000000.partial"; touch -d '3 days ago' "$backups/2026-01-01_000000.partial"
sleep 1; nightly
check 'a cut-off backup is reported' says 'Delete these folders by hand'
rmdir "$backups/2026-01-01_000000.partial"

for _ in 1 2 3; do sleep 1; nightly; done
check 'only the newest 3 are kept' count "$backups" 3

# ---- The PC's own site: make a backup, then copy it ------------------------------

cat > "$work/pc.psd1" << EOF
@{ BackupFolder = '$work/copies'; Keep = 3
   ThisPC = @{ SiteFolder = '$site'; Php = '$php'; Newest = 3; MaxAgeDays = 8 } }
EOF
before="$(ls "$backups" | tail -1)"
sleep 1
output="$("$pwsh" -NoProfile -File "$repo/tools/offsite/copy-backups.ps1" -From ThisPC -MakeFirst -Settings "$work/pc.psd1" -NoteFolder "$work" 2>&1)"; code=$?
check '-MakeFirst ends with 0' ended 0
check 'the site made a new backup' [ "$(ls "$backups" | tail -1)" != "$before" ]
check 'and the copies are the same as the backups' diff -r -x running.lock "$backups" "$work/copies/ThisPC"

# ---- Fetching it over SFTP -----------------------------------------------------

mkdir -p "$work/bin" /run/sshd
ssh-keygen -q -t ed25519 -N '' -f "$work/host_key"
ssh-keygen -q -t ed25519 -N '' -f "$work/pc_key"
# The line the guide puts on the host: this key can read files over SFTP and nothing else.
printf 'restrict,command="internal-sftp -R" %s\n' "$(cat "$work/pc_key.pub")" > "$work/authorized_keys"
printf '[127.0.0.1]:2229 %s\n' "$(cut -d' ' -f1,2 "$work/host_key.pub")" > "$work/known_hosts"
"$(command -v sshd || echo /usr/sbin/sshd)" -f /dev/null -p 2229 -h "$work/host_key" -E "$work/sshd.log" \
    -o ListenAddress=127.0.0.1 -o AuthorizedKeysFile="$work/authorized_keys" -o PidFile="$work/sshd.pid" \
    -o StrictModes=no -o PasswordAuthentication=no -o PermitRootLogin=yes \
    -o Subsystem='sftp /usr/lib/openssh/sftp-server' || exit 1
# The PC's sftp, with the known hosts of these tests in place of ~/.ssh/known_hosts.
printf '#!/bin/sh\nexec %s -o UserKnownHostsFile="%s" "$@"\n' "$(command -v sftp)" "$work/known_hosts" > "$work/bin/sftp"
chmod +x "$work/bin/sftp"
cat > "$work/settings.psd1" << EOF
@{ BackupFolder = '$work/copies'; Keep = 2
   Host = @{ Address = '127.0.0.1'; Port = 2229; User = '$(id -un)'; RemoteFolder = '$backups'
             KeyFile = '$work/pc_key'; Newest = 1; MaxAgeDays = 2 } }
EOF

newest="$(ls "$backups" | tail -1)"
fetch
check 'a fetch ends with 0' ended 0
check 'the newest backup is on the PC, and only that one' [ "$(find "$copies" -maxdepth 1 -name '20*' -printf '%f')" = "$newest" ]
check 'it is the same as on the host' diff -r "$backups/$newest" "$copies/$newest"
check 'nothing else is left behind' [ -z "$(find "$copies" -name '*.partial')" ]

mkdir "$work/pc-site"; cp -r "$site"/{bootstrap.php,config,src,tools} "$work/pc-site"
mkdir -p "$work/pc-site/storage"; cp -r "$copies" "$work/pc-site/storage/backups"
output="$("$php" "$work/pc-site/tools/backup.php" restore "$newest" --to="$work/restored" 2>&1)"; code=$?
check 'the fetched copy can be restored' ended 0
check 'with the photos' diff -r "$site/storage/photos" "$work/restored/photos"

printf 'x' >> "$backups/$newest/photos/$(ls "$backups/$newest/photos" | head -1)"
rm -rf "${copies:?}/$newest"
fetch
check 'a backup damaged on the host ends with 1' ended 1
check 'it is not kept' count "$copies" 0
check 'and there is a note' [ -f "$note" ]
rm -rf "${backups:?}/$newest"

fetch
check 'the next good one ends with 0' ended 0
check 'and the note is gone' [ ! -f "$note" ]

kept="$(find "$copies" -maxdepth 1 -name '20*' -printf '%f')"
ssh-keygen -q -t ed25519 -N '' -f "$work/other_key"
printf '[127.0.0.1]:2229 %s\n' "$(cut -d' ' -f1,2 "$work/other_key.pub")" > "$work/known_hosts.new"
cp "$work/known_hosts" "$work/known_hosts.good"; mv "$work/known_hosts.new" "$work/known_hosts"
fetch
check 'a host that is not the known one is refused' ended 1
mv "$work/known_hosts.good" "$work/known_hosts"

output="$(printf 'put %s %s/intruder\nrm %s/*/manifest.json\n' "$work/web-php" "$backups" "$backups" |
    "$work/bin/sftp" -P 2229 -i "$work/pc_key" "$(id -un)@127.0.0.1" 2>&1)"
check 'the PC key cannot write on the host' [ ! -e "$backups/intruder" ]
check 'nor delete there' [ -f "$backups/$(ls "$backups" | tail -1)/manifest.json" ]
output="$(ssh -o UserKnownHostsFile="$work/known_hosts" -o BatchMode=yes -p 2229 -i "$work/pc_key" "$(id -un)@127.0.0.1" "touch $work/ran" 2>&1 < /dev/null)"
check 'nor run a command there' [ ! -e "$work/ran" ]

kill "$(cat "$work/sshd.pid")"; sleep 0.5
fetch
check 'a host that does not answer ends with 1' ended 1
check 'and the copy on the PC stays' [ -d "$copies/$kept" ]

printf '%s passed, %s failed.\n' "$passed" "$failed"
[ "$failed" -eq 0 ]
