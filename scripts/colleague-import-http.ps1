[CmdletBinding()]
param([Parameter(Mandatory=$true)][string]$RequestPath,[Parameter(Mandatory=$true)][string]$ResponsePath)
$ErrorActionPreference='Stop'
$root=Split-Path -Parent $PSScriptRoot
$privateRoot=[IO.Path]::GetFullPath((Join-Path $root 'storage\application-imports'))+[IO.Path]::DirectorySeparatorChar
$token=$null
try {
    foreach($candidate in @($RequestPath,$ResponsePath)) { if(![IO.Path]::GetFullPath($candidate).StartsWith($privateRoot,[StringComparison]::OrdinalIgnoreCase)){throw 'Invalid private transport path.'} }
    $request=[IO.File]::ReadAllText($RequestPath)|ConvertFrom-Json
    if($request.connection -cne 'ethos-default'){throw 'Unsupported connection.'}
    $config=Join-Path $root 'config\ethos.local.json'
    if((Get-FileHash -LiteralPath $config -Algorithm SHA256).Hash.ToLowerInvariant() -cne $request.connectionRevision){throw 'The API connection changed.'}
    $guid='[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}'
    $operation=$request.operation
    $personRead=($operation.method -ceq 'GET' -and $operation.path -cmatch "^/api/persons/$guid`$")
    $personWrite=($operation.method -ceq 'PUT' -and $operation.path -cmatch "^/api/persons/$guid`$")
    $existingRead=$false
    if($operation.method -ceq 'GET' -and $operation.path -cmatch '^/api/(admission-applications|person-external-education)\?limit=100&offset=0&criteria=([^&]+)$') {
        $resourceName=$Matches[1];$criteria=[Uri]::UnescapeDataString($Matches[2])|ConvertFrom-Json
        $link=if($resourceName -ceq 'admission-applications'){'applicant'}else{'person'}
        if(@($criteria.PSObject.Properties).Count -eq 1 -and @($criteria.$link.PSObject.Properties).Count -eq 1 -and $criteria.$link.id -cmatch "^$guid`$"){$existingRead=$true}
    }
    $create=($operation.method -ceq 'POST' -and $operation.path -cin @('/api/admission-applications','/api/person-external-education','/api/person-emergency-contacts','/api/personal-relationship-initiation-process','/api/student-aptitude-assessments'))
    if(!$personRead -and !$personWrite -and !$create -and !$existingRead){throw 'Unsupported API operation.'}
    . (Join-Path $PSScriptRoot 'test-ethos.ps1') -ConnectionOnly
    if($settings.sis -and $settings.sis -ne 'colleague'){throw 'Colleague TEST is required.'}
    $auth=Invoke-EthosCheck -Path '/auth' -Method POST -Credential $settings.api_key
    $token=([string]$auth.Content).Trim().Trim('"');$auth=$null
    if($token -notmatch '^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$'){throw 'Authentication returned an unexpected result.'}
    # Representations are fixed here, never trusted from an HTTP form or package.
    $accept=if($operation.path -like '/api/persons/*'){'application/vnd.hedtech.integration.v12.6.0+json'}elseif($operation.path -match '^/api/(admission-applications|student-aptitude-assessments)(\?|$)'){'application/vnd.hedtech.integration.v16.1.0+json'}else{'application/vnd.hedtech.integration.v1+json'}
    $requestArguments=@{Path=$operation.path;Method=$operation.method;Credential=$token;Accept=$accept}
    if(!$personRead -and !$existingRead){$requestArguments.Body=$operation.body|ConvertTo-Json -Depth 32 -Compress;$requestArguments.ContentType=if($operation.path -eq '/api/admission-applications'){'application/vnd.hedtech.integration.admission-applications-submissions.v1+json'}else{$accept}}
    $response=Invoke-EthosCheck @requestArguments
    if(([string]$response.Content).Length -gt 4000000){throw 'Response exceeds import bounds.'}
    $body=$response.Content|ConvertFrom-Json
    if($existingRead){$body=@($body);$total=[string]($response.Headers['X-Total-Count'] -join '');if(!([string]$response.Content).TrimStart().StartsWith('[') -or $total -notmatch '^\d+$' -or [long]$total -gt 100 -or $body.Count -ne [int]$total){throw 'Existing-record check was incomplete.'}}
    [IO.File]::WriteAllText($ResponsePath,(@{success=$true;data=$body}|ConvertTo-Json -Depth 40),[Text.UTF8Encoding]::new($false))
} catch {
    # Raw response bodies, applicant identifiers and credentials never enter process output.
    if([IO.Path]::GetFullPath($ResponsePath).StartsWith($privateRoot,[StringComparison]::OrdinalIgnoreCase)) {
        [IO.File]::WriteAllText($ResponsePath,'{"success":false,"message":"The Colleague TEST request failed. Check API permissions and the private import receipt before retrying."}',[Text.UTF8Encoding]::new($false))
    }
    exit 1
} finally {$token=$null;$request=$null;$operation=$null;$body=$null;$response=$null;if($settings){$settings.api_key=$null}}
