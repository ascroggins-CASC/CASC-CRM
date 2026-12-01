[CmdletBinding()]
param()
$ErrorActionPreference = 'Stop'
$crmPhp = Join-Path $env:TEMP 'crm-php-runtime\php\php.exe'
if (!(Test-Path -LiteralPath $crmPhp -PathType Leaf)) { $crmPhp = (Get-Command php -CommandType Application -ErrorAction Stop | Select-Object -First 1).Source }
& $crmPhp (Join-Path $PSScriptRoot 'setup-states-list.php')
if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
