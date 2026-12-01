[CmdletBinding()]
param([switch]$Submit, [switch]$Status, [switch]$RetryRejected, [switch]$Inspect)

# Native TEST CLI only. Creates an application for an already verified person; never creates a person.
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$receiptPath = Join-Path $root 'storage\colleague-test-application-result.json'
$token = $null
function Test-ApplicationGuid($value) { return $value -is [string] -and $value -match '^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$' -and $value -ne '00000000-0000-0000-0000-000000000000' }
function Test-RetryableApplicationRejection($value) {
    if (!$value -or $value.applicationId) { return $false }
    return ($value.outcome -eq 'methodRejected' -and $value.failureHttpStatus -eq 405) -or
        ($value.outcome -eq 'configurationRejected' -and $value.failureHttpStatus -eq 400 -and $value.failureReason -in @('CDAM_DEFAULT_APPLICATION_STATUS_MISSING','CDAM_DEFAULT_APPLICATION_STATUS_STAFF_MISSING'))
}
function Save-ApplicationReceipt($receipt) {
    $temporary = $receiptPath + '.' + [Guid]::NewGuid().ToString('N') + '.tmp'
    try {
        [IO.File]::WriteAllText($temporary, ($receipt | ConvertTo-Json -Depth 8), [Text.UTF8Encoding]::new($false))
        [IO.File]::Replace($temporary, $receiptPath, [NullString]::Value)
    } finally { if ([IO.File]::Exists($temporary)) { [IO.File]::Delete($temporary) } }
}
function Test-ApplicationProgram($application) {
    # GET v16.1 links student-academic-programs; submissions v1 sends program.id.
    $links = @($application.applicationAcademicPrograms)
    if ($links.Count -eq 0 -or $links.Count -gt 50) { throw 'Application program links are missing or exceed verification bounds. Do not submit again.' }
    $matched = 0
    foreach ($link in $links) {
        if (!(Test-ApplicationGuid $link.id)) { throw 'Application program link is invalid. Do not submit again.' }
        $programResponse = Invoke-EthosCheck -Path ('/api/student-academic-programs/' + $link.id) -Method GET -Credential $token -Accept 'application/json'
        try { $studentProgram = $programResponse.Content | ConvertFrom-Json } catch { throw 'Linked program response is unreadable. Do not submit again.' }
        if ($studentProgram.id -cne $link.id -or $studentProgram.student.id -cne $personResult.personId -or !(Test-ApplicationGuid $studentProgram.program.id)) { throw 'Linked program identity could not be verified. Do not submit again.' }
        if ($studentProgram.program.id -ceq $payload.applicationAcademicPrograms[0].program.id) { $matched++ }
    }
    return $matched -eq 1
}
function Read-ApplicantApplications {
    $criteria = [Uri]::EscapeDataString((@{applicant=@{id=$personResult.personId}} | ConvertTo-Json -Compress))
    $page = Invoke-EthosCheck -Path ("/api/admission-applications?limit=100&offset=0&criteria=$criteria") -Method GET -Credential $token -Accept 'application/vnd.hedtech.integration.v16.1.0+json'
    $count = [string]($page.Headers['X-Total-Count'] -join '')
    if ($count -notmatch '^\d+$' -or [long]$count -gt 100 -or ([string]$page.Content).Length -gt 8000000 -or !([string]$page.Content).TrimStart().StartsWith('[')) { throw 'The applicant application lookup could not be completed within its bounds. No automatic POST retry was made.' }
    try { $parsed = $page.Content | ConvertFrom-Json; $applications = @(); if ($null -ne $parsed) { $applications = @($parsed) } } catch { throw 'The applicant application lookup returned unreadable JSON.' }
    if ($applications.Count -ne [int]$count) { throw 'The applicant application lookup was incomplete. No automatic POST retry was made.' }
    foreach ($application in $applications) { if ($application.applicant.id -cne $personResult.personId) { throw 'The application query returned another applicant. Submission stopped.' } }
    return $applications
}
try {
    if (([int]$Submit.IsPresent + [int]$Status.IsPresent + [int]$RetryRejected.IsPresent + [int]$Inspect.IsPresent) -ne 1) { throw 'Choose -Submit, -Status, -Inspect, or -RetryRejected for a confirmed method/configuration rejection.' }
    try {
        $prepared = [IO.File]::ReadAllText((Join-Path $root 'storage\colleague-test-prepared.json')) | ConvertFrom-Json
        $personResult = [IO.File]::ReadAllText((Join-Path $root 'storage\colleague-test-person-result.json')) | ConvertFrom-Json
    } catch { throw 'The private prepared case or verified person receipt could not be read.' }
    if ($prepared.mode -ne 'prepare-only' -or $prepared.connection -notmatch '^[a-z][a-z0-9_-]{0,63}$') { throw 'The prepared TEST case is invalid.' }
    $caseHash = (Get-FileHash -LiteralPath (Join-Path $root 'storage\colleague-test-prepared.json') -Algorithm SHA256).Hash.ToLowerInvariant()
    if ($personResult.caseHash -cne $caseHash -or $personResult.connection -cne $prepared.connection -or !(Test-ApplicationGuid $personResult.personId) -or !(Test-ApplicationGuid $personResult.requestId) -or $personResult.outcome -ne 'newPerson' -or !$personResult.verifiedAt -or @('legalFirstName','legalLastName','dateOfBirth' | Where-Object { $_ -notin $personResult.verifiedFields }).Count -ne 0) { throw 'A verified new-person receipt bound to this preparation is required. Existing-person/review outcomes need separate review.' }
    $configPath = if ($prepared.connection -eq 'ethos-default') { Join-Path $root 'config\ethos.local.json' } else { Join-Path $root ("config\api-connections\" + $prepared.connection + '.json') }
    if (!(Test-Path -LiteralPath $configPath) -or (Get-FileHash -LiteralPath $configPath -Algorithm SHA256).Hash.ToLowerInvariant() -cne $prepared.connectionRevision) { throw 'The API configuration changed since preparation. Submission stopped.' }
    try { $profile = [IO.File]::ReadAllText($configPath) | ConvertFrom-Json } catch { throw 'The private configuration could not be read.' }
    if ($profile.sis -and $profile.sis -ne 'colleague') { throw 'This TEST operation supports Colleague only.' }
    $payload = $prepared.applicationTemplate
    if ($payload.id -ne '00000000-0000-0000-0000-000000000000' -or !(Test-ApplicationGuid $payload.academicPeriod.id) -or @($payload.applicationAcademicPrograms).Count -ne 1 -or !(Test-ApplicationGuid $payload.applicationAcademicPrograms[0].program.id) -or $payload.referenceId -notmatch '^CRM-TEST-[a-f0-9]{16}$') { throw 'The prepared application template is invalid.' }
    $payload = [PSCustomObject]@{id='00000000-0000-0000-0000-000000000000';applicant=@{id=$personResult.personId};academicPeriod=@{id=$payload.academicPeriod.id};applicationAcademicPrograms=@(@{program=@{id=$payload.applicationAcademicPrograms[0].program.id}});referenceId=$payload.referenceId}
    $receipt = $null
    if ([IO.File]::Exists($receiptPath)) {
        try { $receipt = [IO.File]::ReadAllText($receiptPath) | ConvertFrom-Json } catch { throw 'The existing application receipt is unreadable. Do not submit again.' }
        if ($Submit) { throw 'An application submission has already been started. Use -Status; do not repeat the POST.' }
        if ($receipt.caseHash -cne $caseHash -or $receipt.connection -cne $prepared.connection -or $receipt.personId -cne $personResult.personId -or $receipt.referenceId -cne $payload.referenceId) { throw 'The application receipt does not match this verified TEST case.' }
    }
    if ($Status -and !$receipt) { throw 'No application submission has been recorded.' }
    if ($RetryRejected -and !(Test-RetryableApplicationRejection $receipt)) { throw 'Retry refused: only a confirmed method rejection or missing CDAM status/staff default without an application GUID may be retried. Unknown/successful submissions remain protected.' }
    . (Join-Path $PSScriptRoot 'test-ethos.ps1') -ConnectionOnly -ConnectionId $prepared.connection
    $auth = Invoke-EthosCheck -Path '/auth' -Method POST -Credential $settings.api_key
    $token = ([string]$auth.Content).Trim().Trim('"'); $auth = $null
    if ($token -notmatch '^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$') { throw 'Authentication returned an unexpected token format. Contents are hidden.' }
    if ($Inspect) {
        $criteria = [Uri]::EscapeDataString((@{applicant=@{id=$personResult.personId}} | ConvertTo-Json -Compress))
        $path = "/api/admission-applications?limit=1&offset=0&criteria=$criteria"
        foreach ($accept in @('application/json','application/vnd.hedtech.integration.v16+json','application/vnd.hedtech.integration.v16.1.0+json','application/vnd.hedtech.integration.v16.2.0+json')) {
            $label = if ($accept -eq 'application/json') { 'Default' } else { ($accept -replace '^.*\.v','' -replace '\+json$','') }
            try {
                $inspection = Invoke-EthosCheck -Path $path -Method GET -Credential $token -Accept $accept
                $mediaType = [string]($inspection.Headers['X-Media-Type'] -join '')
                if ($mediaType -notmatch '^application/vnd\.hedtech\.integration\.v\d+(\.\d+){0,2}\+json$') { $mediaType = 'not supplied' }
                Write-Output ("GET representation $label : HTTP $($inspection.StatusCode); X-Media-Type: $mediaType")
            } catch {
                $httpMatch = [regex]::Match($_.Exception.Message, '\(HTTP (\d{3})\)')
                $code = if ($httpMatch.Success) { $httpMatch.Groups[1].Value } else { 'no HTTP response' }
                Write-Output ("GET representation $label : $code")
            }
        }
        Write-Output 'Inspection complete. Response bodies and identity details were hidden. No application POST was sent and the receipt was not changed.'
        return
    }
    if ($Submit -or $RetryRejected) {
        $applications = @(Read-ApplicantApplications)
        foreach ($application in $applications) {
            $sameProgram = Test-ApplicationProgram $application
            if ($application.referenceId -ceq $payload.referenceId -or ($application.academicPeriod.id -ceq $payload.academicPeriod.id -and $sameProgram)) { throw 'An application already exists for this reference or applicant/term/program. Inspect it in Colleague; no application POST was sent.' }
        }
        if ($RetryRejected) {
            try { $guard = [IO.File]::Open($receiptPath, [IO.FileMode]::Open, [IO.FileAccess]::ReadWrite, [IO.FileShare]::None) } catch { throw 'The application receipt is in use or unavailable. No retry was sent.' }
            try {
                $reader = [IO.StreamReader]::new($guard, [Text.Encoding]::UTF8, $true, 1024, $true)
                try { $current = $reader.ReadToEnd() | ConvertFrom-Json } finally { $reader.Dispose() }
                if ($current.caseHash -cne $caseHash -or $current.connection -cne $prepared.connection -or $current.personId -cne $personResult.personId -or $current.referenceId -cne $payload.referenceId -or !(Test-RetryableApplicationRejection $current)) { throw 'The receipt changed or is not a confirmed retryable rejection. No retry was sent.' }
                $receipt = $current; $receipt.outcome = 'submissionStarted'; $receipt.failureHttpStatus = $null
                $receipt | Add-Member -NotePropertyName retriedAt -NotePropertyValue ([DateTime]::UtcNow.ToString('o')) -Force
                $guard.Position = 0; $guard.SetLength(0)
                $bytes = [Text.Encoding]::UTF8.GetBytes(($receipt | ConvertTo-Json -Depth 8)); $guard.Write($bytes, 0, $bytes.Length); $guard.Flush($true)
            } finally { $guard.Dispose() }
        } else {
            $receipt = [PSCustomObject]@{format=1;connection=$prepared.connection;caseHash=$caseHash;personId=$personResult.personId;referenceId=$payload.referenceId;startedAt=[DateTime]::UtcNow.ToString('o');applicationId=$null;outcome='submissionStarted';failureHttpStatus=$null}
            try { $guard = [IO.File]::Open($receiptPath, [IO.FileMode]::CreateNew, [IO.FileAccess]::Write, [IO.FileShare]::None) } catch { throw 'An application receipt already exists or could not be created. No POST was sent.' }
            try { $bytes = [Text.Encoding]::UTF8.GetBytes(($receipt | ConvertTo-Json)); $guard.Write($bytes, 0, $bytes.Length); $guard.Flush($true) } finally { $guard.Dispose() }
        }
        # Fixed endpoint and representation; payload includes no names, DOB, or SSN.
        try {
            $response = Invoke-EthosCheck -Path '/api/admission-applications' -Method POST -Credential $token -Accept 'application/vnd.hedtech.integration.v16.1.0+json' -ContentType 'application/vnd.hedtech.integration.admission-applications-submissions.v1+json' -Body ($payload | ConvertTo-Json -Depth 12 -Compress)
        } catch {
            $receipt.outcome = 'submissionUnknown'
            if ($_.Exception.Message -match '^Ethos POST /api/admission-applications failed \(HTTP 405\)\.') { $receipt.outcome = 'methodRejected'; $receipt | Add-Member -NotePropertyName failureHttpStatus -NotePropertyValue 405 -Force }
            Save-ApplicationReceipt $receipt
            throw
        }
        try { $created = $response.Content | ConvertFrom-Json } catch { throw 'The application POST returned unreadable JSON. A record may exist. Use -Status, never repeat the POST.' }
        if (!(Test-ApplicationGuid $created.id)) { throw 'The application POST returned no usable application GUID. A record may exist. Use -Status, never repeat the POST.' }
        $receipt.applicationId = $created.id; $receipt.outcome = 'awaitingVerification'; Save-ApplicationReceipt $receipt
    }
    if (!(Test-ApplicationGuid $receipt.applicationId)) {
        $matches = @(Read-ApplicantApplications | Where-Object { $_.referenceId -ceq $payload.referenceId })
        if ($matches.Count -ne 1 -or !(Test-ApplicationGuid $matches[0].id)) { throw 'No unique application was found for this reference. Inspect Colleague before any retry; the receipt remains protected.' }
        $receipt.applicationId = $matches[0].id; Save-ApplicationReceipt $receipt
    }
    $response = Invoke-EthosCheck -Path ('/api/admission-applications/' + $receipt.applicationId) -Method GET -Credential $token -Accept 'application/vnd.hedtech.integration.v16.1.0+json'
    try { $saved = $response.Content | ConvertFrom-Json } catch { throw 'The application verification response is unreadable. Use -Status to retry this read.' }
    $mismatches = @(
        if ($saved.id -cne $receipt.applicationId) { 'application ID' }
        if ($saved.applicant.id -cne $personResult.personId) { 'applicant' }
        if ($saved.academicPeriod.id -cne $payload.academicPeriod.id) { 'term' }
        # Colleague GET maps referenceId to APPL.NO, independently of our submitted CRM reference.
        if ($saved.referenceId -isnot [string] -or [string]::IsNullOrWhiteSpace($saved.referenceId) -or $saved.referenceId.Length -gt 256 -or $saved.referenceId -match '[\x00-\x1F\x7F]') { 'source reference missing or invalid' }
        elseif ($receipt.PSObject.Properties['sourceReferenceId'] -and $saved.referenceId -cne $receipt.sourceReferenceId) { 'source reference changed' }
        if (!(Test-ApplicationProgram $saved)) { 'program' }
    )
    if ($mismatches.Count -gt 0) {
        throw ('The saved application did not match the expected applicant, reference, term, and program. Fields requiring review: ' + ($mismatches -join ', ') + '. An application GUID is recorded; do not submit again. Use -Status for read-only verification.')
    }
    $receipt | Add-Member -NotePropertyName sourceReferenceId -NotePropertyValue $saved.referenceId -Force
    $receipt | Add-Member -NotePropertyName referenceMatchesSubmitted -NotePropertyValue ($saved.referenceId -ceq $payload.referenceId) -Force
    $receipt.outcome = 'verified'; $receipt | Add-Member -NotePropertyName verifiedAt -NotePropertyValue ([DateTime]::UtcNow.ToString('o')) -Force; Save-ApplicationReceipt $receipt
    Write-Output 'TEST admission application verified in Colleague for the prepared applicant, term, and program. Application GUID saved privately.'
    if (!$receipt.referenceMatchesSubmitted) { Write-Output 'The CRM reference and Colleague source reference differ and are saved separately in the private receipt. The recorded application GUID identifies this application.' }
    Write-Output 'No person record was created by this script. Application processing used the TEST admissions integration defaults and normal Colleague rules.'
} catch {
    $message = $_.Exception.Message
    if ($_.InvocationInfo.ScriptName -notin @($PSCommandPath, (Join-Path $PSScriptRoot 'test-ethos.ps1'))) { $message = 'The TEST application operation could not complete. Inspect the private receipt; do not repeat the POST.' }
    Write-Output ('Application submission stopped: ' + $message)
    exit 1
} finally {
    $token = $null; $payload = $null; $prepared = $null; $response = $null; $saved = $null; $created = $null
    if ($settings) { $settings.api_key = $null }
}
