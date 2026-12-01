# Synthetic fixture and mocked HTTP; never reads campus records or sends live requests.
$ErrorActionPreference = 'Stop'
$project = Split-Path -Parent $PSScriptRoot
$fixture = Join-Path ([IO.Path]::GetTempPath()) ('crm-application-submit-test-' + [Guid]::NewGuid().ToString('N'))
foreach ($dir in @('scripts','config','storage')) { [IO.Directory]::CreateDirectory((Join-Path $fixture $dir)) | Out-Null }
function Write-Fixture($path, $data) { [IO.File]::WriteAllText((Join-Path $fixture $path), ($data | ConvertTo-Json -Depth 16), [Text.UTF8Encoding]::new($false)) }
function Reset-Fixture {
    foreach ($path in @('storage\colleague-test-application-result.json','posted.txt')) { if ([IO.File]::Exists((Join-Path $fixture $path))) { [IO.File]::Delete((Join-Path $fixture $path)) } }
    [IO.File]::WriteAllText((Join-Path $fixture 'calls.txt'), '')
    Write-Fixture 'config\ethos.local.json' @{sis='colleague';api_key='MOCK_SECRET'}
    $hash = (Get-FileHash -LiteralPath (Join-Path $fixture 'config\ethos.local.json') -Algorithm SHA256).Hash.ToLowerInvariant()
    Write-Fixture 'storage\colleague-test-prepared.json' @{mode='prepare-only';connection='ethos-default';connectionRevision=$hash;personRequest=@{private='PRIVATE_PAYLOAD'};applicationTemplate=@{id='00000000-0000-0000-0000-000000000000';applicant=@{id=$null};academicPeriod=@{id='33333333-3333-4333-8333-333333333333'};applicationAcademicPrograms=@(@{program=@{id='44444444-4444-4444-8444-444444444444'}});referenceId='CRM-TEST-0123456789abcdef'}}
    $caseHash = (Get-FileHash -LiteralPath (Join-Path $fixture 'storage\colleague-test-prepared.json') -Algorithm SHA256).Hash.ToLowerInvariant()
    Write-Fixture 'storage\colleague-test-person-result.json' @{connection='ethos-default';caseHash=$caseHash;personId='22222222-2222-4222-8222-222222222222';requestId='11111111-1111-4111-8111-111111111111';outcome='newPerson';verifiedAt='2026-11-11T00:00:00Z';verifiedFields=@('legalFirstName','legalLastName','dateOfBirth')}
    Write-Fixture 'scenario.json' @{}
}
function Run-Fixture($action, $expected, $code = 0) {
    $lines = & powershell.exe -NoProfile -ExecutionPolicy Bypass -File (Join-Path $fixture 'scripts\submit-colleague-test-application.ps1') $action 2>&1 | Out-String
    if ($LASTEXITCODE -ne $code -or $lines -notmatch $expected -or $lines -match 'MOCK_SECRET|PRIVATE_PAYLOAD|11111111-1111|22222222-2222|55555555-5555') { throw ('Unexpected application script result: ' + $lines) }
}
try {
    Copy-Item -LiteralPath (Join-Path $project 'scripts\submit-colleague-test-application.ps1') -Destination (Join-Path $fixture 'scripts\submit-colleague-test-application.ps1')
    $mock = @'
param([switch]$ConnectionOnly,[string]$ConnectionId)
$settings = @{api_key='MOCK_SECRET'}
function Invoke-EthosCheck {
    param($Path,$Method,$Credential,$Accept,$Body,$ContentType)
    $fixtureRoot = Split-Path -Parent $PSScriptRoot
    [IO.File]::AppendAllText((Join-Path $fixtureRoot 'calls.txt'), "$Method $Path`n")
    $scenario = Get-Content -LiteralPath (Join-Path $fixtureRoot 'scenario.json') -Raw | ConvertFrom-Json
    if ($Path -eq '/auth') { return @{Content='mock.header.signature'} }
    if ($Path -eq '/api/student-academic-programs/77777777-7777-4777-8777-777777777777' -and $Method -eq 'GET') {
        $linked = @{id='77777777-7777-4777-8777-777777777777';student=@{id='22222222-2222-4222-8222-222222222222'};program=@{id='44444444-4444-4444-8444-444444444444'}}
        if ($scenario.badProgram) { $linked.program.id='88888888-8888-4888-8888-888888888888' }
        if ($scenario.badLinkedStudent) { $linked.student.id='66666666-6666-4666-8666-666666666666' }
        return @{Content=($linked | ConvertTo-Json -Depth 8)}
    }
    if ($Path -notlike '/api/admission-applications*') { throw 'Unexpected person or resource operation' }
    if ($Method -eq 'GET' -and $Path -like '*limit=1&offset=0*') {
        if ($Accept -eq 'application/vnd.hedtech.integration.v16.2.0+json') { throw 'Ethos GET /api/admission-applications failed (HTTP 405). Method not allowed.' }
        return @{StatusCode=200;Headers=@{'X-Media-Type'='application/vnd.hedtech.integration.v16.1.0+json'};Content='PRIVATE_PAYLOAD'}
    }
    $application = @{id='55555555-5555-4555-8555-555555555555';applicant=@{id='22222222-2222-4222-8222-222222222222'};academicPeriod=@{id='33333333-3333-4333-8333-333333333333'};applicationAcademicPrograms=@(@{id='77777777-7777-4777-8777-777777777777'});referenceId='CRM-TEST-0123456789abcdef'}
    if ($Method -eq 'GET' -and $Path -like '*criteria=*') {
        if ($Path -notmatch 'limit=100&offset=0' -or $Path -notmatch '22222222-2222-4222-8222-222222222222') { throw 'Applicant query not bounded and scoped' }
        if ($scenario.preexisting -or [IO.File]::Exists((Join-Path $fixtureRoot 'posted.txt'))) { return @{Headers=@{'X-Total-Count'='1'};Content='['+($application | ConvertTo-Json -Depth 8 -Compress)+']'} }
        return @{Headers=@{'X-Total-Count'='0'};Content='[]'}
    }
    if ($Method -eq 'POST' -and $Path -eq '/api/admission-applications') {
        $bodyObject = $Body | ConvertFrom-Json
        if ($ContentType -ne 'application/vnd.hedtech.integration.admission-applications-submissions.v1+json' -or $Accept -ne 'application/vnd.hedtech.integration.v16.1.0+json' -or $bodyObject.applicant.id -ne $application.applicant.id -or $bodyObject.referenceId -ne $application.referenceId -or $Body -match 'PRIVATE_PAYLOAD|dateOfBirth|ssn') { throw 'Invalid application submission contract' }
        if ($scenario.methodRejected) { throw 'Ethos POST /api/admission-applications failed (HTTP 405). Check resource versions.' }
        if ($scenario.configurationRejected) { throw 'Ethos POST /api/admission-applications failed (HTTP 400). Check detailed server error.' }
        [IO.File]::WriteAllText((Join-Path $fixtureRoot 'posted.txt'), 'created')
        if ($scenario.timeout) { throw 'Ethos POST /api/admission-applications failed (no HTTP response; transport: Timeout). Check connection.' }
        if ($scenario.malformed) { return @{Content='{}'} }
        return @{Content=($application | ConvertTo-Json -Depth 8)}
    }
    if ($Method -ne 'GET' -or $Path -ne '/api/admission-applications/55555555-5555-4555-8555-555555555555') { throw 'Unexpected application request' }
    if ($scenario.badReference) { $application.referenceId='OTHER' }
    if ($scenario.badVerification) { $application.applicant.id='66666666-6666-4666-8666-666666666666' }
    return @{Content=($application | ConvertTo-Json -Depth 8)}
}
'@
    [IO.File]::WriteAllText((Join-Path $fixture 'scripts\test-ethos.ps1'), $mock, [Text.UTF8Encoding]::new($false))
    Reset-Fixture
    Run-Fixture '-Inspect' 'GET representation Default : HTTP 200'
    if ([IO.File]::Exists((Join-Path $fixture 'storage\colleague-test-application-result.json')) -or [IO.File]::Exists((Join-Path $fixture 'posted.txt'))) { throw 'Inspection changed a receipt or submitted an application' }
    Run-Fixture '-Submit' 'TEST admission application verified'
    Run-Fixture '-Submit' 'already been started' 1
    Run-Fixture '-Status' 'TEST admission application verified'
    Run-Fixture '-RetryRejected' 'Retry refused' 1
    $calls = Get-Content -LiteralPath (Join-Path $fixture 'calls.txt')
    if (@($calls | Where-Object { $_ -eq 'POST /api/admission-applications' }).Count -ne 1) { throw 'Application was posted more than once' }
    Reset-Fixture
    Write-Fixture 'scenario.json' @{preexisting=$true}
    Run-Fixture '-Submit' 'already exists' 1
    if ([IO.File]::Exists((Join-Path $fixture 'posted.txt'))) { throw 'Existing application did not prevent POST' }
    foreach ($failure in @('timeout','malformed')) {
        Reset-Fixture
        Write-Fixture 'scenario.json' @{$failure=$true}
        Run-Fixture '-Submit' $(if ($failure -eq 'timeout') { 'Timeout' } else { 'no usable application GUID' }) 1
        Run-Fixture '-Submit' 'already been started' 1
        Run-Fixture '-RetryRejected' 'Retry refused' 1
        Write-Fixture 'scenario.json' @{}
        Run-Fixture '-Status' 'TEST admission application verified'
    }
    Reset-Fixture
    Write-Fixture 'scenario.json' @{methodRejected=$true}
    Run-Fixture '-Submit' 'HTTP 405' 1
    Write-Fixture 'scenario.json' @{}
    Run-Fixture '-RetryRejected' 'TEST admission application verified'
    Run-Fixture '-RetryRejected' 'Retry refused' 1
    $calls = Get-Content -LiteralPath (Join-Path $fixture 'calls.txt')
    if (@($calls | Where-Object { $_ -eq 'POST /api/admission-applications' }).Count -ne 2) { throw 'Method rejection retry did not send exactly one additional POST' }
    Reset-Fixture
    Write-Fixture 'scenario.json' @{configurationRejected=$true}
    Run-Fixture '-Submit' 'HTTP 400' 1
    Run-Fixture '-RetryRejected' 'Retry refused' 1
    $rejectedReceipt = Get-Content -LiteralPath (Join-Path $fixture 'storage\colleague-test-application-result.json') -Raw | ConvertFrom-Json
    $rejectedReceipt.outcome='configurationRejected'; $rejectedReceipt.failureHttpStatus=400
    $rejectedReceipt | Add-Member -NotePropertyName failureReason -NotePropertyValue 'CDAM_DEFAULT_APPLICATION_STATUS_MISSING'
    Write-Fixture 'storage\colleague-test-application-result.json' $rejectedReceipt
    Write-Fixture 'scenario.json' @{preexisting=$true}
    Run-Fixture '-RetryRejected' 'already exists' 1
    Write-Fixture 'scenario.json' @{}
    Run-Fixture '-RetryRejected' 'TEST admission application verified'
    Run-Fixture '-RetryRejected' 'Retry refused' 1
    $calls = Get-Content -LiteralPath (Join-Path $fixture 'calls.txt')
    if (@($calls | Where-Object { $_ -eq 'POST /api/admission-applications' }).Count -ne 2) { throw 'CDAM rejection recovery sent an unexpected number of POSTs' }
    Reset-Fixture
    Write-Fixture 'scenario.json' @{configurationRejected=$true}
    Run-Fixture '-Submit' 'HTTP 400' 1
    $staffReceipt = Get-Content -LiteralPath (Join-Path $fixture 'storage\colleague-test-application-result.json') -Raw | ConvertFrom-Json
    $staffReceipt.outcome='configurationRejected'; $staffReceipt.failureHttpStatus=400
    $staffReceipt | Add-Member -NotePropertyName failureReason -NotePropertyValue 'CDAM_DEFAULT_APPLICATION_STATUS_STAFF_MISSING'
    Write-Fixture 'storage\colleague-test-application-result.json' $staffReceipt
    Write-Fixture 'scenario.json' @{preexisting=$true}
    Run-Fixture '-RetryRejected' 'already exists' 1
    Write-Fixture 'scenario.json' @{}
    Run-Fixture '-RetryRejected' 'TEST admission application verified'
    Run-Fixture '-RetryRejected' 'Retry refused' 1
    Reset-Fixture
    Write-Fixture 'scenario.json' @{badVerification=$true}
    Run-Fixture '-Submit' 'Fields requiring review: applicant. An application GUID is recorded; do not submit again.' 1
    Run-Fixture '-Submit' 'already been started' 1
    Reset-Fixture
    $person = Get-Content -LiteralPath (Join-Path $fixture 'storage\colleague-test-person-result.json') -Raw | ConvertFrom-Json
    $person.outcome = 'reviewRequired'; Write-Fixture 'storage\colleague-test-person-result.json' $person
    Run-Fixture '-Submit' 'verified new-person receipt' 1
    if ((Get-Content -LiteralPath (Join-Path $fixture 'calls.txt') -Raw).Length -ne 0) { throw 'Unverified person reached HTTP operations' }
    foreach ($review in @('badProgram','badLinkedStudent')) {
        Reset-Fixture
        Write-Fixture 'scenario.json' @{$review=$true}
        $expected = switch ($review) { 'badProgram' { 'Fields requiring review: program' }; 'badReference' { 'Fields requiring review: reference' }; 'badLinkedStudent' { 'Linked program identity could not be verified' } }
        Run-Fixture '-Submit' $expected 1
        Run-Fixture '-RetryRejected' 'Retry refused' 1
        Run-Fixture '-Status' $expected 1
        $calls = Get-Content -LiteralPath (Join-Path $fixture 'calls.txt')
        if (@($calls | Where-Object { $_ -eq 'POST /api/admission-applications' }).Count -ne 1) { throw 'Verification failure allowed a second POST' }
    }
    Reset-Fixture
    Write-Fixture 'scenario.json' @{badReference=$true}
    Run-Fixture '-Submit' 'CRM reference and Colleague source reference differ'
    $tracked = Get-Content -LiteralPath (Join-Path $fixture 'storage\colleague-test-application-result.json') -Raw | ConvertFrom-Json
    if ($tracked.referenceId -cne 'CRM-TEST-0123456789abcdef' -or $tracked.sourceReferenceId -cne 'OTHER' -or $tracked.referenceMatchesSubmitted -ne $false -or $tracked.outcome -ne 'verified') { throw 'Separate reference tracking failed' }
    Run-Fixture '-Status' 'TEST admission application verified'
    Run-Fixture '-RetryRejected' 'Retry refused' 1
    Write-Fixture 'scenario.json' @{}
    Run-Fixture '-Status' 'Fields requiring review: source reference changed' 1
    $calls = Get-Content -LiteralPath (Join-Path $fixture 'calls.txt')
    if (@($calls | Where-Object { $_ -eq 'POST /api/admission-applications' }).Count -ne 1) { throw 'Reference tracking repeated a POST' }
    Write-Output 'Application submission tests passed: verified person/config binding, fixed payload, duplicate preflight, single POST, read-back verification, timeout/response recovery, and rejection of unresolved people. No live HTTP.'
} finally {
    $resolvedFixture = [IO.Path]::GetFullPath($fixture)
    $resolvedTemp = [IO.Path]::GetFullPath([IO.Path]::GetTempPath()).TrimEnd('\') + '\'
    if ($resolvedFixture.StartsWith($resolvedTemp, [StringComparison]::OrdinalIgnoreCase) -and [IO.Path]::GetFileName($resolvedFixture).StartsWith('crm-application-submit-test-')) { Remove-Item -LiteralPath $resolvedFixture -Recurse -Force }
}
