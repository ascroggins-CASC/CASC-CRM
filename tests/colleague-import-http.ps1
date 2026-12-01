$ErrorActionPreference='Stop'
$repoRoot=Split-Path -Parent $PSScriptRoot
$testRoot=Join-Path (Join-Path $repoRoot 'storage\runtime-tmp') ('crm-import-transport-'+[Guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Path (Join-Path $testRoot 'scripts'),(Join-Path $testRoot 'config'),(Join-Path $testRoot 'storage\application-imports') -Force > $null
try {
    Copy-Item -LiteralPath (Join-Path $repoRoot 'scripts\colleague-import-http.ps1') -Destination (Join-Path $testRoot 'scripts\colleague-import-http.ps1')
    [IO.File]::WriteAllText((Join-Path $testRoot 'config\ethos.local.json'),'{"synthetic":true}')
    $fake=@'
param([switch]$ConnectionOnly)
$settings=[PSCustomObject]@{sis='colleague';api_key='synthetic-not-a-secret'}
function Invoke-EthosCheck {
param($Path,$Method,$Credential,$Accept,$Body,$ContentType)
if($Path -eq '/auth'){return [PSCustomObject]@{Content='synthetic.token.signature'}}
if($Path -like '*?limit=*'){return [PSCustomObject]@{Content='[]';Headers=@{'X-Total-Count'='0'}}}
if($Accept -ne 'application/vnd.hedtech.integration.v12.6.0+json'){throw 'Wrong fixed media type'}
return [PSCustomObject]@{Content='{"id":"10000000-0000-4000-8000-000000000001"}';Headers=@{}}
}
'@
    [IO.File]::WriteAllText((Join-Path $testRoot 'scripts\test-ethos.ps1'),$fake)
    $revision=(Get-FileHash -LiteralPath (Join-Path $testRoot 'config\ethos.local.json') -Algorithm SHA256).Hash.ToLowerInvariant()
    $request=Join-Path $testRoot 'storage\application-imports\request.json';$response=Join-Path $testRoot 'storage\application-imports\response.json'
    $bridge=Join-Path $testRoot 'scripts\colleague-import-http.ps1'
    foreach($operation in @(
        @{method='GET';path='/api/persons/10000000-0000-4000-8000-000000000001'},
        @{method='PUT';path='/api/persons/10000000-0000-4000-8000-000000000001';body=@{id='10000000-0000-4000-8000-000000000001'}},
        @{method='GET';path='/api/admission-applications?limit=100&offset=0&criteria=%7B%22applicant%22%3A%7B%22id%22%3A%2210000000-0000-4000-8000-000000000001%22%7D%7D'}
    )) {
        [IO.File]::WriteAllText($request,(@{connection='ethos-default';connectionRevision=$revision;operation=$operation}|ConvertTo-Json -Depth 12))
        & powershell.exe -NoProfile -NonInteractive -ExecutionPolicy Bypass -File $bridge -RequestPath $request -ResponsePath $response
        if($LASTEXITCODE -ne 0){throw 'Mock transport request failed.'}
        $result=[IO.File]::ReadAllText($response)|ConvertFrom-Json
        if(!$result.success){throw 'Mock transport result failed.'}
        if($operation.path -like '*criteria=*' -and @($result.data).Count -ne 0){throw 'Empty array was not retained.'}
    }
    [IO.File]::WriteAllText($request,(@{connection='ethos-default';connectionRevision=$revision;operation=@{method='DELETE';path='/api/persons/10000000-0000-4000-8000-000000000001'}}|ConvertTo-Json -Depth 8))
    & powershell.exe -NoProfile -NonInteractive -ExecutionPolicy Bypass -File $bridge -RequestPath $request -ResponsePath $response
    if($LASTEXITCODE -eq 0){throw 'Unregistered method was accepted.'}
    if(([IO.File]::ReadAllText($response)|ConvertFrom-Json).success){throw 'Failure envelope was not written.'}
    Write-Output 'Native application import HTTP passed: fixed media types, private request files, complete empty lookups, JSON envelopes and method restrictions. No network calls were made.'
}finally {
    $resolved=[IO.Path]::GetFullPath($testRoot)
    $tempRoot=[IO.Path]::GetFullPath((Join-Path $repoRoot 'storage\runtime-tmp'))+[IO.Path]::DirectorySeparatorChar
    if(!$resolved.StartsWith($tempRoot,[StringComparison]::OrdinalIgnoreCase) -or !(Split-Path -Leaf $resolved).StartsWith('crm-import-transport-')){throw 'Unsafe test cleanup path.'}
    Remove-Item -LiteralPath $resolved -Recurse -Force
}
