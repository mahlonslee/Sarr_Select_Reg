<#
    Tests of tools\offsite\copy-backups.ps1 with -From ThisPC. Run from anywhere, in
    Windows PowerShell 5.1 or PowerShell 7:

      powershell -NoProfile -ExecutionPolicy Bypass -File tests\offsite\copy-backups.tests.ps1

    Everything happens in a new folder in the temporary folder, with made-up backups. The
    site, its backups and the Desktop are not touched. Exits with 0 when every test passes.
    Fetching from a host over SFTP is tested by offsite.tests.sh, on Linux.
#>
Set-StrictMode -Version 2
$ErrorActionPreference = 'Stop'

$script = Join-Path $PSScriptRoot '../../tools/offsite/copy-backups.ps1'
$powershell = (Get-Process -Id $PID).Path
$work = Join-Path ([IO.Path]::GetTempPath()) ('sarr-offsite-' + [Guid]::NewGuid().ToString('N').Substring(0, 8))
$source = Join-Path $work 'site/storage/backups'
$copies = Join-Path $work 'copies'
$target = Join-Path $copies 'ThisPC'
$note = Join-Path $work 'BACKUP PROBLEM - Sarr Select Reg (ThisPC).txt'
$passed = 0
$failed = 0

function Get-Name([double] $DaysAgo) { return [DateTime]::UtcNow.AddDays(-$DaysAgo).ToString('yyyy-MM-dd_HHmmss') }

# A made-up backup in the layout of the site's own (BackupManifest).
function New-Backup([string] $Name, [int] $Photos = 10, [bool] $Ok = $true) {
    $folder = Join-Path $source $Name
    [void] (New-Item -ItemType Directory -Force -Path (Join-Path $folder 'photos'))
    $files = @{}
    $paths = @('database.sqlite') + @(1..$Photos | ForEach-Object { "photos/photo$_.jpg" })
    foreach ($path in $paths) {
        [IO.File]::WriteAllText((Join-Path $folder $path), "$Name $path")
        $hash = (Get-FileHash -LiteralPath (Join-Path $folder $path) -Algorithm SHA256).Hash.ToLower()
        $files[$path] = @{ bytes = 1; sha256 = $hash }
    }
    @{ format = 1; made_at = 'x'; tables = @{ plants = 5 }; files = $files } | ConvertTo-Json -Depth 5 |
        Set-Content -LiteralPath (Join-Path $folder 'manifest.json') -Encoding ASCII
    @{ checked_at = 'x'; ok = $Ok; problems = @() } | ConvertTo-Json |
        Set-Content -LiteralPath (Join-Path $folder 'verify.json') -Encoding ASCII
}

# Start each test with empty folders.
function Reset-Work([int] $Keep = 3) {
    if (Test-Path -LiteralPath $work) { Remove-Item -LiteralPath $work -Recurse -Force }
    [void] (New-Item -ItemType Directory -Force -Path $source)
    $site = Join-Path $work 'site'
    Set-Content -LiteralPath (Join-Path $work 'settings.psd1') -Encoding ASCII -Value @"
@{ BackupFolder = '$copies'; Keep = $Keep
   ThisPC = @{ SiteFolder = '$site'; Php = 'no-such-php'; Newest = 3; MaxAgeDays = 8 } }
"@
}

function Invoke-Copy([string[]] $Extra = @()) {
    $ErrorActionPreference = 'Continue'
    $script:output = (& $powershell -NoProfile -ExecutionPolicy Bypass -File $script -From ThisPC `
        -Settings (Join-Path $work 'settings.psd1') -NoteFolder $work @Extra 2>&1 | ForEach-Object { "$_" }) -join "`n"
    return $LASTEXITCODE
}

function Get-Copies {
    if (-not (Test-Path -LiteralPath $target)) { return '' }
    return (@(Get-ChildItem -LiteralPath $target -Directory | ForEach-Object { $_.Name } | Sort-Object -Descending) -join ' ')
}

function Assert([string] $What, [bool] $Holds) {
    if ($Holds) { $script:passed++; return }
    $script:failed++
    Write-Host "FAIL  $What`n$script:output"
}

$new, $middle, $old, $older = (Get-Name 1), (Get-Name 2), (Get-Name 3), (Get-Name 4)

# Good backups are copied, checked, and copied only once.
Reset-Work
New-Backup $new; New-Backup $middle
Assert 'a good run ends with 0' ((Invoke-Copy) -eq 0)
Assert 'both backups are there' ((Get-Copies) -eq "$new $middle")
Assert 'no note without a problem' (-not (Test-Path -LiteralPath $note))
Assert 'a second run ends with 0' ((Invoke-Copy) -eq 0)
Assert 'the second run copies nothing' ($output -like "*Already here and still good: $new*")

# A copy that is damaged later is reported and left alone.
[IO.File]::WriteAllText((Join-Path $target "$new/photos/photo1.jpg"), 'damaged')
Assert 'a damaged copy ends with 1' ((Invoke-Copy) -eq 1)
Assert 'the note names the damaged file' ((Get-Content -LiteralPath $note -Raw) -like '*photos/photo1.jpg differs*')
Assert 'nothing was deleted' ((Get-Copies) -eq "$new $middle")
Remove-Item -LiteralPath (Join-Path $target $new) -Recurse
Assert 'once moved away it is copied again' ((Invoke-Copy) -eq 0)
Assert 'and the note is gone' (-not (Test-Path -LiteralPath $note))

# A backup damaged at the source after its check, a missing file, and an extra one.
foreach ($damage in 'changed', 'missing', 'extra') {
    Reset-Work
    New-Backup $new; New-Backup $middle
    $file = Join-Path $source "$new/photos/photo2.jpg"
    if ($damage -eq 'changed') { [IO.File]::WriteAllText($file, 'x') }
    if ($damage -eq 'missing') { Remove-Item -LiteralPath $file }
    if ($damage -eq 'extra') { [IO.File]::WriteAllText("$file.txt", 'x') }
    Assert "$damage file: ends with 1" ((Invoke-Copy) -eq 1)
    Assert "$damage file: only the sound backup is kept" ((Get-Copies) -eq $middle)
}

# Old copies go, but only after a run without a problem.
Reset-Work -Keep 2
New-Backup $old; New-Backup $older
[void] (Invoke-Copy)
New-Backup $new -Ok $false
Assert 'a failed newest backup ends with 1' ((Invoke-Copy) -eq 1)
Assert 'it is not copied and nothing is deleted' ((Get-Copies) -eq "$old $older")
Remove-Item -LiteralPath (Join-Path $source $new) -Recurse
Remove-Item -LiteralPath (Join-Path $source $older) -Recurse
New-Backup $new
Assert 'a good one after it ends with 0' ((Invoke-Copy) -eq 0)
Assert 'the oldest copy is deleted' ((Get-Copies) -eq "$new $old")

# A failed backup with a newer good one is no problem.
New-Backup $middle -Ok $false
Assert 'an older failed backup ends with 0' ((Invoke-Copy) -eq 0)

# The copy found good is never deleted, even when folders named later push it past Keep.
Reset-Work -Keep 1
New-Backup $new
[void] (Invoke-Copy)
Copy-Item -LiteralPath (Join-Path $target $new) -Destination (Join-Path $target '2099-01-01_000000') -Recurse
Assert 'a later name ends with 0' ((Invoke-Copy) -eq 0)
Assert 'the good copy is still there' ((Get-Copies) -like "*$new*")

# A backup that shrank is kept, reported every time, and nothing is deleted.
Reset-Work -Keep 1
New-Backup $middle -Photos 20
[void] (Invoke-Copy)
New-Backup $new -Photos 5
Assert 'a shrunken backup ends with 1' ((Invoke-Copy) -eq 1)
Assert 'both are kept' ((Get-Copies) -eq "$new $middle")
Assert 'it is reported again' ((Invoke-Copy) -eq 1)

# Backups that stopped being made, no backup at all, and a failing -MakeFirst.
Reset-Work
New-Backup (Get-Name 9)
Assert 'an old newest backup ends with 1' ((Invoke-Copy) -eq 1)
Assert 'it is copied all the same' ((Get-Copies) -ne '')
Reset-Work
Assert 'no backup ends with 1' ((Invoke-Copy) -eq 1)
Assert 'a failing -MakeFirst ends with 1' ((Invoke-Copy @('-MakeFirst')) -eq 1)

New-Backup $new
Assert 'but what exists is still copied' (((Invoke-Copy @('-MakeFirst')) -eq 1) -and ((Get-Copies) -eq $new))

# Left-overs of a run that was cut off are cleared.
Reset-Work
New-Backup $new
[void] (New-Item -ItemType Directory -Force -Path (Join-Path $target "$new.partial/$new/photos"))
Assert 'a cut-off run is made up for' ((Invoke-Copy) -eq 0)
Assert 'and leaves nothing behind' ((Get-Copies) -eq $new)

# Two runs at once.
$lock = [IO.File]::Open((Join-Path $target 'running.lock'), 'OpenOrCreate', 'ReadWrite', 'None')
Assert 'a second run at the same time ends with 1' ((Invoke-Copy) -eq 1)
$lock.Dispose()

# -CheckOnly: reports copies that stopped coming, and never removes the note of a copying run.
[void] (Invoke-Copy)
Set-Content -LiteralPath $note -Value 'from a copying run'
Assert 'a recent copy passes -CheckOnly' ((Invoke-Copy @('-CheckOnly')) -eq 0)
Assert '-CheckOnly leaves the note' (Test-Path -LiteralPath $note)
Rename-Item -LiteralPath (Join-Path $target $new) -NewName (Get-Name 17)
Assert 'an old copy fails -CheckOnly' ((Invoke-Copy @('-CheckOnly')) -eq 1)
Assert 'the note says so' ((Get-Content -LiteralPath $note -Raw) -like '*The copying has stopped*')

Remove-Item -LiteralPath $work -Recurse -Force
Write-Host "$passed passed, $failed failed."
exit [int] ($failed -gt 0)
