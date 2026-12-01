[CmdletBinding()]
param()

$ErrorActionPreference = 'Stop'
$crmProjectPath = Split-Path -Parent $PSScriptRoot
$crmPhpPath = Join-Path $env:TEMP 'crm-php-runtime\php\php.exe'
if (-not (Test-Path -LiteralPath $crmPhpPath -PathType Leaf)) {
    $crmPhpCommand = Get-Command php -CommandType Application -ErrorAction SilentlyContinue | Select-Object -First 1
    if ($null -eq $crmPhpCommand) { throw 'PHP could not be found. Install PHP or restore the local CRM PHP runtime.' }
    $crmPhpPath = $crmPhpCommand.Source
}
if (-not (Test-Path -LiteralPath (Join-Path $crmProjectPath 'public\index.php') -PathType Leaf)) {
    throw 'The CRM public directory could not be found.'
}
Write-Host 'CRM preview: http://127.0.0.1:8000/?page=admissions'
Write-Host 'Keep this window open while using the CRM. Press Ctrl+C to stop the server.'
$crmTemporary = Join-Path $crmProjectPath 'storage\runtime-tmp'
if (-not (Test-Path -LiteralPath $crmTemporary -PathType Container)) { New-Item -ItemType Directory -Path $crmTemporary | Out-Null }
& $crmPhpPath -d "sys_temp_dir=$crmTemporary" -r '$f=tmpfile(); if (!$f) { exit(1); } fclose($f);'
if ($LASTEXITCODE -ne 0) { throw 'CRM temporary storage is not writable. The server was not started.' }
Push-Location -LiteralPath $crmProjectPath
try {
    & $crmPhpPath -d "sys_temp_dir=$crmTemporary" -d "upload_tmp_dir=$crmTemporary" -S 127.0.0.1:8000 -t public
    if ($LASTEXITCODE -ne 0) { throw 'The server could not start. Port 8000 may already be in use; check the message above.' }
} finally { Pop-Location }
