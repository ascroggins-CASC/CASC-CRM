# Run only against synthetic data in an isolated temporary directory.
$ErrorActionPreference = 'Stop'
$fixtureRoot = Join-Path ([System.IO.Path]::GetTempPath()) ('crm-ethos-test-' + [Guid]::NewGuid().ToString('N'))
$null = New-Item -ItemType Directory -Path (Join-Path $fixtureRoot 'scripts'), (Join-Path $fixtureRoot 'storage'), (Join-Path $fixtureRoot 'config')
Copy-Item -LiteralPath (Join-Path (Split-Path -Parent $PSScriptRoot) 'scripts\test-ethos.ps1') -Destination (Join-Path $fixtureRoot 'scripts\test-ethos.ps1')
$mock = @{environment='TEST';region='US';base_url='https://integrate.elluciancloud.com';api_key='SYNTHETIC_KEY';versions=@{'academic-periods'='16';'academic-programs'='15'}}
$mock | ConvertTo-Json | Set-Content -LiteralPath (Join-Path $fixtureRoot 'config\ethos.local.json')
$global:crmExportFailSecondPage = $false
$global:crmExportCalls = [System.Collections.Generic.List[string]]::new()
function Invoke-WebRequest {
    param($Uri,$Method,[switch]$UseBasicParsing,$Headers,$TimeoutSec,$MaximumRedirection)
    $global:crmExportCalls.Add($Uri)
    if ($Uri -like '*/auth') { return @{Content='mock.header.signature';StatusCode=200} }
    if ($Method -ne 'GET' -or $Headers.Authorization -ne 'Bearer mock.header.signature') { throw 'Unexpected write or authorization.' }
    $periods = $Uri -like '*/academic-periods?*'
    $second = $Uri -like '*offset=100'
    if ($second -and $global:crmExportFailSecondPage) { throw 'Synthetic page failure' }
    $entries = @()
    $start = if ($second) {101} else {1}
    $end = if ($periods -and !$second) {100} elseif ($periods) {101} else {1}
    foreach ($n in $start..$end) {
        $entries += @{id=('00000000-0000-4000-8000-{0:d12}' -f $n);code="CODE$n";title="Title $n";status='active';startOn='2098-01-01';endOn='2099-01-01';category=@{type='term'}}
    }
    return @{StatusCode=200; Content=ConvertTo-Json -InputObject @($entries) -Depth 6; Headers=@{'X-Total-Count'=$(if ($periods) {'101'} else {'1'})}}
}
try {
    $output = & (Join-Path $fixtureRoot 'scripts\test-ethos.ps1') -ExportReferenceData | Out-String
    if ($global:crmExportCalls.Count -ne 4) { throw 'Export did not page all resources.' }
    $target = Join-Path $fixtureRoot 'storage\ethos-reference.json'
    $raw = Get-Content -LiteralPath $target -Raw
    $data = $raw | ConvertFrom-Json
    if ($data.resources.'academic-periods'.Count -ne 101 -or $data.resources.'academic-programs'.Count -ne 1) { throw 'Incorrect resource snapshot sizes.' }
    if (($output + $raw) -match 'SYNTHETIC_KEY|mock.header.signature') { throw 'Credentials leaked.' }
    # Verify atomic replacement of an existing snapshot too.
    $null = & (Join-Path $fixtureRoot 'scripts\test-ethos.ps1') -ExportReferenceData
    $raw = Get-Content -LiteralPath $target -Raw
    $global:crmExportFailSecondPage = $true
    $rejected = $false
    try { $null = & (Join-Path $fixtureRoot 'scripts\test-ethos.ps1') -ExportReferenceData } catch { $rejected = $true }
    if (!$rejected -or (Get-Content -LiteralPath $target -Raw) -ne $raw) { throw 'Partial fetch replaced the previous snapshot.' }
    Write-Output 'Ethos export checks passed: complete pagination, credential exclusion, atomic replacement, and failed-page preservation.'
} finally {
    # The exact temporary root was generated above; never remove another directory.
    if ($fixtureRoot.StartsWith([System.IO.Path]::GetTempPath()) -and (Split-Path $fixtureRoot -Leaf) -like 'crm-ethos-test-*') { Remove-Item -LiteralPath $fixtureRoot -Recurse -Force }
    Remove-Variable crmExportFailSecondPage,crmExportCalls -Scope Global -ErrorAction SilentlyContinue
}
