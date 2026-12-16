@echo off
setlocal
title Stop Creative Media Hub
echo [*] Stopping Creative Media Hub processes...

taskkill /F /IM frankenphp.exe >nul 2>&1
if %errorlevel% equ 0 (
    echo [+] Stopped frankenphp.exe
)

powershell -NoProfile -Command "Get-CimInstance Win32_Process -Filter \"Name='php.exe'\" | Where-Object { $_.CommandLine -like '*artisan*serve*' -and $_.CommandLine -like '*creative-media-hub*' } | ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue; Write-Host '[+] Stopped php artisan serve (PID' $_.ProcessId ')' }" >nul 2>&1

echo [*] Done.
if /i "%~1" NEQ "--silent" timeout /t 2 >nul
