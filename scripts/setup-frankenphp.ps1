param(
    [switch]$Force,
    [switch]$SkipBuild
)

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
Set-Location $root

Write-Host "=====================================================" -ForegroundColor Cyan
Write-Host " Creative Media Hub - FrankenPHP & Runtime Setup" -ForegroundColor Cyan
Write-Host "=====================================================" -ForegroundColor Cyan
Write-Host ""

$binDir = Join-Path $root 'bin\frankenphp'
$frankenExe = Join-Path $binDir 'frankenphp.exe'

if ($Force -or -not (Test-Path -LiteralPath $frankenExe)) {
    New-Item -ItemType Directory -Force -Path $binDir | Out-Null
    Write-Host "[1/4] Fetching latest Windows x86_64 FrankenPHP release..." -ForegroundColor Yellow

    $releaseUrl = 'https://api.github.com/repos/php/frankenphp/releases/latest'
    $headers = @{ 'User-Agent' = 'CreativeMediaHub-Setup/1.0' }
    $release = Invoke-RestMethod -Uri $releaseUrl -Headers $headers
    $asset = $release.assets | Where-Object {
        $_.name -match 'frankenphp-windows-x86_64\.zip$'
    } | Select-Object -First 1

    if (-not $asset) {
        throw 'Could not locate frankenphp-windows-x86_64.zip in latest GitHub release.'
    }

    $zipPath = Join-Path $binDir 'frankenphp-windows-x86_64.zip'
    Write-Host "  Downloading $($asset.name) ($([math]::Round($asset.size / 1MB, 1)) MB)..." -ForegroundColor Gray
    Invoke-WebRequest -Uri $asset.browser_download_url -OutFile $zipPath -Headers $headers

    Write-Host "  Extracting to $binDir..." -ForegroundColor Gray
    Expand-Archive -Path $zipPath -DestinationPath $binDir -Force
    Remove-Item -LiteralPath $zipPath -Force -ErrorAction SilentlyContinue

    # Normalize if zip nested a subfolder or executable name includes arch suffix
    if (-not (Test-Path -LiteralPath $frankenExe)) {
        $found = Get-ChildItem -Path $binDir -Recurse -Filter 'frankenphp*.exe' | Select-Object -First 1
        if ($found) {
            Copy-Item -LiteralPath $found.FullName -Destination $frankenExe -Force
        }
    }

    if (-not (Test-Path -LiteralPath $frankenExe)) {
        throw 'FrankenPHP executable was not found after extraction.'
    }
} else {
    Write-Host "[1/4] FrankenPHP already present at $frankenExe (use -Force to re-download)." -ForegroundColor Green
}

Write-Host ""
Write-Host "[2/4] Verifying FrankenPHP binary..." -ForegroundColor Yellow
& $frankenExe version

Write-Host ""
Write-Host "[3/4] Configuring non-secret .env runtime defaults..." -ForegroundColor Yellow
$envPath = Join-Path $root '.env'
if (-not (Test-Path -LiteralPath $envPath) -and (Test-Path -LiteralPath (Join-Path $root '.env.example'))) {
    Copy-Item -LiteralPath (Join-Path $root '.env.example') -Destination $envPath
}

if (Test-Path -LiteralPath $envPath) {
    $backupPath = Join-Path $root ".env.backup-$(Get-Date -Format 'yyyyMMdd-HHmmss')"
    Copy-Item -LiteralPath $envPath -Destination $backupPath -Force
    $envLines = Get-Content -LiteralPath $envPath -Encoding UTF8

    $defaults = [ordered]@{
        'SESSION_DRIVER' = 'database'
        'SESSION_CONNECTION' = 'sqlite_cache'
        'SESSION_LIFETIME' = '43200'
        'CACHE_STORE' = 'database'
        'DB_CACHE_CONNECTION' = 'sqlite_cache'
        'DB_CACHE_LOCK_CONNECTION' = 'sqlite_cache'
        'QUEUE_CONNECTION' = 'database'
        'DB_QUEUE_CONNECTION' = 'sqlite_cache'
        'LOG_CHANNEL' = 'daily'
        'LOG_DAILY_DAYS' = '7'
        'MEDIA_AUTO_GENERATE_SEEK_PREVIEWS' = 'false'
        'MEDIA_AUTO_DETECT_SEGMENTS' = 'false'
        'MEDIA_SEEK_SPRITES_MAX_MB' = '500'
    }

    $existingKeys = @{}
    for ($i = 0; $i -lt $envLines.Count; $i++) {
        $line = $envLines[$i]
        if ($line -match '^\s*([A-Z0-9_]+)\s*=') {
            $k = $Matches[1]
            $existingKeys[$k] = $true
            if ($defaults.Contains($k)) {
                $envLines[$i] = "$k=$($defaults[$k])"
            }
        }
    }

    foreach ($entry in $defaults.GetEnumerator()) {
        if (-not $existingKeys.ContainsKey($entry.Key)) {
            $envLines += "$($entry.Key)=$($entry.Value)"
        }
    }

    Set-Content -LiteralPath $envPath -Value $envLines -Encoding UTF8
    Write-Host "  Updated .env runtime settings (backup saved to $(Split-Path -Leaf $backupPath))." -ForegroundColor Gray
}

Write-Host ""
Write-Host "[4/4] Building assets & caching Laravel configuration..." -ForegroundColor Yellow
if (-not $SkipBuild -and (Get-Command npm -ErrorAction SilentlyContinue)) {
    & npm run build
}

$phpCmd = if (Get-Command php -ErrorAction SilentlyContinue) { 'php' } else { $null }
if ($phpCmd) {
    & $phpCmd artisan migrate --force
    & $phpCmd artisan optimize
} else {
    & $frankenExe php-cli artisan migrate --force
    & $frankenExe php-cli artisan optimize
}

Write-Host ""
Write-Host "Setup complete! Launch via Start-CreativeMediaHub.bat or Launch-CreativeMediaHub-App.vbs." -ForegroundColor Green
