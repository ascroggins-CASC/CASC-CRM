[CmdletBinding()]
param([Parameter(Mandatory=$true)][ValidatePattern('^[a-f0-9]{64}$')][string]$Package,[switch]$Submit,[switch]$Status)
$ErrorActionPreference='Stop'
if([int]$Submit.IsPresent+[int]$Status.IsPresent -ne 1){throw 'Choose -Submit or -Status.'}
$root=Split-Path -Parent $PSScriptRoot
$php=Join-Path $env:TEMP 'crm-php-runtime\php\php.exe'
if(!(Test-Path -LiteralPath $php -PathType Leaf)){$php=(Get-Command php -CommandType Application -ErrorAction Stop|Select-Object -First 1).Source}
$arguments=@((Join-Path $PSScriptRoot 'import-application.php'),'--package='+$Package)
$arguments+=if($Submit){'--submit'}else{'--status'}
Push-Location -LiteralPath $root
try{& $php @arguments;if($LASTEXITCODE -ne 0){exit $LASTEXITCODE}}finally{Pop-Location}
