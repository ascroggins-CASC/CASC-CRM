[CmdletBinding()]
param([switch]$Fetch)
$ErrorActionPreference='Stop'
$root=Split-Path -Parent $PSScriptRoot
$php=Join-Path $env:TEMP 'crm-php-runtime\php\php.exe'
if(!(Test-Path -LiteralPath $php -PathType Leaf)){$php=(Get-Command php -CommandType Application -ErrorAction Stop|Select-Object -First 1).Source}
$arguments=@((Join-Path $PSScriptRoot 'setup-application-import.php'))
if($Fetch){$arguments+='--fetch'}
Push-Location -LiteralPath $root
try{& $php @arguments;if($LASTEXITCODE -ne 0){exit $LASTEXITCODE}}finally{Pop-Location}
