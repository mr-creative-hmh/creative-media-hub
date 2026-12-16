param(
    [switch]$Lan,
    [switch]$Browser
)

$ErrorActionPreference = 'Stop'
$ScriptDir = Split-Path -Parent $MyInvocation.MyCommand.Definition
Set-Location $ScriptDir

$argsList = @()
if ($Lan) { $argsList += '--lan' }
if ($Browser) { $argsList += '--browser' } else { $argsList += '--app' }

$batPath = Join-Path $ScriptDir 'Start-CreativeMediaHub.bat'
& $batPath @argsList
