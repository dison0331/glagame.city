#requires -Version 5.1
<#
.SYNOPSIS
    PHP environment detector for the project backend (api/).

.DESCRIPTION
    Read-only diagnostic module. It checks:
      - php executable in PATH (or common install locations)
      - PHP version >= 7.4
      - loaded php.ini
      - required PHP extensions (pdo_sqlite / pdo_mysql depending on driver)
      - DB driver from api/config.local.php / api/config.php / GC_DB_DRIVER
      - project files and api/storage writability
      - whether TCP port 8000 is free

    Exit code: 0 = no FAIL (warnings allowed), 1 = at least one FAIL.

.PARAMETER Json
    Print a machine-readable JSON report instead of the text report.

.EXAMPLE
    powershell -NoProfile -ExecutionPolicy Bypass -File .\demo\check-php\check-php.ps1

.EXAMPLE
    powershell -NoProfile -ExecutionPolicy Bypass -File .\demo\check-php\check-php.ps1 -Json
#>
[CmdletBinding()]
param(
    [switch]$Json
)

$ErrorActionPreference = 'SilentlyContinue'
$script:Results = New-Object System.Collections.ArrayList

$phpExe   = ''
$phpInPath = $false
$verRaw   = ''
$iniPath  = ''
$driver   = 'sqlite'
$driverSource = 'default (api/config.php)'
$root     = Split-Path -Parent (Split-Path -Parent $PSScriptRoot)

function Add-Result {
    param(
        [string]$Status,
        [string]$Item,
        [string]$Detail,
        [string]$Advice = ''
    )
    $row = [pscustomobject]@{
        Status = $Status
        Item   = $Item
        Detail = $Detail
        Advice = $Advice
    }
    [void]$script:Results.Add($row)
}

function Find-PhpExe {
    $cmd = Get-Command php -ErrorAction SilentlyContinue | Select-Object -First 1
    if ($cmd) {
        $cmdPath = $cmd.Source
        if (-not $cmdPath) { $cmdPath = $cmd.Definition }
        if ($cmdPath) {
            return [pscustomobject]@{ Path = $cmdPath; Source = 'PATH' }
        }
    }
    $patterns = @(
        (Join-Path $env:USERPROFILE 'php\php.exe'),
        'C:\php\php.exe',
        'C:\xampp\php\php.exe',
        'C:\laragon\bin\php\*\php.exe'
    )
    foreach ($pat in $patterns) {
        $hit = Get-Item -Path $pat -ErrorAction SilentlyContinue |
            Where-Object { -not $_.PSIsContainer } |
            Select-Object -First 1
        if ($hit) {
            return [pscustomobject]@{ Path = $hit.FullName; Source = 'common location' }
        }
    }
    return $null
}

# ---------- 1. PHP executable ----------
$phpInfo = Find-PhpExe
if (-not $phpInfo) {
    Add-Result 'FAIL' 'PHP executable' 'php not found in PATH or common install locations' 'Install PHP 7.4+ (see demo/php-install.md), e.g. extract to %USERPROFILE%\php and add that folder to your user PATH; then open a NEW terminal.'
} else {
    $phpExe = $phpInfo.Path
    if ($phpInfo.Source -eq 'PATH') {
        $phpInPath = $true
        Add-Result 'PASS' 'PHP executable' ("{0} (found in PATH)" -f $phpExe)
    } else {
        Add-Result 'WARN' 'PHP executable' ("{0} (found in common location, but NOT in PATH)" -f $phpExe) 'Add this folder to your user PATH and open a NEW terminal, otherwise typing "php" will not work.'
    }
}

# ---------- 2. PHP version ----------
if ($phpExe) {
    try {
        $verLine = & $phpExe -r 'echo PHP_VERSION;' 2>$null | Select-Object -First 1
        if ($null -ne $verLine) { $verRaw = ("$verLine").Trim() }
    } catch { }

    if (-not $verRaw) {
        Add-Result 'FAIL' 'PHP version' 'failed to execute php -r "echo PHP_VERSION;"' 'The php.exe may be blocked, corrupted, or missing the VC++ runtime; reinstall PHP from the official zip.'
    } else {
        $ver = $null
        try { $ver = [version]$verRaw } catch { }
        if ($null -eq $ver) {
            Add-Result 'WARN' 'PHP version' ("unrecognized version string: {0}" -f $verRaw) 'Expected format like 8.4.29.'
        } elseif ($ver -lt [version]'7.4') {
            Add-Result 'FAIL' 'PHP version' ("{0} (requires >= 7.4)" -f $verRaw) 'Upgrade to PHP 8.2+ (official NTS x64 zip).'
        } elseif ($ver -lt [version]'8.0') {
            Add-Result 'WARN' 'PHP version' ("{0} (supported, but PHP 7.4 is end-of-life)" -f $verRaw) 'Consider upgrading to PHP 8.2+ for security updates.'
        } else {
            Add-Result 'PASS' 'PHP version' ("{0} (>= 7.4)" -f $verRaw)
        }
    }

    # ---------- 3. php.ini ----------
    $iniLines = & $phpExe --ini 2>$null
    foreach ($line in @($iniLines)) {
        if (("$line") -match '^\s*Loaded Configuration File:\s*(.*)$') {
            $iniPath = $Matches[1].Trim()
        }
    }
    if (-not $iniPath -or $iniPath -eq '(none)') {
        Add-Result 'FAIL' 'php.ini' 'no php.ini loaded' 'Copy php.ini-development to php.ini beside php.exe and enable the required extensions.'
    } elseif (Test-Path -LiteralPath $iniPath) {
        Add-Result 'PASS' 'php.ini' $iniPath
    } else {
        Add-Result 'WARN' 'php.ini' ("{0} (reported by php --ini, but file not found)" -f $iniPath) 'Check permissions or recreate php.ini from php.ini-development.'
    }

    # ---------- 4. Extensions ----------
    $extRaw = & $phpExe -m 2>$null
    $mods = @{}
    foreach ($line in @($extRaw)) {
        $name = ("$line").Trim().ToLowerInvariant()
        if ($name) { $mods[$name] = $true }
    }

    # DB driver: env > api/config.local.php > api/config.php > default sqlite
    $localCfg = Join-Path $root 'api\config.local.php'
    $baseCfg  = Join-Path $root 'api\config.php'
    $cfgFile  = $baseCfg
    if (Test-Path -LiteralPath $localCfg) {
        $cfgFile = $localCfg
        $driverSource = 'api/config.local.php'
    }
    if (Test-Path -LiteralPath $cfgFile) {
        $cfgText = [System.IO.File]::ReadAllText($cfgFile)
        foreach ($line in ($cfgText -split "`r?`n")) {
            $t = $line.Trim()
            if ($t.StartsWith('//') -or $t.StartsWith('#')) { continue }
            $m = [regex]::Match($t, "'driver'\s*=>\s*'(sqlite|mysql)'", 'IgnoreCase')
            if ($m.Success) { $driver = $m.Groups[1].Value.ToLowerInvariant() }
        }
    }
    if ($env:GC_DB_DRIVER) {
        $driver = $env:GC_DB_DRIVER.ToLowerInvariant()
        $driverSource = 'env GC_DB_DRIVER'
    }

    $dbExt = 'pdo_sqlite'
    if ($driver -eq 'mysql') { $dbExt = 'pdo_mysql' }
    $requiredExt = @('pdo', $dbExt, 'mbstring', 'openssl', 'curl', 'json', 'session')

    $missing = @()
    foreach ($e in $requiredExt) {
        if (-not $mods.ContainsKey($e)) { $missing += $e }
    }
    if ($missing.Count -eq 0) {
        Add-Result 'PASS' 'PHP extensions' ("all present: " + ($requiredExt -join ', '))
    } else {
        $fix = ($missing | ForEach-Object { "extension=$_" }) -join '; '
        Add-Result 'FAIL' 'PHP extensions' ("missing: " + ($missing -join ', ')) ("Add to php.ini: " + $fix + " ; then restart PHP / open a NEW terminal.")
    }

    Add-Result 'INFO' 'DB driver' ("{0} ({1})" -f $driver, $driverSource)
}

# ---------- 5. Project files ----------
$needed = @('api\config.php', 'api\lib\bootstrap.php', 'api\auth\login.php', 'api\tools\set_role.php')
$missingFiles = @()
foreach ($f in $needed) {
    if (-not (Test-Path -LiteralPath (Join-Path $root $f))) { $missingFiles += $f }
}
if ($missingFiles.Count -eq 0) {
    Add-Result 'PASS' 'Project files' ("api/ found under {0}" -f $root)
} else {
    Add-Result 'FAIL' 'Project files' ("missing: " + ($missingFiles -join ', ')) 'Run this script from the project folder (demo/check-php/check-php.ps1), not from a copied location.'
}

# ---------- 6. api/storage writability ----------
$storageDir = Join-Path $root 'api\storage'
if (Test-Path -LiteralPath $storageDir -PathType Container) {
    $writable = $false
    $probe = Join-Path $storageDir ('.write-test-' + [guid]::NewGuid().ToString('N') + '.tmp')
    try {
        [System.IO.File]::WriteAllText($probe, 'ok')
        Remove-Item -LiteralPath $probe -Force -ErrorAction SilentlyContinue
        $writable = $true
    } catch { }
    if ($writable) {
        Add-Result 'PASS' 'api/storage' 'directory exists and is writable'
    } else {
        Add-Result 'FAIL' 'api/storage' 'directory exists but is NOT writable' 'Grant write permission to api/storage for the current user / web server user.'
    }
} else {
    Add-Result 'FAIL' 'api/storage' 'directory not found' 'Restore api/storage (with .htaccess and .gitkeep).'
}

# ---------- 7. Port 8000 ----------
$portBusy = $false
try {
    $listener = Get-NetTCPConnection -LocalPort 8000 -State Listen -ErrorAction Stop | Select-Object -First 1
    if ($listener) { $portBusy = $true }
} catch { }
if ($portBusy) {
    Add-Result 'WARN' 'Port 8000' 'already in use' 'Start on another port instead: php -S 127.0.0.1:8010 (then open http://127.0.0.1:8010/)'
} else {
    Add-Result 'PASS' 'Port 8000' 'free (php -S 127.0.0.1:8000 can start)'
}

# ---------- Summary ----------
$failCount = 0
$warnCount = 0
$passCount = 0
foreach ($r in $script:Results) {
    switch ($r.Status) {
        'FAIL' { $failCount++ }
        'WARN' { $warnCount++ }
        'PASS' { $passCount++ }
    }
}
$ok = ($failCount -eq 0)

if ($Json) {
    $report = [pscustomobject]@{
        ok          = $ok
        generatedAt = (Get-Date).ToString('yyyy-MM-dd HH:mm:ss')
        projectRoot = $root
        phpExe      = $phpExe
        phpVersion  = $verRaw
        phpInPath   = $phpInPath
        phpIni      = $iniPath
        dbDriver    = $driver
        passed      = $passCount
        warnings    = $warnCount
        failed      = $failCount
        results     = $script:Results
    }
    $report | ConvertTo-Json -Depth 5
} else {
    Write-Host ''
    Write-Host 'PHP environment check (api/ backend)' -ForegroundColor White
    Write-Host ('-' * 66)
    foreach ($r in $script:Results) {
        $color = 'Gray'
        switch ($r.Status) {
            'PASS' { $color = 'Green' }
            'WARN' { $color = 'Yellow' }
            'FAIL' { $color = 'Red' }
            'INFO' { $color = 'Cyan' }
        }
        Write-Host ("[{0}] {1,-18} {2}" -f $r.Status, $r.Item, $r.Detail) -ForegroundColor $color
        if ($r.Advice) {
            Write-Host ("       -> {0}" -f $r.Advice) -ForegroundColor DarkGray
        }
    }
    Write-Host ('-' * 66)
    if ($ok) {
        Write-Host ("Result: OK  ({0} passed, {1} warnings)" -f $passCount, $warnCount) -ForegroundColor Green
        Write-Host 'Next: cd to the project root and run:  php -S 127.0.0.1:8000' -ForegroundColor DarkGray
    } else {
        Write-Host ("Result: FAILED  ({0} passed, {1} warnings, {2} failed)" -f $passCount, $warnCount, $failCount) -ForegroundColor Red
        Write-Host 'Fix the FAIL items above, then run this script again.' -ForegroundColor DarkGray
    }
    Write-Host ''
}

if ($ok) { exit 0 } else { exit 1 }
