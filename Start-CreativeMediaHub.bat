@echo off
setlocal enabledelayedexpansion
title Creative Media Hub
cd /d "%~dp0"

set "PORT=8088"
set "HOST=127.0.0.1"
set "LAN_MODE=0"
set "APP_MODE=1"
set "SILENT_MODE=0"
set "SERVER_NAME=http://127.0.0.1:%PORT%"

:parse_args
if "%~1"=="" goto done_args
if /i "%~1"=="--lan" (
    set "LAN_MODE=1"
    set "HOST=0.0.0.0"
    set "SERVER_NAME=http://:%PORT%"
)
if /i "%~1"=="--browser" set "APP_MODE=0"
if /i "%~1"=="--app" set "APP_MODE=1"
if /i "%~1"=="--silent" set "SILENT_MODE=1"
shift
goto parse_args
:done_args

set "URL=http://127.0.0.1:%PORT%"

if "%SILENT_MODE%"=="0" (
    echo ===================================================
    echo             CREATIVE MEDIA HUB
    echo ===================================================
    echo.
)

:: Detect FrankenPHP first (fast single binary), then PHP CLI fallback
set "RUNTIME_MODE="
set "RUNTIME_BIN="
if exist "%~dp0bin\frankenphp\frankenphp.exe" (
    set "RUNTIME_MODE=frankenphp"
    set "RUNTIME_BIN=%~dp0bin\frankenphp\frankenphp.exe"
) else (
    where frankenphp >nul 2>&1
    if !errorlevel! equ 0 (
        set "RUNTIME_MODE=frankenphp"
        set "RUNTIME_BIN=frankenphp"
    )
)

set "PHP_BIN=php"
if exist "%~dp0php\php.exe" (
    set "PHP_BIN=%~dp0php\php.exe"
) else (
    where php >nul 2>&1
    if !errorlevel! neq 0 set "PHP_BIN="
)

if "%RUNTIME_MODE%"=="" (
    if "%PHP_BIN%"=="" (
        echo [!] ERROR: Neither FrankenPHP nor PHP was found.
        echo [*] Run scripts\setup-frankenphp.ps1 or install PHP CLI.
        if "%SILENT_MODE%"=="0" pause
        exit /b 1
    )
    set "RUNTIME_MODE=php-serve"
    set "RUNTIME_BIN=%PHP_BIN%"
)

:: Configure bundled FrankenPHP extensions INI and DLL search path
if "%RUNTIME_MODE%"=="frankenphp" (
    if exist "%~dp0bin\frankenphp" (
        set "PATH=%~dp0bin\frankenphp;%PATH%"
    )
    if exist "%~dp0bin\frankenphp\php.ini" (
        set "PHPRC=%~dp0bin\frankenphp"
    )
)

:: Ensure .env and SQLite databases exist
if not exist ".env" (
    if "%SILENT_MODE%"=="0" echo [*] Creating .env from .env.example...
    copy ".env.example" ".env" >nul
    if "%RUNTIME_MODE%"=="frankenphp" (
        "%RUNTIME_BIN%" php-cli artisan key:generate --force
    ) else (
        "%PHP_BIN%" artisan key:generate --force
    )
)

if not exist "database\database.sqlite" (
    if "%SILENT_MODE%"=="0" echo [*] Initializing primary SQLite database...
    type nul > "database\database.sqlite"
    if "%RUNTIME_MODE%"=="frankenphp" (
        "%RUNTIME_BIN%" php-cli artisan migrate --force
    ) else (
        "%PHP_BIN%" artisan migrate --force
    )
)

if not exist "database\cache.sqlite" (
    type nul > "database\cache.sqlite"
)

:: Stop any lingering FrankenPHP server before starting fresh
if "%RUNTIME_MODE%"=="frankenphp" (
    taskkill /F /IM frankenphp.exe >nul 2>&1
)

:: Launch standalone desktop window (--app) in Edge or Chrome, or fall back to browser
call :launch_window

if "%RUNTIME_MODE%"=="frankenphp" (
    if "%SILENT_MODE%"=="0" (
        echo [*] Runtime: Native Windows FrankenPHP ^(Caddyfile + OPcache/JIT^)
        echo [*] Opening %URL% ^(bind: %SERVER_NAME%^)
        if "%LAN_MODE%"=="1" echo [*] LAN Access enabled on port %PORT%
        echo [*] Stop server anytime with Stop-CreativeMediaHub.bat or Ctrl+C.
    )
    "%RUNTIME_BIN%" run --config "%~dp0Caddyfile"
) else (
    if "%SILENT_MODE%"=="0" (
        echo [*] Runtime: PHP Built-in Server ^(%PHP_BIN%^)
        echo [*] Tip: Run powershell -File scripts\setup-frankenphp.ps1 for FrankenPHP acceleration.
        echo [*] Opening %URL% ^(bind: %HOST%:%PORT%^)
    )
    if exist "%~dp0config\php-production.ini" (
        "%PHP_BIN%" -c "%~dp0config\php-production.ini" artisan serve --host=%HOST% --port=%PORT%
    ) else (
        "%PHP_BIN%" artisan serve --host=%HOST% --port=%PORT%
    )
)

if "%SILENT_MODE%"=="0" pause
exit /b 0

:launch_window
if "%APP_MODE%"=="0" (
    start "" /B powershell -NoProfile -WindowStyle Hidden -Command "Start-Sleep -Seconds 2; Start-Process '%URL%'"
    exit /b 0
)

set "APP_BROWSER="
if exist "%ProgramFiles(x86)%\Microsoft\Edge\Application\msedge.exe" set "APP_BROWSER=%ProgramFiles(x86)%\Microsoft\Edge\Application\msedge.exe"
if "%APP_BROWSER%"=="" if exist "%ProgramFiles%\Microsoft\Edge\Application\msedge.exe" set "APP_BROWSER=%ProgramFiles%\Microsoft\Edge\Application\msedge.exe"
if "%APP_BROWSER%"=="" if exist "%ProgramFiles%\Google\Chrome\Application\chrome.exe" set "APP_BROWSER=%ProgramFiles%\Google\Chrome\Application\chrome.exe"
if "%APP_BROWSER%"=="" if exist "%LocalAppData%\Google\Chrome\Application\chrome.exe" set "APP_BROWSER=%LocalAppData%\Google\Chrome\Application\chrome.exe"

if "%APP_BROWSER%"=="" (
    start "" /B powershell -NoProfile -WindowStyle Hidden -Command "Start-Sleep -Seconds 2; Start-Process '%URL%'"
) else (
    start "" /B powershell -NoProfile -WindowStyle Hidden -Command "Start-Sleep -Seconds 2; Start-Process -FilePath '%APP_BROWSER%' -ArgumentList '--app=%URL%'"
)
exit /b 0
