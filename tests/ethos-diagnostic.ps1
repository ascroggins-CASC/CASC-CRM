# Tests use only mock configuration and HTTP responses. No private config or network access.
$ErrorActionPreference = 'Stop'
$diagnosticPath = Join-Path (Split-Path -Parent $PSScriptRoot) 'scripts\test-ethos.ps1'
$global:crmEthosDiagnosticMockConfig = [PSCustomObject]@{
    environment = 'CoCampus TEST'
    region = ' US '
    base_url = ' https://integrate.elluciancloud.com/ '
    api_key = 'MOCK_KEY_NOT_A_REAL_SECRET'
    versions = [PSCustomObject]@{'academic-periods'='16';'academic-programs'='15'}
}
$global:crmEthosDiagnosticCalls = [System.Collections.Generic.List[string]]::new()
$global:crmEthosDiagnosticFailure = $null
$global:crmEthosDiscoveryFails = $false
$global:crmEthosPeriodsFails = $false
$global:crmEthosTransportFailure = $null
function Get-Content {
    param([string]$LiteralPath, [switch]$Raw)
    if ($LiteralPath -notlike '*ethos.local.json') { throw 'Unexpected configuration read' }
    $global:crmEthosDiagnosticMockConfig | ConvertTo-Json -Depth 5
}
function Test-Path { param([string]$LiteralPath, [string]$PathType) return ($LiteralPath -notlike '*ethos-connections*') }
function Invoke-WebRequest {
    param([string]$Uri,[string]$Method,[switch]$UseBasicParsing,[hashtable]$Headers,[int]$TimeoutSec,[int]$MaximumRedirection)
    if ($Uri -notlike 'https://integrate.elluciancloud.com/*' -or $MaximumRedirection -ne 0) { throw 'Unexpected HTTP destination or redirects' }
    $global:crmEthosDiagnosticCalls.Add($Method + ' ' + $Uri)
    if ($Uri -eq 'https://integrate.elluciancloud.com/api/person-matching-requests?limit=100&offset=0') {
        return [PSCustomObject]@{StatusCode=200;Headers=@{'X-Total-Count'='1'};Content=[Text.Encoding]::UTF8.GetBytes('[{"id":"11111111-1111-4111-8111-111111111111"}]')}
    }
    if ($Uri -eq 'https://integrate.elluciancloud.com/auth') {
        if ($Method -ne 'POST' -or $Headers.Authorization -ne 'Bearer MOCK_KEY_NOT_A_REAL_SECRET') { throw 'Invalid authentication request' }
        if ($null -ne $global:crmEthosTransportFailure) { throw $global:crmEthosTransportFailure }
        if ($null -ne $global:crmEthosDiagnosticFailure) {
            $exception = [System.Exception]::new('PRIVATE_EXCEPTION_TEXT')
            $exception | Add-Member -NotePropertyName Response -NotePropertyValue ([PSCustomObject]@{StatusCode=401})
            $record = [System.Management.Automation.ErrorRecord]::new($exception, 'MockEthos401', [System.Management.Automation.ErrorCategory]::PermissionDenied, $null)
            $record.ErrorDetails = [System.Management.Automation.ErrorDetails]::new($global:crmEthosDiagnosticFailure)
            throw $record
        }
        return [PSCustomObject]@{StatusCode=200;Content='mock.header.signature';Headers=@{}}
    }
    if ($Method -ne 'GET' -or $Headers.Authorization -ne 'Bearer mock.header.signature') { throw 'Unexpected record write or token' }
    if ($global:crmEthosDiscoveryFails -and $Uri -like '*/available-resources') { throw [System.InvalidOperationException]::new('The maximum redirection count has been exceeded.') }
    if ($global:crmEthosPeriodsFails -and $Uri -like '*/api/academic-periods?*') { throw [System.InvalidOperationException]::new('PRIVATE_EXCEPTION_TEXT') }
    return [PSCustomObject]@{StatusCode=200;Content='PRIVATE_RECORD_BODY';Headers=@{'X-Media-Type'='application/json';'X-Total-Count'='2'}}
}
try {
    $summary = & $diagnosticPath -ConfigurationOnly | Out-String
    if ($global:crmEthosDiagnosticCalls.Count -ne 0 -or $summary -notmatch 'Configuration valid') { throw 'Configuration-only check failed' }
    $summary = & $diagnosticPath | Out-String
    if ($global:crmEthosDiagnosticCalls.Count -ne 4) { throw 'Expected authentication and three resource GET requests' }
    if ($summary -match 'MOCK_KEY|mock.header.signature|PRIVATE_RECORD_BODY') { throw 'Diagnostic exposed credentials or records' }
    if ($summary -notmatch 'Read-only checks finished') { throw 'Read-only diagnostic did not complete' }
    $global:crmEthosDiscoveryFails = $true
    $callCount = $global:crmEthosDiagnosticCalls.Count
    $summary = & $diagnosticPath -WarningVariable discoveryWarnings -WarningAction SilentlyContinue | Out-String
    if ($global:crmEthosDiagnosticCalls.Count -ne $callCount + 4 -or $summary -notmatch 'academic-periods' -or $summary -notmatch 'academic-programs') { throw 'Discovery failure stopped real resource tests' }
    if (($discoveryWarnings | Out-String) -notmatch 'continuing with Terms and Programs|redirect') { throw 'Discovery warning missing' }
    $callCount = $global:crmEthosDiagnosticCalls.Count
    $summary = & $diagnosticPath -SkipDiscovery | Out-String
    if ($global:crmEthosDiagnosticCalls.Count -ne $callCount + 3) { throw 'SkipDiscovery still requested metadata' }
    $global:crmEthosPeriodsFails = $true
    $callCount = $global:crmEthosDiagnosticCalls.Count
    $rejected = $false
    try { $null = & $diagnosticPath -SkipDiscovery -WarningAction SilentlyContinue }
    catch { if ($_.Exception.Message -notmatch 'Authentication succeeded') { throw 'Resource failure misreported as authentication failure' }; $rejected = $true }
    if (-not $rejected -or $global:crmEthosDiagnosticCalls.Count -ne $callCount + 3) { throw 'First resource failure prevented second resource check' }
    $global:crmEthosDiscoveryFails = $false
    $global:crmEthosPeriodsFails = $false
    foreach ($scenario in @(
        @{Field='environment';Value='Production TEST';Message='environment setting'},
        @{Field='region';Value='CA';Message='region'},
        @{Field='base_url';Value='https://integrate.elluciancloud.com/auth';Message='base_url'},
        @{Field='base_url';Value='https://example.com';Message='base_url'}
    )) {
        $previous = $global:crmEthosDiagnosticMockConfig.($scenario.Field)
        $global:crmEthosDiagnosticMockConfig.($scenario.Field) = $scenario.Value
        $rejected = $false
        try { $null = & $diagnosticPath -ConfigurationOnly }
        catch { if ($_.Exception.Message -notmatch $scenario.Message) { throw 'Wrong configuration error' }; $rejected = $true }
        $global:crmEthosDiagnosticMockConfig.($scenario.Field) = $previous
        if (-not $rejected) { throw 'Invalid configuration accepted' }
    }
    foreach ($failure in @(
        @{Body='{"authorized":false,"reason":"No policies allow action","private":"MOCK_KEY_NOT_A_REAL_SECRET"}';Expected='policy denial'},
        @{Body='{"message":"Invalid API KEY","private":"MOCK_KEY_NOT_A_REAL_SECRET"}';Expected='reported Invalid API KEY'}
    )) {
        $global:crmEthosDiagnosticFailure = $failure.Body
        $rejected = $false
        try { $null = & $diagnosticPath }
        catch {
            if ($_.Exception.Message -notmatch $failure.Expected -or $_.Exception.Message -match 'MOCK_KEY|PRIVATE_EXCEPTION_TEXT') { throw 'Auth response classification/redaction failed' }
            $rejected = $true
        }
        if (-not $rejected) { throw 'Mock failed authentication unexpectedly succeeded' }
    }
    $global:crmEthosDiagnosticFailure = $null
    foreach ($transportCase in @(
        @{Status=[System.Net.WebExceptionStatus]::NameResolutionFailure; Expected='DNS could not resolve'; Inner=$null},
        @{Status=[System.Net.WebExceptionStatus]::TrustFailure; Expected='certificate validation failed'; Inner=$null},
        @{Status=[System.Net.WebExceptionStatus]::Timeout; Expected='timed out'; Inner=$null},
        @{Status=[System.Net.WebExceptionStatus]::ReceiveFailure; Expected='SEC_E_NO_CREDENTIALS'; Inner=[System.ComponentModel.Win32Exception]::new(-2146893042, 'PRIVATE_EXCEPTION_TEXT')}
    )) {
        $global:crmEthosTransportFailure = [System.Net.WebException]::new('PRIVATE_EXCEPTION_TEXT', $transportCase.Inner, $transportCase.Status, $null)
        $rejected = $false
        try { $null = & $diagnosticPath -SkipDiscovery }
        catch {
            if ($_.Exception.Message -notmatch $transportCase.Expected -or $_.Exception.Message -match 'PRIVATE|MOCK_KEY') { throw 'Transport classification/redaction failed' }
            $rejected = $true
        }
        if (-not $rejected) { throw 'Transport error unexpectedly succeeded' }
    }
    $global:crmEthosTransportFailure = $null
    $global:crmEthosPeriodsFails = $false
    . $diagnosticPath -ConnectionOnly
    $binaryResponse = Invoke-EthosCheck -Path '/api/person-matching-requests?limit=100&offset=0' -Method GET -Credential 'mock.header.signature' -Accept 'application/vnd.hedtech.integration.v1+json'
    if ($binaryResponse.Content -isnot [string] -or $binaryResponse.Headers['X-Total-Count'] -ne '1' -or ($binaryResponse.Content | ConvertFrom-Json).id -ne '11111111-1111-4111-8111-111111111111') { throw 'Vendor JSON bytes were not decoded with preserved headers' }
    Write-Output 'Ethos diagnostic checks passed: TEST configuration, auth/token flow, GET-only resources, vendor JSON byte decoding, and redacted transport failures.'
} finally {
    Remove-Variable crmEthosDiagnosticMockConfig,crmEthosDiagnosticCalls,crmEthosDiagnosticFailure,crmEthosDiscoveryFails,crmEthosPeriodsFails,crmEthosTransportFailure -Scope Global -ErrorAction SilentlyContinue
}
