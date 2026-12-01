[CmdletBinding(SupportsShouldProcess = $true)]
param()
$ErrorActionPreference = 'Stop'
$crmRoot = Split-Path -Parent $PSScriptRoot
$crmMetadataPath = Join-Path $crmRoot 'storage\lan-preview-server.json'
if (-not (Test-Path -LiteralPath $crmMetadataPath -PathType Leaf)) {
    throw 'No tracked LAN server was found. Run scripts/start-lan-preview.ps1 in your Windows session.'
}
$crmTracked = Get-Content -LiteralPath $crmMetadataPath -Raw | ConvertFrom-Json
if (($crmTracked.pid -isnot [int] -and $crmTracked.pid -isnot [long]) -or $crmTracked.pid -le 0 -or $crmTracked.pid -gt [int]::MaxValue -or $crmTracked.address -notmatch '^(10\.|172\.(1[6-9]|2[0-9]|3[01])\.|192\.168\.)') {
    throw 'LAN server metadata is invalid. No process was stopped.'
}
$crmProcess = Get-Process -Id $crmTracked.pid -ErrorAction SilentlyContinue
if ($null -ne $crmProcess) {
    $crmExpectedStart = if ($crmTracked.startedAt -is [DateTime]) { $crmTracked.startedAt.ToUniversalTime() } else { [DateTimeOffset]::Parse($crmTracked.startedAt).UtcDateTime }
    $crmExpectedPhp = [IO.Path]::GetFullPath([string]$crmTracked.php)
    $crmRuntimePhp = [IO.Path]::GetFullPath((Join-Path $env:TEMP 'crm-php-runtime\php\php.exe'))
    if ($crmExpectedPhp -ine $crmRuntimePhp) {
        $crmInstalledPhp = Get-Command php -CommandType Application -ErrorAction SilentlyContinue | Select-Object -First 1
        if ($null -eq $crmInstalledPhp -or $crmExpectedPhp -ine [IO.Path]::GetFullPath($crmInstalledPhp.Source)) { throw 'The tracked PHP runtime could not be verified. No process was stopped.' }
    }
    if ($crmProcess.ProcessName -ine 'php' -or [IO.Path]::GetFullPath($crmProcess.Path) -ine $crmExpectedPhp -or [Math]::Abs(($crmProcess.StartTime.ToUniversalTime() - $crmExpectedStart).TotalSeconds) -gt 1) {
        throw 'The recorded process no longer matches the CRM LAN server. No process was stopped.'
    }
}
if ($PSCmdlet.ShouldProcess(('CRM LAN server at ' + $crmTracked.address + ':8000'), 'Restart from this Windows session')) {
    if ($null -ne $crmProcess) {
        $crmProcess.Kill()
        if (-not $crmProcess.WaitForExit(5000)) { throw 'The tracked server did not stop. No replacement was started.' }
    }
    & (Join-Path $PSScriptRoot 'start-lan-preview.ps1') -Address $crmTracked.address -Background
    Write-Host 'LAN server relaunched from your Windows session. Retry Test connection in the CRM.'
}
