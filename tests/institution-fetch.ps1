# Synthetic API responses only; exercises the complete institution-directory fetch boundary.
$ErrorActionPreference = 'Stop'
$crmTestRoot = Join-Path ([System.IO.Path]::GetTempPath()) ('crm-institution-test-' + [Guid]::NewGuid().ToString('N'))
$null = New-Item -ItemType Directory -Path (Join-Path $crmTestRoot 'scripts'), (Join-Path $crmTestRoot 'config')
$crmProject = Split-Path -Parent $PSScriptRoot
foreach ($crmScript in @('ethos-admin.ps1','test-ethos.ps1')) { Copy-Item -LiteralPath (Join-Path $crmProject ('scripts\' + $crmScript)) -Destination (Join-Path $crmTestRoot ('scripts\' + $crmScript)) }
@{environment='TEST';region='US';base_url='https://integrate.elluciancloud.com';api_key='SYNTHETIC_KEY';versions=@{'academic-periods'='16';'academic-programs'='15'}} | ConvertTo-Json | Set-Content -LiteralPath (Join-Path $crmTestRoot 'config\ethos.local.json')
$global:crmInstitutionFail = $false
$global:crmInstitutionPages = 0
$global:crmInstitutionTotal = 10001
$global:crmInstitutionAuthMode = ''
$global:crmInstitutionAuthCalls = 0
$global:crmInstitutionRetriedOffsets = @{}
$global:crmInstitutionOffset100Calls = 0
class SyntheticReferenceHttpException : System.Exception {
    [object]$Response
    SyntheticReferenceHttpException([int]$status) : base('PRIVATE_HTTP_BODY') { $this.Response = [pscustomobject]@{StatusCode=$status} }
}
function Invoke-WebRequest {
    param($Uri,$Method,[switch]$UseBasicParsing,$Headers,$TimeoutSec,$MaximumRedirection)
    if ($Uri -like '*/auth') { $global:crmInstitutionAuthCalls++; return @{Content=('mock.header.signature' + $global:crmInstitutionAuthCalls);StatusCode=200} }
    if ($Method -ne 'GET' -or $Headers.Authorization -ne ('Bearer mock.header.signature' + $global:crmInstitutionAuthCalls)) { throw 'Unexpected write or stale authentication.' }
    $offset = [int]([regex]::Match($Uri,'offset=(\d+)').Groups[1].Value)
    if ($offset -eq 100) { $global:crmInstitutionOffset100Calls++ }
    if ($offset -eq 100 -and $global:crmInstitutionAuthMode -eq 'persistent') { throw [SyntheticReferenceHttpException]::new(401) }
    if ($offset -eq 100 -and $global:crmInstitutionAuthMode -eq 'forbidden') { throw [SyntheticReferenceHttpException]::new(403) }
    if ($offset -gt 0 -and ($global:crmInstitutionAuthMode -eq 'budget' -or ($offset -eq 100 -and $global:crmInstitutionAuthMode -eq 'once')) -and !$global:crmInstitutionRetriedOffsets.ContainsKey($offset)) {
        $global:crmInstitutionRetriedOffsets[$offset] = $true
        throw [SyntheticReferenceHttpException]::new(401)
    }
    if ($global:crmInstitutionFail -and $offset -gt 0) { throw 'Synthetic page failure.' }
    $global:crmInstitutionPages++
    $rows = @()
    foreach ($n in $offset..([Math]::Min($offset + 99, $global:crmInstitutionTotal - 1))) {
        $rows += @{id=('00000000-0000-4000-8000-{0:d12}' -f $n);title="Synthetic school $n";description='Synthetic';type='secondarySchool';homeInstitution='external';addresses=@{privateUnused='NOT_NEEDED'}}
    }
    return @{StatusCode=200;Content=ConvertTo-Json -InputObject @($rows) -Depth 6;Headers=@{'X-Total-Count'=[string]$global:crmInstitutionTotal}}
}
try {
    $crmOutput = & (Join-Path $crmTestRoot 'scripts\ethos-admin.ps1') -Action fetch -Resource educational-institutions | Out-String
    $crmResult = $crmOutput | ConvertFrom-Json
    if (!$crmResult.success -or $crmResult.data.Count -ne 10001 -or $global:crmInstitutionPages -ne 101) { throw ('Institution fetch did not retrieve all 10,001 rows. ' + $crmResult.message) }
    if ($crmOutput -match 'NOT_NEEDED|privateUnused|SYNTHETIC_KEY|mock.header.signature') { throw 'Directory fetch included unused fields or credentials.' }
    $crmOrdinary = (& (Join-Path $crmTestRoot 'scripts\ethos-admin.ps1') -Action fetch -Resource sites | Out-String) | ConvertFrom-Json
    if ($crmOrdinary.success) { throw 'Institution exception removed the ordinary 500-row limit.' }
    $global:crmInstitutionTotal = 50001
    $crmOversized = (& (Join-Path $crmTestRoot 'scripts\ethos-admin.ps1') -Action fetch -Resource educational-institutions | Out-String) | ConvertFrom-Json
    if ($crmOversized.success -or $crmOversized.message -notmatch '50001') { throw 'The new bound was not enforced or the actual count was omitted.' }
    $global:crmInstitutionTotal = 10001
    $global:crmInstitutionFail = $true
    $crmFailed = (& (Join-Path $crmTestRoot 'scripts\ethos-admin.ps1') -Action fetch -Resource educational-institutions | Out-String) | ConvertFrom-Json
    if ($crmFailed.success -or $crmFailed.data) { throw 'A partial directory was reported as complete.' }
    $global:crmInstitutionFail = $false
    foreach ($mode in @('once','persistent','forbidden','budget')) {
        $global:crmInstitutionAuthMode = $mode; $global:crmInstitutionRetriedOffsets = @{}; $global:crmInstitutionOffset100Calls = 0
        $authBefore = $global:crmInstitutionAuthCalls
        $retryOutput = & (Join-Path $crmTestRoot 'scripts\ethos-admin.ps1') -Action fetch -Resource educational-institutions | Out-String
        $retryResult = $retryOutput | ConvertFrom-Json
        $authCount = $global:crmInstitutionAuthCalls - $authBefore
        if ($retryOutput -match 'SYNTHETIC_KEY|mock.header.signature|PRIVATE_HTTP_BODY') { throw 'Authentication retry exposed credentials or raw errors.' }
        switch ($mode) {
            'once' {
                if (!$retryResult.success -or $retryResult.data.Count -ne 10001 -or $authCount -ne 2 -or $global:crmInstitutionOffset100Calls -ne 2) { throw 'Expired-token retry did not renew once and retry exactly the failed page.' }
                if (@($retryResult.data.id | Select-Object -Unique).Count -ne 10001) { throw 'Retried page duplicated or lost records.' }
            }
            'persistent' { if ($retryResult.success -or $retryResult.data -or $authCount -ne 2 -or $global:crmInstitutionOffset100Calls -ne 2) { throw 'Persistent 401 did not stop after one refreshed retry.' } }
            'forbidden' { if ($retryResult.success -or $authCount -ne 1 -or $global:crmInstitutionOffset100Calls -ne 1) { throw 'A non-401 request was retried.' } }
            'budget' { if ($retryResult.success -or $retryResult.data -or $authCount -ne 4) { throw 'The fetch-wide renewal budget was not enforced.' } }
        }
    }
    Write-Output 'Institution fetching passed: 10,001-row complete pagination, bounds, minimal fields, failed-page rejection, fresh-token same-page recovery, persistent 401 stop, no 403 retry, renewal budget and credential redaction.'
} finally {
    $crmResolved = [System.IO.Path]::GetFullPath($crmTestRoot)
    $crmTempPrefix = [System.IO.Path]::GetFullPath([System.IO.Path]::GetTempPath()).TrimEnd('\') + '\'
    if ($crmResolved.StartsWith($crmTempPrefix, [System.StringComparison]::OrdinalIgnoreCase) -and (Split-Path $crmResolved -Leaf) -like 'crm-institution-test-*') {
        try { Remove-Item -LiteralPath $crmResolved -Recurse -Force } catch { Write-Warning 'Synthetic test-directory cleanup was denied by the host; no application data is stored there.' }
    }
    Remove-Variable crmInstitutionFail,crmInstitutionPages,crmInstitutionTotal -Scope Global -ErrorAction SilentlyContinue
    Remove-Variable crmInstitutionAuthMode,crmInstitutionAuthCalls,crmInstitutionRetriedOffsets,crmInstitutionOffset100Calls -Scope Global -ErrorAction SilentlyContinue
}
