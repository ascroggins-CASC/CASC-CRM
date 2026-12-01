# Isolated temporary fixture, synthetic identity, and mocked HTTP. No live calls.
$ErrorActionPreference = 'Stop'
$project = Split-Path -Parent $PSScriptRoot
$fixture = Join-Path ([IO.Path]::GetTempPath()) ('crm-person-match-test-' + [Guid]::NewGuid().ToString('N'))
foreach ($dir in @('scripts','config','storage')) { [IO.Directory]::CreateDirectory((Join-Path $fixture $dir)) | Out-Null }
function Write-Fixture($path, $data) { [IO.File]::WriteAllText((Join-Path $fixture $path), ($data | ConvertTo-Json -Depth 16), [Text.UTF8Encoding]::new($false)) }
function Reset-Fixture($outcome = 'newPerson') {
    $receipt = Join-Path $fixture 'storage\colleague-test-person-result.json'
    if ([IO.File]::Exists($receipt)) { [IO.File]::Delete($receipt) }
    [IO.File]::WriteAllText((Join-Path $fixture 'calls.txt'), '')
    Write-Fixture 'config\ethos.local.json' @{sis='colleague';api_key='MOCK_SECRET'}
    $hash = (Get-FileHash -LiteralPath (Join-Path $fixture 'config\ethos.local.json') -Algorithm SHA256).Hash.ToLowerInvariant()
    Write-Fixture 'storage\colleague-test-prepared.json' @{mode='prepare-only';connection='ethos-default';connectionRevision=$hash;personRequest=@{id='00000000-0000-0000-0000-000000000000';names=@{legal=@{firstName='Synthetic';lastName='Applicant'}};matchingCriteria=@{dateOfBirth='1990-01-01';credential=@{type='ssn';value='000000000'}}}}
    Write-Fixture 'scenario.json' @{outcome=$outcome;failPost=$false;failGet=$false;badPost=$false}
}
function Run-Fixture($action, $expected, $code = 0) {
    $lines = & powershell.exe -NoProfile -ExecutionPolicy Bypass -File (Join-Path $fixture 'scripts\match-colleague-test.ps1') $action 2>&1 | Out-String
    if ($LASTEXITCODE -ne $code -or $lines -notmatch $expected -or $lines -match 'MOCK_SECRET|000000000|PRIVATE_BODY|11111111-1111|22222222-2222') { throw ('Unexpected script outcome: ' + $lines) }
}
try {
    Copy-Item -LiteralPath (Join-Path $project 'scripts\match-colleague-test.ps1') -Destination (Join-Path $fixture 'scripts\match-colleague-test.ps1')
    $mock = @'
param([switch]$ConnectionOnly,[string]$ConnectionId)
$settings = @{api_key='MOCK_SECRET'}
function Invoke-EthosCheck {
    param($Path,$Method,$Credential,$Accept,$Body,$ContentType)
    $fixtureRoot = Split-Path -Parent $PSScriptRoot
    [IO.File]::AppendAllText((Join-Path $fixtureRoot 'calls.txt'), "$Method $Path`n")
    $scenario = Get-Content -LiteralPath (Join-Path $fixtureRoot 'scenario.json') -Raw | ConvertFrom-Json
    if ($Path -eq '/auth') { return @{Content='mock.header.signature'} }
    if ($Method -eq 'GET' -and $Path -eq '/api/persons/22222222-2222-4222-8222-222222222222') {
        if ($Accept -ne 'application/vnd.hedtech.integration.v12+json') { throw 'Wrong person representation' }
        $first = if ($scenario.wrongName) { 'Different' } else { 'Synthetic' }
        return @{Content=(@{id='22222222-2222-4222-8222-222222222222';names=@(@{type=@{category='legal'};firstName=$first;lastName='Applicant'});dateOfBirth='1990-01-01';credentials=@()} | ConvertTo-Json -Depth 8)}
    }
    if ($Method -eq 'GET' -and $Path -eq '/api/person-matching-requests?limit=100&offset=0') {
        $receipt = Get-Content -LiteralPath (Join-Path $fixtureRoot 'storage\colleague-test-person-result.json') -Raw | ConvertFrom-Json
        $time = if ($receipt.previousDenial.retriedAt) { $receipt.previousDenial.retriedAt } else { $receipt.startedAt }
        return @{Headers=@{'X-Total-Count'='1'};Content=('[{"id":"11111111-1111-4111-8111-111111111111","metadata":{"createdOn":"' + $time + '"},"person":{"id":"22222222-2222-4222-8222-222222222222"},"outcomes":[]}]')}
    }
    if ($Method -eq 'POST' -and $Path -eq '/api/person-matching-requests') {
        if ($ContentType -ne 'application/vnd.hedtech.integration.person-matching-requests-initiations-prospects.v1+json' -or $Accept -ne 'application/vnd.hedtech.integration.v1+json' -or $Credential -ne 'mock.header.signature' -or ($Body | ConvertFrom-Json).matchingCriteria.credential.value -ne '000000000') { throw 'Mock request validation failed' }
        if ($scenario.failPost) { throw 'Ethos POST /api/person-matching-requests failed (no HTTP response; transport: Timeout). The result is unknown.' }
        if ($scenario.forbidden) { throw 'Ethos POST /api/person-matching-requests failed (HTTP 403). Check permissions.' }
        if ($scenario.badPost) { return @{Content='{}'} }
        return @{Content='{"id":"11111111-1111-4111-8111-111111111111"}'}
    }
    if ($Method -ne 'GET' -or $Path -ne '/api/person-matching-requests/11111111-1111-4111-8111-111111111111') { throw 'Unexpected write or resource requested' }
    if ($scenario.failGet) { throw 'Ethos GET /api/person-matching-requests failed (HTTP 403). Check permissions.' }
    return @{Content=(@{id='11111111-1111-4111-8111-111111111111';person=@{id='22222222-2222-4222-8222-222222222222'};outcomes=@(@{type='initial';status=$scenario.outcome;date='2026-11-11T00:00:00Z'})} | ConvertTo-Json -Depth 6)}
}
'@
    [IO.File]::WriteAllText((Join-Path $fixture 'scripts\test-ethos.ps1'), $mock, [Text.UTF8Encoding]::new($false))
    foreach ($outcome in @('newPerson','existingPerson','reviewRequired','rejectedRequest')) {
        Reset-Fixture $outcome
        Run-Fixture '-Submit' "Person matching outcome: $outcome"
        Run-Fixture '-Submit' 'already been started' 1
        Run-Fixture '-RetryDenied' 'Retry refused' 1
        Run-Fixture '-Status' "Person matching outcome: $outcome"
        Run-Fixture '-FindRecent' 'lookup found 1'
        $calls = Get-Content -LiteralPath (Join-Path $fixture 'calls.txt')
        if (@($calls | Where-Object { $_ -eq 'POST /api/person-matching-requests' }).Count -ne 1 -or @($calls | Where-Object { $_ -like '*admission-applications*' }).Count -ne 0) { throw 'Duplicate person or unexpected application POST' }
        $receipt = Get-Content -LiteralPath (Join-Path $fixture 'storage\colleague-test-person-result.json') -Raw | ConvertFrom-Json
        if ($outcome -in @('reviewRequired','rejectedRequest') -and $null -ne $receipt.personId) { throw 'Unresolved request yielded an applicant identity' }
    }
    Reset-Fixture
    Write-Fixture 'scenario.json' @{failPost=$true}
    Run-Fixture '-Submit' 'result is unknown' 1
    Run-Fixture '-Submit' 'already been started' 1
    Run-Fixture '-Status' 'No matching request GUID' 1
    Run-Fixture '-RetryDenied' 'Retry refused' 1
    Reset-Fixture
    Write-Fixture 'scenario.json' @{forbidden=$true}
    Run-Fixture '-Submit' 'HTTP 403' 1
    Write-Fixture 'scenario.json' @{outcome='newPerson'}
    Run-Fixture '-RetryDenied' 'Person matching outcome: newPerson'
    Run-Fixture '-RetryDenied' 'Retry refused' 1
    $calls = Get-Content -LiteralPath (Join-Path $fixture 'calls.txt')
    if (@($calls | Where-Object { $_ -eq 'POST /api/person-matching-requests' }).Count -ne 2) { throw 'Denied retry did not send exactly one additional POST' }
    Reset-Fixture
    Write-Fixture 'scenario.json' @{badPost=$true}
    Run-Fixture '-Submit' 'did not return a valid request GUID' 1
    Run-Fixture '-Submit' 'already been started' 1
    Run-Fixture '-FindRecent' 'lookup found 1'
    Run-Fixture '-RetryDenied' 'Retry refused' 1
    Write-Fixture 'scenario.json' @{outcome='newPerson'}
    Run-Fixture '-RecoverCandidate' 'Existing person verified'
    Run-Fixture '-RecoverCandidate' 'requires an unresolved receipt' 1
    Run-Fixture '-Status' 'Person matching outcome: newPerson'
    $calls = Get-Content -LiteralPath (Join-Path $fixture 'calls.txt')
    if (@($calls | Where-Object { $_ -eq 'POST /api/person-matching-requests' }).Count -ne 1) { throw 'Recovery repeated a matching POST' }
    Reset-Fixture
    Write-Fixture 'scenario.json' @{badPost=$true}
    Run-Fixture '-Submit' 'did not return a valid request GUID' 1
    Run-Fixture '-FindRecent' 'lookup found 1'
    Write-Fixture 'scenario.json' @{outcome='newPerson';wrongName=$true}
    Run-Fixture '-RecoverCandidate' 'does not match the prepared applicant' 1
    $receipt = Get-Content -LiteralPath (Join-Path $fixture 'storage\colleague-test-person-result.json') -Raw | ConvertFrom-Json
    if ($receipt.requestId -or $receipt.personId) { throw 'Mismatched identity changed the receipt' }
    Reset-Fixture
    Write-Fixture 'scenario.json' @{failGet=$true}
    Run-Fixture '-Submit' 'HTTP 403' 1
    Write-Fixture 'scenario.json' @{outcome='newPerson'}
    Run-Fixture '-Status' 'Person matching outcome: newPerson'
    Reset-Fixture
    Write-Fixture 'config\ethos.local.json' @{sis='banner';api_key='MOCK_SECRET'}
    Run-Fixture '-Submit' 'configuration changed' 1
    Write-Output 'Person matching tests passed: new/existing/review/rejected outcomes, redaction, single POST guard, timeout protection, configuration binding, and read-only status recovery. No live HTTP calls.'
} finally {
    $resolvedFixture = [IO.Path]::GetFullPath($fixture)
    $resolvedTemp = [IO.Path]::GetFullPath([IO.Path]::GetTempPath()).TrimEnd('\') + '\'
    if ($resolvedFixture.StartsWith($resolvedTemp, [StringComparison]::OrdinalIgnoreCase) -and [IO.Path]::GetFileName($resolvedFixture).StartsWith('crm-person-match-test-')) { Remove-Item -LiteralPath $resolvedFixture -Recurse -Force }
}
