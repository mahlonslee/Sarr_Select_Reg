<#
.SYNOPSIS
    Copies the site's backups to another disk of this PC, and checks each copy.

.DESCRIPTION
    Set-up, the scheduled task and what to do about a problem: docs\OFFSITE_BACKUPS.md.

    -From Host    fetches the newest backup from the web host over SFTP (weekly).
    -From ThisPC  copies the backups of the site on this PC from C: to the backup disk.
    -CheckOnly    copies nothing; reports a problem when the newest copy is too old. It
                  catches the case where the copying itself has stopped running.

    A backup is one folder, as tools\backup.php makes it (src\Backups\BackupService.php).
    Rules:
    - Only a backup that passed its own check at the source is copied.
    - It is copied into a folder ending ".partial", compared file by file with the
      fingerprints in its manifest.json, and only then given its real name. So every
      folder with a date for a name is a copy that passed.
    - Copies past the newest Keep are deleted only at the end of a run with no problem.
      The copy that this run found good is never deleted.
    - A backup holding far fewer photos or plants than an earlier copy is kept but
      reported, and nothing is deleted while that lasts.
    - A problem gives exit code 1, a line in log.txt, and a note on the Desktop, which the
      next run without a problem removes.

    The source is only read (with -MakeFirst, the site's own tool adds a backup to it).
    Works in Windows PowerShell 5.1 and needs only what Windows and XAMPP bring.

.EXAMPLE
    powershell -NoProfile -ExecutionPolicy Bypass -File copy-backups.ps1 -From ThisPC -MakeFirst
#>
param(
    [Parameter(Mandatory)] [ValidateSet('Host', 'ThisPC')] [string] $From,
    [string] $Settings = 'D:\Sarr_Select_Reg\Backups\settings.psd1',
    # ThisPC only: have the site make a new backup before copying.
    [switch] $MakeFirst,
    [switch] $CheckOnly,
    # Where the note about a problem goes.
    [string] $NoteFolder = [Environment]::GetFolderPath('Desktop')
)

Set-StrictMode -Version 2
$ErrorActionPreference = 'Stop'

# A backup's name: the UTC time it was made (Backup::NAME_FORMAT in the site's code).
$NamePattern = '\A\d{4}-\d{2}-\d{2}_\d{6}\z'
# A backup with less than this share of the photos or plants of an earlier copy is reported.
$ShrinkLimit = 0.9

$problems = New-Object System.Collections.Generic.List[string]

# ---- Small helpers -----------------------------------------------------------

function Write-Log([string] $Text) {
    Write-Host $Text
    if ($script:logFile) {
        Add-Content -LiteralPath $script:logFile -Encoding UTF8 -Value ('{0:yyyy-MM-dd HH:mm:ss}  {1,-6}  {2}' -f (Get-Date), $From, $Text)
    }
}

function Add-Problem([string] $Text) {
    $problems.Add($Text)
    Write-Log "PROBLEM: $Text"
}

# Run a program; returns its output as lines and throws when it reports a failure.
function Invoke-Program([string] $Program, [string[]] $Arguments) {
    # In PowerShell 5.1, a program's error text would stop the script under 'Stop'.
    $ErrorActionPreference = 'Continue'
    $output = @(& $Program @Arguments 2>&1 | ForEach-Object { "$_" })
    if ($LASTEXITCODE -ne 0) {
        throw "$(Split-Path $Program -Leaf) ended with code ${LASTEXITCODE}: $($output -join ' ')"
    }
    return $output
}

function Get-AgeInDays([string] $Name) {
    $culture = [Globalization.CultureInfo]::InvariantCulture
    return ([DateTime]::UtcNow - [DateTime]::ParseExact($Name, 'yyyy-MM-dd_HHmmss', $culture)).TotalDays
}

# The names of the backups in a folder on this PC, newest first.
function Get-BackupNames([string] $Folder) {
    return @(Get-ChildItem -LiteralPath $Folder -Directory | Where-Object { $_.Name -match $NamePattern } |
        ForEach-Object { $_.Name } | Sort-Object -Descending)
}

# ---- The two sources ---------------------------------------------------------
# Each has three functions: list the names, fetch one file, fetch one whole backup.

function Get-ThisPCNames { return Get-BackupNames $source.Folder }

function Copy-ThisPCFile([string] $RemotePath, [string] $Into) {
    Copy-Item -LiteralPath (Join-Path $source.Folder $RemotePath) -Destination $Into
}

function Copy-ThisPCBackup([string] $Name, [string] $Into) {
    Copy-Item -LiteralPath (Join-Path $source.Folder $Name) -Destination $Into -Recurse
}

# Run SFTP commands on the host, with $Into as the folder files arrive in.
function Invoke-Sftp([string[]] $Commands, [string] $Into) {
    # The commands go through a file: text piped to a program gets Windows line ends.
    $batch = Join-Path $target 'sftp-commands.partial'
    [IO.File]::WriteAllText($batch, ($Commands -join "`n") + "`n")
    Push-Location -LiteralPath $Into
    try {
        return Invoke-Program 'sftp' @(
            '-b', $batch, '-P', "$($source.Port)", '-i', $source.KeyFile,
            '-o', 'IdentitiesOnly=yes',
            # Never accept an unknown or changed host by itself: Dan's first sign-in by hand stores its key.
            '-o', 'StrictHostKeyChecking=yes',
            '-o', 'ConnectTimeout=30', '-o', 'ServerAliveInterval=30',
            "$($source.User)@$($source.Address)")
    } finally {
        Pop-Location
        Remove-Item -LiteralPath $batch
    }
}

function Get-HostNames {
    return @(Invoke-Sftp @("ls -1 `"$($source.RemoteFolder)`"") $target |
        ForEach-Object { ($_.Trim() -split '/')[-1] } | Where-Object { $_ -match $NamePattern } | Sort-Object -Descending)
}

function Copy-HostFile([string] $RemotePath, [string] $Into) {
    [void] (Invoke-Sftp @("get `"$($source.RemoteFolder)/$RemotePath`"") $Into)
}

function Copy-HostBackup([string] $Name, [string] $Into) {
    [void] (Invoke-Sftp @("get -r `"$($source.RemoteFolder)/$Name`"") $Into)
}

# ---- Checking ----------------------------------------------------------------

# Did the backup pass the site's own check at the source? No verify.json: still being made, or never checked.
function Test-PassedAtSource([string] $Name) {
    $folder = Join-Path $target 'verify.partial'
    Remove-Partial $folder
    [void] (New-Item -ItemType Directory -Path $folder)
    try {
        & "Copy-${From}File" "$Name/verify.json" $folder
        $result = Get-Content -LiteralPath (Join-Path $folder 'verify.json') -Raw | ConvertFrom-Json
        return $result.ok -eq $true
    } catch {
        Write-Log "The check result of $Name could not be read: $($_.Exception.Message)"
        return $false
    } finally {
        Remove-Partial $folder
    }
}

function Read-Manifest([string] $Folder) {
    return Get-Content -LiteralPath (Join-Path $Folder 'manifest.json') -Raw | ConvertFrom-Json
}

# Compare a copy with its manifest: every file there, none extra, every SHA-256 fingerprint right.
# The site's own check opened the database already; the same fingerprint means the same database.
function Get-CopyProblems([string] $Folder) {
    $found = New-Object System.Collections.Generic.List[string]
    $listed = @{}
    foreach ($entry in (Read-Manifest $Folder).files.PSObject.Properties) {
        $listed[$entry.Name] = $true
        # The names come from the source: never follow one out of the folder.
        if ($entry.Name -notmatch '\A(database\.sqlite|photos/[^/\\:]+)\z') {
            $found.Add("the manifest lists a file that does not belong in a backup: $($entry.Name)")
            continue
        }
        $path = Join-Path $Folder $entry.Name
        if (-not (Test-Path -LiteralPath $path -PathType Leaf)) {
            $found.Add("$($entry.Name) is missing")
        } elseif ((Get-FileHash -LiteralPath $path -Algorithm SHA256).Hash -ne $entry.Value.sha256) {
            $found.Add("$($entry.Name) differs from the original")
        }
    }
    if (-not $listed.ContainsKey('database.sqlite')) { $found.Add('the manifest lists no database') }

    $photos = Join-Path $Folder 'photos'
    if (Test-Path -LiteralPath $photos) {
        foreach ($file in Get-ChildItem -LiteralPath $photos -Force) {
            if (-not $listed.ContainsKey("photos/$($file.Name)")) { $found.Add("photos/$($file.Name) is not in the manifest") }
        }
    }
    return $found.ToArray()
}

# How many photo files and plants a copy holds, from its manifest.
function Get-Contents([string] $Name) {
    $manifest = Read-Manifest (Join-Path $target $Name)
    $plants = $manifest.tables.PSObject.Properties['plants']
    return @{
        'photo files' = @($manifest.files.PSObject.Properties | Where-Object { $_.Name -like 'photos/*' }).Count
        'plants'      = $(if ($plants) { [int] $plants.Value } else { 0 })
    }
}

# A backup can be whole and still hold too little, when the site itself lost records or photos.
function Test-Shrunk([string] $Newest) {
    $now = Get-Contents $Newest
    foreach ($name in Get-BackupNames $target) {
        if ($name -eq $Newest) { continue }
        $before = Get-Contents $name
        foreach ($kind in $now.Keys) {
            if ($now[$kind] -lt $ShrinkLimit * $before[$kind]) {
                Add-Problem ("Backup $Newest holds $($now[$kind]) $kind, and $name held $($before[$kind]). Were they removed on purpose? " +
                    "If so, move the older folders out of $target. If not, keep them: they hold what was lost.")
                return
            }
        }
    }
}

# ---- Copying and deleting ----------------------------------------------------

# Delete one unfinished item directly in the target folder. Only names ending ".partial".
function Remove-Partial([string] $Path) {
    if ($Path -notlike '*.partial' -or (Split-Path $Path) -ne $target) { throw "Refusing to delete $Path." }
    if (Test-Path -LiteralPath $Path) { Remove-Item -LiteralPath $Path -Recurse -Force }
}

# Copy one backup and check it. The copy gets its real name only when it passed.
function Copy-Backup([string] $Name) {
    $partial = Join-Path $target "$Name.partial"
    Remove-Partial $partial
    [void] (New-Item -ItemType Directory -Path $partial)
    try {
        & "Copy-${From}Backup" $Name $partial
        # What arrived is <name>.partial\<name>.
        $copy = Join-Path $partial $Name
        $wrong = @(Get-CopyProblems $copy)
        if ($wrong.Count -gt 0) {
            throw "the copy did not pass its check ($($wrong.Count) wrong, the first: $($wrong[0])). It was deleted; the next run tries again."
        }
        Move-Item -LiteralPath $copy -Destination (Join-Path $target $Name)
    } finally {
        Remove-Partial $partial
    }
    Write-Log "Copied and checked: $Name"
}

function Remove-OldCopies([string] $Good) {
    if ($config.Keep -le 0) { return }
    foreach ($name in @(Get-BackupNames $target | Select-Object -Skip $config.Keep)) {
        if ($name -eq $Good) { continue }
        Remove-Item -LiteralPath (Join-Path $target $name) -Recurse -Force
        Write-Log "Deleted an old copy: $name (the newest $($config.Keep) are kept)"
    }
}

function Copy-NewBackups {
    # Left by a run that was cut off (the PC was switched off). No other run is working here: see the lock.
    foreach ($item in @(Get-ChildItem -LiteralPath $target -Filter '*.partial')) { Remove-Partial $item.FullName }

    if ($MakeFirst) {
        if ($From -ne 'ThisPC') { throw '-MakeFirst goes with -From ThisPC only; the host makes its own every night.' }
        try {
            Write-Log ((Invoke-Program $source.Php @((Join-Path $source.SiteFolder 'tools/backup.php'), 'make')) -join ' ')
        } catch {
            # The backups that exist are still worth copying.
            Add-Problem "No new backup was made: $($_.Exception.Message)"
        }
    }

    # The newest backups that passed their check at the source.
    $good = New-Object System.Collections.Generic.List[string]
    foreach ($name in @(& "Get-${From}Names")) {
        if ($good.Count -ge $source.Newest) { break }
        if (Test-PassedAtSource $name) {
            $good.Add($name)
        } elseif ($good.Count -eq 0) {
            Add-Problem "The newest backup at the source, $name, has not passed its check there, so it was not copied."
        } else {
            Write-Log "Left out: $name, which has not passed its check at the source. A newer one has."
        }
    }
    if ($good.Count -eq 0) { throw 'the source has no good backup to copy.' }
    if ((Get-AgeInDays $good[0]) -gt $source.MaxAgeDays) {
        Add-Problem "The newest good backup at the source is $($good[0]), more than $($source.MaxAgeDays) days old. Backups are no longer being made there."
    }

    foreach ($name in $good) {
        try {
            if (Test-Path -LiteralPath (Join-Path $target $name)) {
                $wrong = @(Get-CopyProblems (Join-Path $target $name))
                if ($wrong.Count -gt 0) { throw "the copy made earlier is damaged now ($($wrong[0])). Is the disk failing? Move that folder away, and the next run copies it again." }
                Write-Log "Already here and still good: $name"
            } else {
                Copy-Backup $name
            }
        } catch {
            Add-Problem "Backup ${name}: $($_.Exception.Message)"
        }
    }

    if ($problems.Count -eq 0) { Test-Shrunk $good[0] }
    if ($problems.Count -eq 0) { Remove-OldCopies $good[0] } else { Write-Log 'No old copy was deleted, because of the problem.' }
}

function Test-NewestCopy {
    $newest = @(Get-BackupNames $target) | Select-Object -First 1
    # A weekly copy is up to 7 days old, plus the age the backup had when it was copied.
    $limit = 8 + $source.MaxAgeDays
    if (-not $newest) {
        Add-Problem "There is no copy at all in $target."
    } elseif ((Get-AgeInDays $newest) -gt $limit) {
        Add-Problem "The newest copy, $newest, is more than $limit days old. The copying has stopped; look at the scheduled task."
    } else {
        Write-Log "The newest copy is $newest."
    }
}

# ---- The run -----------------------------------------------------------------

$logFile = $null
$lock = $null
try {
    $config = Import-PowerShellDataFile -LiteralPath $Settings
    $source = $config[$From]
    if ($From -eq 'ThisPC') { $source.Folder = Join-Path $source.SiteFolder 'storage/backups' }

    $target = Join-Path $config.BackupFolder $From
    [void] (New-Item -ItemType Directory -Force -Path $target)
    $target = (Get-Item -LiteralPath $target).FullName
    $logFile = Join-Path $config.BackupFolder 'log.txt'

    # Held until the end, so two runs never work in the same folder.
    try { $lock = [IO.File]::Open((Join-Path $target 'running.lock'), 'OpenOrCreate', 'ReadWrite', 'None') }
    catch { throw 'another run is still working in this folder.' }

    if ($CheckOnly) { Test-NewestCopy } else { Copy-NewBackups }
} catch {
    Add-Problem $_.Exception.Message
} finally {
    if ($lock) { $lock.Dispose() }
}

$note = Join-Path $NoteFolder "BACKUP PROBLEM - Sarr Select Reg ($From).txt"
if ($problems.Count -gt 0) {
    Set-Content -LiteralPath $note -Encoding UTF8 -Value (@(
        "The off-site backup had a problem on $(Get-Date -Format 'yyyy-MM-dd HH:mm').", ''
    ) + @($problems | ForEach-Object { "- $_" }) + @(
        '', 'What to do: docs\OFFSITE_BACKUPS.md, "When there is a problem".', "All runs: $logFile",
        'This note goes away by itself after the next copy without a problem.'))
    exit 1
}
# -CheckOnly saw only the date, so it leaves a note that a copying run wrote.
if (-not $CheckOnly -and (Test-Path -LiteralPath $note)) { Remove-Item -LiteralPath $note }
if (-not $CheckOnly) { Write-Log 'Finished without a problem.' }
exit 0
