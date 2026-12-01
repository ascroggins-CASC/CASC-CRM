[CmdletBinding()]
param([switch]$Submit, [switch]$Status, [switch]$RetryDenied, [switch]$FindRecent, [switch]$RecoverCandidate)

# Native CLI TEST operation. Not exposed through the demo role simulator or web routes.
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$receiptPath = Join-Path $root 'storage\colleague-test-person-result.json'
$token = $null
function Test-ResultGuid($value) {
    return $value -is [string] -and $value -match '^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$' -and $value -ne '00000000-0000-0000-0000-000000000000'
}
function Save-Result($result) {
    $temporary = $receiptPath + '.' + [Guid]::NewGuid().ToString('N') + '.tmp'
    try {
        [IO.File]::WriteAllText($temporary, ($result | ConvertTo-Json -Depth 8), [Text.UTF8Encoding]::new($false))
        [IO.File]::Replace($temporary, $receiptPath, [NullString]::Value)
    } finally { if ([IO.File]::Exists($temporary)) { [IO.File]::Delete($temporary) } }
}
try {
    if (([int]$Submit.IsPresent + [int]$Status.IsPresent + [int]$RetryDenied.IsPresent + [int]$FindRecent.IsPresent + [int]$RecoverCandidate.IsPresent) -ne 1) { throw 'Choose -Submit, -Status, -FindRecent, -RecoverCandidate, or -RetryDenied for a recorded HTTP 403 denial. No application is submitted by this script.' }
    try { $prepared = [IO.File]::ReadAllText((Join-Path $root 'storage\colleague-test-prepared.json')) | ConvertFrom-Json }
    catch { throw 'Prepare the TEST case first. The private preparation file could not be read.' }
    if ($prepared.mode -ne 'prepare-only' -or $prepared.connection -notmatch '^[a-z][a-z0-9_-]{0,63}$') { throw 'The TEST preparation is invalid. Run preparation again.' }
    $configPath = if ($prepared.connection -eq 'ethos-default') { Join-Path $root 'config\ethos.local.json' } else { Join-Path $root ("config\api-connections\" + $prepared.connection + '.json') }
    if (!(Test-Path -LiteralPath $configPath) -or (Get-FileHash -LiteralPath $configPath -Algorithm SHA256).Hash.ToLowerInvariant() -cne $prepared.connectionRevision) { throw 'The API configuration changed. Prepare the TEST case again before proceeding.' }
    try { $profile = [IO.File]::ReadAllText($configPath) | ConvertFrom-Json } catch { throw 'The private configuration could not be read.' }
    if ($profile.sis -and $profile.sis -ne 'colleague') { throw 'This test supports Colleague only.' }
    $profile = $null
    $caseHash = (Get-FileHash -LiteralPath (Join-Path $root 'storage\colleague-test-prepared.json') -Algorithm SHA256).Hash.ToLowerInvariant()
    $receipt = $null
    if ([IO.File]::Exists($receiptPath)) {
        try { $receipt = [IO.File]::ReadAllText($receiptPath) | ConvertFrom-Json } catch { throw 'The existing submission receipt could not be read. Inspect it locally; do not resubmit.' }
        if ($Submit) { throw 'A person submission has already been started. Use -Status; do not repeat the POST.' }
        if ($receipt.caseHash -cne $caseHash -or $receipt.connection -cne $prepared.connection) { throw 'The preparation no longer matches the submission receipt. Restore the original preparation before checking status.' }
    }
    if ($Status -and (!$receipt -or !(Test-ResultGuid $receipt.requestId))) { throw 'No matching request GUID is recorded. If a submission was attempted, inspect PERSON.MATCH.REQUEST in Colleague before any retry; its outcome may be unknown.' }
    if ($RetryDenied -and (!$receipt -or $receipt.outcome -ne 'permissionDenied' -or $receipt.failureHttpStatus -ne 403 -or $receipt.requestId -or $receipt.personId)) { throw 'Retry refused: only a recorded HTTP 403 denial without a request/person GUID may be retried. Unknown or successful submissions remain protected.' }
    if ($FindRecent -and !$receipt) { throw 'There is no prior attempt to locate. No matching request was sent.' }
    if ($RecoverCandidate -and (!$receipt -or $receipt.requestId -or $receipt.personId)) { throw 'Candidate recovery requires an unresolved receipt. Use -Status for an already recorded request.' }
    . (Join-Path $PSScriptRoot 'test-ethos.ps1') -ConnectionOnly -ConnectionId $prepared.connection
    $auth = Invoke-EthosCheck -Path '/auth' -Method POST -Credential $settings.api_key
    $token = ([string]$auth.Content).Trim().Trim('"'); $auth = $null
    if ($token -notmatch '^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$') { throw 'Authentication returned an unexpected token format. Contents are hidden.' }
    if ($RecoverCandidate) {
        try { $found = [IO.File]::ReadAllText((Join-Path $root 'storage\colleague-test-request-candidates.json')) | ConvertFrom-Json } catch { throw 'Run -FindRecent first. The candidate file could not be read.' }
        if ($found.caseHash -cne $caseHash -or $found.connection -cne $prepared.connection -or @($found.candidates).Count -ne 1) { throw 'Recovery requires exactly one candidate from this preparation and connection. No receipt was changed.' }
        $candidate = $found.candidates[0]
        if (!(Test-ResultGuid $candidate.requestId) -or !(Test-ResultGuid $candidate.personId)) { throw 'The candidate has no resolved person. Inspect the matching request in Colleague.' }
        $response = Invoke-EthosCheck -Path ('/api/person-matching-requests/' + $candidate.requestId) -Method GET -Credential $token -Accept 'application/vnd.hedtech.integration.v1+json'
        try { $matched = $response.Content | ConvertFrom-Json } catch { throw 'The candidate matching result could not be read. No receipt was changed.' }
        $outcomes = @($matched.outcomes | Where-Object { $_.type -eq 'final' })
        if ($outcomes.Count -eq 0) { $outcomes = @($matched.outcomes | Where-Object { $_.type -eq 'initial' }) }
        if ($matched.id -cne $candidate.requestId -or $matched.person.id -cne $candidate.personId -or $outcomes.Count -ne 1 -or $outcomes[0].status -notin @('newPerson','existingPerson')) { throw 'The candidate is unresolved or changed. Inspect Colleague; no receipt was changed.' }
        $response = Invoke-EthosCheck -Path ('/api/persons/' + $candidate.personId) -Method GET -Credential $token -Accept 'application/vnd.hedtech.integration.v12+json'
        try { $personRecord = $response.Content | ConvertFrom-Json } catch { throw 'The candidate person could not be read. No receipt was changed.' }
        $legal = @($personRecord.names | Where-Object { $_.type.category -eq 'legal' })
        $expectedName = $prepared.personRequest.names.legal
        if ($personRecord.id -cne $candidate.personId -or $legal.Count -ne 1 -or !$legal[0].firstName -or !$legal[0].lastName -or $legal[0].firstName.Trim() -ine $expectedName.firstName.Trim() -or $legal[0].lastName.Trim() -ine $expectedName.lastName.Trim() -or $personRecord.dateOfBirth -cne $prepared.personRequest.matchingCriteria.dateOfBirth) { throw 'The candidate legal name or date of birth does not match the prepared applicant. No receipt was changed.' }
        $ssns = @($personRecord.credentials | Where-Object { $_.type -eq 'ssn' })
        foreach ($ssn in $ssns) { if (($ssn.value -replace '[ -]', '') -cne $prepared.personRequest.matchingCriteria.credential.value) { throw 'The returned SSN does not match the prepared applicant. No receipt was changed.' } }
        $latest = [IO.File]::ReadAllText($receiptPath) | ConvertFrom-Json
        if ($latest.caseHash -cne $caseHash -or $latest.connection -cne $prepared.connection -or $latest.requestId -or $latest.personId) { throw 'The receipt changed during verification. No receipt was changed by this recovery.' }
        $latest.requestId = $candidate.requestId; $latest.personId = $candidate.personId; $latest.outcome = $outcomes[0].status
        $latest | Add-Member -NotePropertyName verifiedAt -NotePropertyValue ([DateTime]::UtcNow.ToString('o')) -Force
        $latest | Add-Member -NotePropertyName verifiedFields -NotePropertyValue @('legalFirstName','legalLastName','dateOfBirth') -Force
        Save-Result $latest
        Write-Output ('Existing person verified against prepared legal name and date of birth. Matching outcome: ' + $latest.outcome + '.')
        Write-Output 'Request and person GUIDs recovered privately. No person, matching request, or admission application was created or updated in Colleague.'
        return
    }
    if ($FindRecent) {
        $attemptTime = if ($receipt.previousDenial.retriedAt) { $receipt.previousDenial.retriedAt } else { $receipt.startedAt }
        try { $attemptTime = [DateTimeOffset]::Parse($attemptTime) } catch { throw 'The prior attempt has no valid timestamp. Inspect Colleague manually.' }
        $candidates = [System.Collections.Generic.List[object]]::new()
        $offset = 0; $expected = $null
        do {
            $page = Invoke-EthosCheck -Path ("/api/person-matching-requests?limit=100&offset=$offset") -Method GET -Credential $token -Accept 'application/vnd.hedtech.integration.v1+json'
            $countText = [string]($page.Headers['X-Total-Count'] -join '')
            if ($countText -notmatch '^\d+$' -or [long]$countText -gt 1000 -or ($null -ne $expected -and [int]$countText -ne $expected)) { throw 'Recent-request lookup requires a stable total count of 1000 or fewer. Inspect Colleague manually. No matching POST was sent.' }
            $expected = [int]$countText
            if (([string]$page.Content).Length -gt 8000000 -or !([string]$page.Content).TrimStart().StartsWith('[')) { throw 'The recent-request response is not a supported collection. No matching POST was sent.' }
            try { $parsed = $page.Content | ConvertFrom-Json; $batch = @(); if ($null -ne $parsed) { $batch = @($parsed) } } catch { throw 'Recent-request JSON could not be read. No matching POST was sent.' }
            if ($batch.Count -eq 0 -and $offset -lt $expected) { throw 'Recent-request lookup was incomplete. No matching POST was sent.' }
            foreach ($entry in $batch) {
                if (!(Test-ResultGuid $entry.id)) { throw 'Recent-request lookup returned an invalid identity. Inspect Colleague manually.' }
                $times = @($entry.metadata.createdOn) + @($entry.outcomes | ForEach-Object { $_.date })
                $nearAttempt = $false
                foreach ($time in $times) {
                    $parsedTime = [DateTimeOffset]::MinValue
                    if ($time -and [DateTimeOffset]::TryParse([string]$time, [ref]$parsedTime) -and [Math]::Abs(($parsedTime - $attemptTime).TotalMinutes) -le 5) { $nearAttempt = $true }
                }
                if ($nearAttempt) {
                    $safeOutcomes = @($entry.outcomes | Where-Object { $_.status -in @('newPerson','existingPerson','reviewRequired','rejectedRequest') } | ForEach-Object { @{type=$_.type;status=$_.status;date=$_.date} })
                    $candidates.Add(@{requestId=$entry.id;personId=$(if (Test-ResultGuid $entry.person.id) { $entry.person.id } else { $null });outcomes=$safeOutcomes})
                }
            }
            $offset += $batch.Count
            if ($offset -gt $expected) { throw 'Recent-request count mismatch. No matching POST was sent.' }
        } while ($offset -lt $expected)
        $candidatePath = Join-Path $root 'storage\colleague-test-request-candidates.json'
        $temporary = $candidatePath + '.' + [Guid]::NewGuid().ToString('N') + '.tmp'
        try {
            [IO.File]::WriteAllText($temporary, (@{connection=$prepared.connection;caseHash=$caseHash;attemptTime=$attemptTime.ToString('o');candidates=@($candidates.ToArray())} | ConvertTo-Json -Depth 10), [Text.UTF8Encoding]::new($false))
            if ([IO.File]::Exists($candidatePath)) { [IO.File]::Replace($temporary, $candidatePath, [NullString]::Value) } else { [IO.File]::Move($temporary, $candidatePath) }
        } finally { if ([IO.File]::Exists($temporary)) { [IO.File]::Delete($temporary) } }
        Write-Output ("Read-only lookup found $($candidates.Count) matching request(s) within five minutes of the attempt. Candidate IDs and outcomes are saved privately.")
        Write-Output 'Time proximity does not prove identity. Verify the applicant in Colleague before linking any candidate. No matching POST or application was submitted.'
        return
    }
    if ($Submit -or $RetryDenied) {
        $person = $prepared.personRequest
        if ($person.id -ne '00000000-0000-0000-0000-000000000000' -or [string]::IsNullOrWhiteSpace($person.names.legal.firstName) -or [string]::IsNullOrWhiteSpace($person.names.legal.lastName) -or $person.matchingCriteria.credential.type -ne 'ssn' -or $person.matchingCriteria.credential.value -notmatch '^\d{9}$' -or $person.matchingCriteria.dateOfBirth -notmatch '^\d{4}-\d{2}-\d{2}$') { throw 'Prepared person matching data is invalid. No submission sent.' }
        # CreateNew is the cross-process duplicate guard. Keep it even if a POST times out.
        if ($RetryDenied) {
            try { $guard = [IO.File]::Open($receiptPath, [IO.FileMode]::Open, [IO.FileAccess]::ReadWrite, [IO.FileShare]::None) } catch { throw 'The receipt is in use or unavailable. No retry was sent.' }
            try {
                $reader = [IO.StreamReader]::new($guard, [Text.Encoding]::UTF8, $true, 1024, $true)
                try { $current = $reader.ReadToEnd() | ConvertFrom-Json } finally { $reader.Dispose() }
                if ($current.caseHash -cne $caseHash -or $current.connection -cne $prepared.connection -or $current.outcome -ne 'permissionDenied' -or $current.failureHttpStatus -ne 403 -or $current.requestId -or $current.personId) { throw 'The receipt changed or is not a confirmed denial. No retry was sent.' }
                $receipt = $current
                $receipt | Add-Member -NotePropertyName previousDenial -NotePropertyValue @{httpStatus=403;retriedAt=[DateTime]::UtcNow.ToString('o')} -Force
                $receipt.outcome = 'submissionStarted'; $receipt.failureHttpStatus = $null
                $guard.Position = 0; $guard.SetLength(0)
                $bytes = [Text.Encoding]::UTF8.GetBytes(($receipt | ConvertTo-Json -Depth 8)); $guard.Write($bytes, 0, $bytes.Length); $guard.Flush($true)
            } finally { $guard.Dispose() }
        } else {
            $receipt = [PSCustomObject]@{format=1;connection=$prepared.connection;caseHash=$caseHash;startedAt=[DateTime]::UtcNow.ToString('o');requestId=$null;personId=$null;outcome='submissionStarted';failureHttpStatus=$null}
            try { $guard = [IO.File]::Open($receiptPath, [IO.FileMode]::CreateNew, [IO.FileAccess]::Write, [IO.FileShare]::None) } catch { throw 'A submission receipt already exists or could not be created. No POST was sent; inspect the private receipt before retrying.' }
            try { $bytes = [Text.Encoding]::UTF8.GetBytes(($receipt | ConvertTo-Json)); $guard.Write($bytes, 0, $bytes.Length); $guard.Flush($true) } finally { $guard.Dispose() }
        }
        $body = $person | ConvertTo-Json -Depth 12 -Compress
        try {
            $response = Invoke-EthosCheck -Path '/api/person-matching-requests' -Method POST -Credential $token -Accept 'application/vnd.hedtech.integration.v1+json' -ContentType 'application/vnd.hedtech.integration.person-matching-requests-initiations-prospects.v1+json' -Body $body
        } catch {
            $receipt.outcome = 'submissionUnknown'
            if ($_.Exception.Message -match '^Ethos POST /api/person-matching-requests failed \(HTTP 403\)\.') { $receipt.outcome = 'permissionDenied'; $receipt | Add-Member -NotePropertyName failureHttpStatus -NotePropertyValue 403 -Force }
            Save-Result $receipt
            throw
        }
        $receipt | Add-Member -NotePropertyName postResponse -NotePropertyValue @{httpStatus=$response.StatusCode;bodyLength=([string]$response.Content).Length} -Force
        Save-Result $receipt
        try { $result = $response.Content | ConvertFrom-Json } catch { throw 'The matching POST returned unreadable data. A request may have been created; inspect Colleague before retrying.' }
        if (!(Test-ResultGuid $result.id)) { throw 'The matching POST did not return a valid request GUID. A request may have been created; inspect Colleague before retrying.' }
        $receipt.requestId = $result.id; $receipt.outcome = 'awaitingResult'; Save-Result $receipt
    }
    $response = Invoke-EthosCheck -Path ('/api/person-matching-requests/' + $receipt.requestId) -Method GET -Credential $token -Accept 'application/vnd.hedtech.integration.v1+json'
    try { $result = $response.Content | ConvertFrom-Json } catch { throw 'The matching result could not be read. Use -Status to retry this read; do not repeat the POST.' }
    if ($result.id -cne $receipt.requestId) { throw 'The matching response identity is unexpected. No application was submitted.' }
    $outcomes = @($result.outcomes | Where-Object { $_.type -eq 'final' })
    if ($outcomes.Count -eq 0) { $outcomes = @($result.outcomes | Where-Object { $_.type -eq 'initial' }) }
    if ($outcomes.Count -ne 1 -or $outcomes[0].status -notin @('newPerson','existingPerson','reviewRequired','rejectedRequest')) { throw 'The matching outcome is missing or ambiguous. Inspect the request in Colleague; no application was submitted.' }
    $receipt.outcome = $outcomes[0].status; $receipt.personId = $null
    if ($receipt.outcome -in @('newPerson','existingPerson')) {
        if (!(Test-ResultGuid $result.person.id)) { throw 'Matching returned no valid person GUID. Inspect the request; no application was submitted.' }
        $receipt.personId = $result.person.id
    }
    Save-Result $receipt
    Write-Output ('Person matching outcome: ' + $receipt.outcome + '. Request/person GUIDs are saved privately; sensitive values are hidden.')
    if ($receipt.outcome -eq 'reviewRequired') { Write-Output 'Resolve the potential duplicates in Colleague, then run this script with -Status.' }
    elseif ($receipt.outcome -eq 'existingPerson') { Write-Output 'An existing person matched. Review the match in Colleague before submitting an application.' }
    Write-Output 'No admission application was submitted.'
} catch {
    # Only our own sanitized errors cross the console boundary, never request/response objects.
    $message = $_.Exception.Message
    if ($_.InvocationInfo.ScriptName -notin @($PSCommandPath, (Join-Path $PSScriptRoot 'test-ethos.ps1'))) { $message = 'The TEST operation could not complete. Inspect the private submission receipt before retrying; no automatic retry was made.' }
    Write-Output ('Person matching stopped: ' + $message)
    exit 1
} finally {
    $token = $null; $body = $null; $person = $null; $prepared = $null; $response = $null; $result = $null
    if ($settings) { $settings.api_key = $null }
}
