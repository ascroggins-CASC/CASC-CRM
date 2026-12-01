[CmdletBinding()]
param()

# Read-only native TEST operation. Never creates a person or application.
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$token = $null
try {
    $prepared = Get-Content -LiteralPath (Join-Path $root 'storage/colleague-test-prepared.json') -Raw | ConvertFrom-Json
    $receipt = Get-Content -LiteralPath (Join-Path $root 'storage/colleague-test-person-result.json') -Raw | ConvertFrom-Json
    $hash = (Get-FileHash -LiteralPath (Join-Path $root 'storage/colleague-test-prepared.json') -Algorithm SHA256).Hash.ToLowerInvariant()
    if ($prepared.mode -ne 'prepare-only' -or $prepared.connection -notmatch '^[a-z][a-z0-9_-]{0,63}$' -or $receipt.caseHash -cne $hash -or $receipt.connection -cne $prepared.connection -or $receipt.outcome -notin @('newPerson','existingPerson') -or !$receipt.verifiedAt -or @('legalFirstName','legalLastName','dateOfBirth' | Where-Object { $_ -notin $receipt.verifiedFields }).Count -ne 0 -or $receipt.personId -notmatch '^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$' -or $receipt.personId -eq '00000000-0000-0000-0000-000000000000') { throw 'A resolved, identity-verified person receipt bound to this TEST case is required.' }
    $configPath = if ($prepared.connection -eq 'ethos-default') { Join-Path $root 'config/ethos.local.json' } else { Join-Path $root ('config/api-connections/' + $prepared.connection + '.json') }
    if ((Get-FileHash -LiteralPath $configPath -Algorithm SHA256).Hash.ToLowerInvariant() -cne $prepared.connectionRevision) { throw 'The connection changed since preparation.' }
    $profile = Get-Content -LiteralPath $configPath -Raw | ConvertFrom-Json
    if ($profile.sis -and $profile.sis -ne 'colleague') { throw 'This operation supports Colleague TEST only.' }
    . (Join-Path $PSScriptRoot 'test-ethos.ps1') -ConnectionOnly -ConnectionId $prepared.connection
    $auth = Invoke-EthosCheck -Path '/auth' -Method POST -Credential $settings.api_key
    $token = ([string]$auth.Content).Trim().Trim('"'); $auth = $null
    if ($token -notmatch '^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$') { throw 'Authentication returned an unexpected token format.' }
    $response = Invoke-EthosCheck -Path ('/api/persons/' + $receipt.personId) -Method GET -Credential $token -Accept 'application/vnd.hedtech.integration.v12+json'
    try { $person = $response.Content | ConvertFrom-Json } catch { throw 'The person response could not be read.' }
    $legal = @($person.names | Where-Object { $_.type.category -eq 'legal' })
    $expected = $prepared.personRequest.names.legal
    if ($person.id -cne $receipt.personId -or $legal.Count -ne 1 -or !$legal[0].firstName -or !$legal[0].lastName -or $legal[0].firstName.Trim() -ine $expected.firstName.Trim() -or $legal[0].lastName.Trim() -ine $expected.lastName.Trim() -or $person.dateOfBirth -cne $prepared.personRequest.matchingCriteria.dateOfBirth) { throw 'The returned person does not match the prepared identity. No identity was saved.' }
    foreach ($ssn in @($person.credentials | Where-Object { $_.type -eq 'ssn' })) {
        if (($ssn.value -replace '[ -]', '') -cne $prepared.personRequest.matchingCriteria.credential.value) { throw 'The returned person credential does not match. No identity was saved.' }
    }
    $ids = @($person.credentials | Where-Object { $_.type -eq 'colleaguePersonId' })
    if ($ids.Count -ne 1 -or $ids[0].value -isnot [string] -or $ids[0].value -notmatch '^\d{1,32}$') { throw 'The response must contain exactly one Colleague person ID. No identity was saved.' }
    $identity = @{format=1;connection=$prepared.connection;caseHash=$hash;personGuid=$receipt.personId;colleaguePersonId=$ids[0].value;verifiedAt=[DateTime]::UtcNow.ToString('o')}
    $path = Join-Path $root 'storage/colleague-test-person-identity.json'
    if ([IO.File]::Exists($path)) {
        $prior = Get-Content -LiteralPath $path -Raw | ConvertFrom-Json
        if ($prior.caseHash -cne $hash -or $prior.connection -cne $identity.connection -or $prior.personGuid -cne $identity.personGuid -or $prior.colleaguePersonId -cne $identity.colleaguePersonId) { throw 'A different private identity already exists. Manual review is required; nothing was overwritten.' }
    }
    $temporary = $path + '.' + [Guid]::NewGuid().ToString('N') + '.tmp'
    try {
        [IO.File]::WriteAllText($temporary, ($identity | ConvertTo-Json), [Text.UTF8Encoding]::new($false))
        if ([IO.File]::Exists($path)) { [IO.File]::Replace($temporary, $path, [NullString]::Value) } else { [IO.File]::Move($temporary, $path) }
    } finally { if ([IO.File]::Exists($temporary)) { [IO.File]::Delete($temporary) } }
    Write-Output 'Colleague person ID and Ethos person GUID verified and saved privately. Leading zeros are preserved.'
    Write-Output 'No Colleague records were changed. No CRM person was selected or linked by this lookup.'
} catch {
    $message = $_.Exception.Message
    if ($_.InvocationInfo.ScriptName -notin @($PSCommandPath, (Join-Path $PSScriptRoot 'test-ethos.ps1'))) { $message = 'Identity lookup could not complete. Private values are hidden; no automatic retry was made.' }
    Write-Output ('Identity lookup stopped: ' + $message)
    exit 1
} finally {
    $token = $null; $prepared = $null; $person = $null; $response = $null; $profile = $null; $identity = $null
    if ($settings) { $settings.api_key = $null }
}
