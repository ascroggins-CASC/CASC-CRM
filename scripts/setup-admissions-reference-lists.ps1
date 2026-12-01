[CmdletBinding()]
param([switch]$ConfigureOnly, [string]$ConnectionId = 'ethos-default')
$ErrorActionPreference = 'Stop'
$crmRoot = Split-Path -Parent $PSScriptRoot
$crmPhp = Join-Path $env:TEMP 'crm-php-runtime\php\php.exe'
if (-not (Test-Path -LiteralPath $crmPhp -PathType Leaf)) { $crmPhp = (Get-Command php -CommandType Application -ErrorAction Stop | Select-Object -First 1).Source }
if ($ConnectionId -notmatch '^[a-z][a-z0-9_-]{0,63}$') { throw 'Choose a valid connection ID.' }
$crmArguments = @((Join-Path $PSScriptRoot 'setup-admissions-reference-lists.php'), ('--connection=' + $ConnectionId))
if ($ConfigureOnly) { $crmArguments += '--configure-only' }
Push-Location -LiteralPath $crmRoot
try { & $crmPhp @crmArguments; if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE } } finally { Pop-Location }
