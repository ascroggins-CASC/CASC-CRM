# Synthetic evidence and mocked transport; never sends a live API request.
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$fixture = Join-Path ([IO.Path]::GetTempPath()) ('crm-person-id-test-' + [Guid]::NewGuid().ToString('N'))
foreach ($directory in @('scripts','storage','config')) { [IO.Directory]::CreateDirectory((Join-Path $fixture $directory)) | Out-Null }
function Write-Fixture($path, $value) { [IO.File]::WriteAllText((Join-Path $fixture $path), ($value | ConvertTo-Json -Depth 12), [Text.UTF8Encoding]::new($false)) }
function Run-Fixture($expected, $code = 0) {
    $output = & powershell.exe -NoProfile -ExecutionPolicy Bypass -File (Join-Path $fixture 'scripts/sync-colleague-person-id.ps1') 2>&1 | Out-String
    if ($LASTEXITCODE -ne $code -or $output -notmatch $expected -or $output -match 'MOCK_SECRET|0012345|22222222|1980-01-01|123456789') { throw 'Identity lookup test returned unexpected output or private values.' }
}
try {
    Copy-Item (Join-Path $root 'scripts/sync-colleague-person-id.ps1') (Join-Path $fixture 'scripts/sync-colleague-person-id.ps1')
    $mock = @'
param([switch]$ConnectionOnly,$ConnectionId)
$settings = @{api_key='MOCK_SECRET'}
function Invoke-EthosCheck {
    param($Path,$Method,$Credential,$Accept)
    if ($Path -eq '/auth' -and $Method -eq 'POST') { return @{Content='mock.header.signature'} }
    if ($Path -ne '/api/persons/22222222-2222-4222-8222-222222222222' -or $Method -ne 'GET') { throw 'Unexpected write or resource access' }
    $data = [IO.File]::ReadAllText((Join-Path (Split-Path -Parent $PSScriptRoot) 'person.json'))
    return @{Content=$data}
}
'@
    [IO.File]::WriteAllText((Join-Path $fixture 'scripts/test-ethos.ps1'), $mock)
    Write-Fixture 'config/ethos.local.json' @{sis='colleague'}
    $configHash = (Get-FileHash (Join-Path $fixture 'config/ethos.local.json') -Algorithm SHA256).Hash.ToLowerInvariant()
    Write-Fixture 'storage/colleague-test-prepared.json' @{mode='prepare-only';connection='ethos-default';connectionRevision=$configHash;personRequest=@{names=@{legal=@{firstName='Synthetic';lastName='Applicant'}};matchingCriteria=@{dateOfBirth='1980-01-01';credential=@{value='123456789'}}}}
    $caseHash = (Get-FileHash (Join-Path $fixture 'storage/colleague-test-prepared.json') -Algorithm SHA256).Hash.ToLowerInvariant()
    $receipt = @{connection='ethos-default';caseHash=$caseHash;personId='22222222-2222-4222-8222-222222222222';outcome='newPerson';verifiedAt='2026-11-13T21:00:00Z';verifiedFields=@('legalFirstName','legalLastName','dateOfBirth')}
    Write-Fixture 'storage/colleague-test-person-result.json' $receipt
    $person = @{id=$receipt.personId;names=@(@{type=@{category='legal'};firstName='Synthetic';lastName='Applicant'});dateOfBirth='1980-01-01';credentials=@(@{type='colleaguePersonId';value='0012345'},@{type='ssn';value='123456789'})}
    Write-Fixture 'person.json' $person
    Run-Fixture 'Colleague person ID and Ethos person GUID verified'
    $identityPath = Join-Path $fixture 'storage/colleague-test-person-identity.json'
    $identity = Get-Content $identityPath -Raw | ConvertFrom-Json
    if ($identity.colleaguePersonId -cne '0012345' -or $identity.colleaguePersonId -isnot [string] -or $identity.caseHash -cne $caseHash -or ($identity.PSObject.Properties.Name -contains 'credentials')) { throw 'Identity projection lost leading zeros or retained private evidence.' }
    Run-Fixture 'Colleague person ID and Ethos person GUID verified'
    $before = [IO.File]::ReadAllText($identityPath)
    $person.credentials[0].value='0099999'; Write-Fixture 'person.json' $person
    Run-Fixture 'different private identity already exists' 1
    if ([IO.File]::ReadAllText($identityPath) -cne $before) { throw 'Conflict overwrote identity' }
    $person.credentials=@(); Write-Fixture 'person.json' $person
    Run-Fixture 'exactly one Colleague person ID' 1
    $person.credentials=@(@{type='colleaguePersonId';value='0012345'},@{type='colleaguePersonId';value='0012345'}); Write-Fixture 'person.json' $person
    Run-Fixture 'exactly one Colleague person ID' 1
    $person.names[0].lastName='Different'; Write-Fixture 'person.json' $person
    Run-Fixture 'does not match the prepared identity' 1
    $receipt.outcome='reviewRequired'; Write-Fixture 'storage/colleague-test-person-result.json' $receipt
    Run-Fixture 'resolved, identity-verified person receipt' 1
    if ([IO.File]::ReadAllText($identityPath) -cne $before) { throw 'Failed lookup changed identity' }
    Write-Output 'Colleague person ID checks passed: read-only lookup, verified case binding, identity comparison, leading zeros, ambiguous/missing credentials, conflict preservation and redaction.'
} finally {
    $resolved = [IO.Path]::GetFullPath($fixture)
    $temp = [IO.Path]::GetFullPath([IO.Path]::GetTempPath()).TrimEnd('\') + '\'
    if ($resolved.StartsWith($temp, [StringComparison]::OrdinalIgnoreCase) -and [IO.Path]::GetFileName($resolved).StartsWith('crm-person-id-test-')) { Remove-Item -LiteralPath $resolved -Recurse -Force }
}
