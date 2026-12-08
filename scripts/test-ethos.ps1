[CmdletBinding()]
param([switch]$ConfigurationOnly, [switch]$SkipDiscovery, [switch]$ExportReferenceData, [switch]$ConnectionOnly, [string]$ConnectionId = 'ethos-default')

$ErrorActionPreference = 'Stop'
$configPath = Join-Path (Split-Path -Parent $PSScriptRoot) 'config\ethos.local.json'
if ($ConnectionId -notmatch '^[a-z][a-z0-9_-]{0,63}$') { throw 'Invalid API connection.' }
if ($ConnectionId -ne 'ethos-default') { $configPath = Join-Path (Split-Path -Parent $PSScriptRoot) ("config\api-connections\$ConnectionId.json") }
$storage = if ($env:CRM_STAFF_STORE) { Split-Path -Parent $env:CRM_STAFF_STORE } else { Join-Path (Split-Path -Parent $PSScriptRoot) 'storage' }
$privatePath = Join-Path $storage "ethos-connections/$ConnectionId.json"
if (Test-Path -LiteralPath $privatePath -PathType Leaf) { $configPath = $privatePath }
if (-not (Test-Path -LiteralPath $configPath -PathType Leaf)) {
    throw 'Save the TEST connection in CoCampus or provide its private configuration file first.'
}
try { $settings = Get-Content -LiteralPath $configPath -Raw | ConvertFrom-Json }
catch { throw 'The Ethos configuration could not be read. Check its JSON syntax locally.' }
# The label documents intent; the API key's resource routing selects the actual Colleague environment.
if ($settings.environment -isnot [string] -or $settings.environment.Trim() -notmatch '\bTEST\b' -or $settings.environment -match '\bPROD(?:UCTION)?\b') {
    throw 'The environment setting must identify TEST, for example "TEST" or "CoCampus TEST". This label is not an application ID or API key.'
}
if ($settings.region -isnot [string] -or $settings.region.Trim() -notmatch '^(US|USA|United States)$') {
    throw 'Set region to "US" for this U.S. Ethos connection.'
}
if ($settings.base_url -isnot [string] -or $settings.base_url.Trim().TrimEnd('/') -ne 'https://integrate.elluciancloud.com') {
    throw 'Set base_url to "https://integrate.elluciancloud.com" without /auth, /api, credentials, or query parameters.'
}
$settings.base_url = $settings.base_url.Trim().TrimEnd('/')
if ($settings.api_key -isnot [string] -or [string]::IsNullOrWhiteSpace($settings.api_key)) {
    throw 'Enter your TEST application API key in config\ethos.local.json, then run this command again. Do not send the key in chat.'
}
if ($settings.api_key -match '\s') { throw 'Remove whitespace from the API key in the local configuration.' }
foreach ($resource in @('academic-periods', 'academic-programs')) {
    $version = $settings.versions.$resource
    if ($version -isnot [string] -or $version -notmatch '^\d+(\.\d+){0,2}$') { throw "Configure a valid version for $resource." }
}
if ($ConfigurationOnly) {
    $settings.api_key = $null
    Write-Output 'Configuration valid: TEST label, U.S. host, key present, and resource versions configured. Values are hidden; no network requests were made.'
    return
}

function Invoke-EthosCheck {
    param([string]$Path, [string]$Method, [string]$Credential, [string]$Accept = 'application/json', [string]$Body, [string]$ContentType)
    try {
        $requestBody = @{}
        if ($PSBoundParameters.ContainsKey('Body')) { $requestBody.Body = [System.Text.Encoding]::UTF8.GetBytes($Body); $requestBody.ContentType = $ContentType }
        # No redirects, credential logging, response-body printing, or certificate bypasses.
        $httpResponse = Invoke-WebRequest -Uri ($settings.base_url + $Path) -Method $Method -UseBasicParsing `
            -Headers @{Authorization = "Bearer $Credential"; Accept = $Accept} -TimeoutSec 30 -MaximumRedirection 0 @requestBody
        # Windows PowerShell may classify vendor JSON media types as binary content.
        # Normalize once so every caller receives JSON text, not a pipeline of byte values.
        if ($httpResponse.Content -is [byte[]]) {
            $decoded = [Text.UTF8Encoding]::new($false, $true).GetString($httpResponse.Content).TrimStart([char]0xFEFF)
            return [PSCustomObject]@{StatusCode=$httpResponse.StatusCode;Headers=$httpResponse.Headers;Content=$decoded}
        }
        return $httpResponse
    } catch {
        $status = $null
        $requestError = $_
        $transportException = $_.Exception
        $transportStatus = $null
        $socketStatus = $null
        $tlsFailure = $false
        $tlsCredentialsUnavailable = $false
        for ($depth = 0; $depth -lt 6 -and $null -ne $transportException; $depth++) {
            if ($transportException -is [System.Net.WebException]) { $transportStatus = [string]$transportException.Status }
            if ($transportException -is [System.Net.Sockets.SocketException]) { $socketStatus = [string]$transportException.SocketErrorCode }
            if ($transportException -is [System.Security.Authentication.AuthenticationException]) { $tlsFailure = $true }
            if ($transportException -is [System.ComponentModel.Win32Exception] -and $transportException.NativeErrorCode -eq -2146893042) { $tlsCredentialsUnavailable = $true }
            if ($null -ne $transportException.Response) { $status = [int]$transportException.Response.StatusCode }
            $transportException = $transportException.InnerException
        }
        $hint = switch ($status) {
            400 { 'The service rejected the request. Check the detailed Ethos/Colleague error for payload validation or required system configuration; do not repeat a write without checking its outcome.' }
            401 {
                if ($Path -eq '/auth') { 'Ethos authentication was rejected. Check the application API key and its access policy.' }
                else { 'Resource authentication was rejected. Inspect the Ethos error details to distinguish bearer-token rejection from provider credentials or source-system authentication failure.' }
            }
            403 { 'Check application resource access and the Colleague service-account permissions.' }
            404 { 'Check that the resource is available through the configured Ethos application.' }
            405 { 'The endpoint does not allow this HTTP method for the requested representation. Check resource versions, supported operations, and provider request routing.' }
            406 { 'Check the enabled resource versions and the versions in the local configuration.' }
            429 { 'The service is rate-limiting requests; retry later.' }
            default { 'Check connectivity, the service, and local configuration.' }
        }
        if ($null -eq $status) {
            $hint = switch ($transportStatus) {
                'NameResolutionFailure' { 'DNS could not resolve the Ethos host. Check DNS and network access on the CRM computer.' }
                'ProxyNameResolutionFailure' { 'The configured proxy could not be resolved. Check the Windows proxy settings used by the CRM process.' }
                'ConnectFailure' { 'A connection to Ethos could not be opened. Check outbound HTTPS access, firewall, and proxy settings on the CRM computer.' }
                'TrustFailure' { 'TLS certificate validation failed. Check the Windows certificate trust store and any HTTPS inspection certificate.' }
                'SecureChannelFailure' { 'Windows could not establish a secure TLS connection. Check Windows TLS settings, certificates, and any HTTPS inspection.' }
                'Timeout' { 'The Ethos request timed out. Check network/proxy access and retry.' }
                default { $hint }
            }
            if ($tlsFailure) { $hint = 'Windows could not establish a secure TLS connection. Check Windows TLS settings, certificates, and any HTTPS inspection.' }
            if ($tlsCredentialsUnavailable) { $hint = 'Windows TLS credentials are unavailable to this process (SEC_E_NO_CREDENTIALS). Run scripts/start-preview.ps1 in your own Windows session, then retry Test connection.' }
            if ($socketStatus -eq 'AccessDenied') { $hint = 'The CRM process was denied network access locally. Run scripts/start-preview.ps1 from your Windows desktop and retry. Also check local firewall policy.' }
        }

        if ($null -eq $status -and ($requestError.FullyQualifiedErrorId -match 'MaximumRedirect' -or $requestError.Exception.Message -match 'maximum.*redirect')) {
            $hint = 'The endpoint returned a redirect that this diagnostic did not follow. Windows PowerShell may omit the HTTP response for this failure.'
        }
        # Classify only known error fields. Never print the body, supplied key, or returned token.
        if ($status -eq 401 -and $Path -eq '/auth' -and $null -ne $_.ErrorDetails) {
            try {
                $authFailure = $_.ErrorDetails.Message | ConvertFrom-Json
                if ($authFailure.authorized -eq $false -and $authFailure.reason -eq 'No policies allow action') {
                    $hint = 'Ethos returned a policy denial: no policies allow this action. Inspect the application/key access policy and any IP/CIDR restrictions; this response does not identify the failing policy.'
                } elseif ($authFailure.message -eq 'Invalid API KEY') {
                    $hint = 'Ethos reported Invalid API KEY. Confirm the application key and the Bearer authorization format.'
                }
                $authFailure = $null
            } catch { } # Keep the generic, redacted hint if the response is not recognized JSON.
        }
        # Never include ErrorDetails or the original exception: they may contain service payloads.
        $statusLabel = if ($null -eq $status) {
            $safeTransport = if ($transportStatus) { $transportStatus } elseif ($tlsFailure) { 'TLS authentication failure' } else { $_.Exception.GetType().Name }
            if ($socketStatus) { $safeTransport += '/' + $socketStatus }
            if ($tlsCredentialsUnavailable) { $safeTransport += '/SEC_E_NO_CREDENTIALS' }
            'no HTTP response; transport: ' + $safeTransport
        } else { "HTTP $status" }
        $safeFailure = [System.Exception]::new("Ethos $Method $Path failed ($statusLabel). $hint")
        # Machine-readable classification for bounded read-only retry callers; no raw body/credential/inner exception.
        if ($null -ne $status) { $safeFailure.Data['EthosStatusCode'] = [int]$status }
        throw $safeFailure
    }
}

if ($ConnectionOnly) { return }
$accessToken = $null
try {
    $auth = Invoke-EthosCheck -Path '/auth' -Method 'POST' -Credential $settings.api_key
    $accessToken = ([string]$auth.Content).Trim().Trim('"')
    if ($accessToken -notmatch '^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$') { throw 'Authentication returned an unexpected token format. Its contents have not been displayed.' }
    Write-Output 'Authentication succeeded. Token contents are hidden.'
    $auth = $null
    if ($ExportReferenceData) {
        # Fetch complete resources before replacing the private snapshot. No person/application data.
        $snapshot = [ordered]@{format=1; connection=$ConnectionId; fetchedAt=[DateTime]::UtcNow.ToString('o'); resources=@{}}
        foreach ($resource in @('academic-periods', 'academic-programs')) {
            $records = [System.Collections.Generic.List[object]]::new()
            $offset = 0; $expected = $null; $seen = @{}
            do {
                $version = $settings.versions.$resource
                $page = Invoke-EthosCheck -Path ("/api/$resource" + "?limit=100&offset=$offset") -Method 'GET' -Credential $accessToken -Accept 'application/json'
                $countText = [string]($page.Headers['X-Total-Count'] -join '')
                if ($countText -notmatch '^\d+$') { throw 'Reference export requires a valid total-count header. Previous snapshot retained.' }
                $total = [int]$countText
                if ($total -gt 10000 -or ($null -ne $expected -and $expected -ne $total)) { throw 'Resource count changed or exceeds the export limit. Retry; previous snapshot retained.' }
                $expected = $total
                if (-not ([string]$page.Content).TrimStart().StartsWith('[')) { throw 'Unexpected reference resource response. Previous snapshot retained.' }
                try { $parsed = $page.Content | ConvertFrom-Json; $batch = @($parsed) } catch { throw 'Invalid reference JSON. Previous snapshot retained.' }
                if ($batch.Count -eq 0 -and $offset -lt $total) { throw 'Incomplete reference export. Previous snapshot retained.' }
                foreach ($record in $batch) {
                    if (-not $record.id -or $seen.ContainsKey([string]$record.id)) { throw 'Missing or duplicate reference identity. Retry; previous snapshot retained.' }
                    $seen[[string]$record.id] = $true
                    $entry = [ordered]@{id=$record.id; code=$record.code; title=$record.title; description=$record.description}
                    if ($resource -eq 'academic-periods') { $entry.startOn=$record.startOn; $entry.endOn=$record.endOn; $entry.category=$record.category }
                    else { $entry.status=$record.status }
                    $records.Add($entry)
                }
                $offset += $batch.Count
            } while ($offset -lt $total)
            if ($records.Count -ne $expected) { throw 'Reference count mismatch. Previous snapshot retained.' }
            $snapshot.resources[$resource] = @($records.ToArray())
        }
        $target = Join-Path (Split-Path -Parent $PSScriptRoot) 'storage\ethos-reference.json'
        $temporary = $target + '.' + [Guid]::NewGuid().ToString('N') + '.tmp'
        try {
            [System.IO.File]::WriteAllText($temporary, ($snapshot | ConvertTo-Json -Depth 12), [System.Text.UTF8Encoding]::new($false))
            if ([System.IO.File]::Exists($target)) { [System.IO.File]::Replace($temporary, $target, [NullString]::Value) }
            else { [System.IO.File]::Move($temporary, $target) }
        } finally { if ([System.IO.File]::Exists($temporary)) { [System.IO.File]::Delete($temporary) } }
        Write-Output 'Reference snapshot refreshed. In Validation lists, open Terms or Academic Programs and choose Import latest Colleague data. No Colleague records were changed.'
        return
    }
    if (-not $SkipDiscovery) {
        try {
            $available = Invoke-EthosCheck -Path '/available-resources' -Method 'GET' -Credential $accessToken
            Write-Output "Available resources: HTTP $([int]$available.StatusCode)."
            $available = $null
        } catch {
            # Discovery is diagnostic metadata, not a prerequisite for calling known resource endpoints.
            Write-Warning ('Resource discovery could not complete; continuing with Terms and Programs. ' + $_.Exception.Message)
        }
    }
    $resourceResults = @()
    $resourceFailures = @()
    foreach ($resource in @('academic-periods', 'academic-programs')) {
        $version = $settings.versions.$resource
        try {
            $response = Invoke-EthosCheck -Path ('/api/' + $resource + '?limit=1&offset=0') -Method 'GET' `
                -Credential $accessToken -Accept ("application/vnd.hedtech.integration.v$version+json")
            $resourceResults += [PSCustomObject]@{
                Resource = $resource
                HTTP = [int]$response.StatusCode
                MediaType = [string]($response.Headers['X-Media-Type'] -join ', ')
                TotalCount = [string]($response.Headers['X-Total-Count'] -join ', ')
            }
            $response = $null
        } catch {
            $resourceResults += [PSCustomObject]@{Resource=$resource;HTTP='Failed';MediaType='';TotalCount=''}
            $resourceFailures += $_.Exception.Message
        }
    }
    $resourceResults | Format-Table -AutoSize | Out-String | Write-Output
    foreach ($failure in $resourceFailures) { Write-Warning $failure }
    Write-Output 'Read-only checks finished. No Colleague records were created, updated, or imported into the CRM.'
    if ($resourceFailures.Count -gt 0) { throw ('Authentication succeeded. ' + ($resourceFailures -join ' ')) }
} finally {
    $accessToken = $null
    $settings.api_key = $null
}
