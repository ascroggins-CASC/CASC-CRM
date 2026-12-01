param([ValidateSet('test', 'refresh', 'resources', 'preview', 'fetch')][string]$Action = 'test', [string]$Resource = '', [string]$Version = '', [string]$ConnectionId = 'ethos-default')
$ErrorActionPreference = 'Stop'
[Console]::OutputEncoding = [System.Text.UTF8Encoding]::new($false)
try {
    $diagnostic = Join-Path $PSScriptRoot 'test-ethos.ps1'
    if ($Action -in @('test', 'resources', 'preview', 'fetch')) {
        $explorerResource = $Resource; $explorerVersion = $Version
        . $diagnostic -ConnectionOnly -ConnectionId $ConnectionId
        if ($Action -in @('preview', 'fetch') -and $explorerResource -notmatch '^[a-z][a-z0-9-]{0,119}$') { throw 'Choose a valid resource.' }
        $token = $null
        try {
            function New-EthosReadToken {
                $auth = Invoke-EthosCheck -Path '/auth' -Method 'POST' -Credential $settings.api_key
                $value = ([string]$auth.Content).Trim().Trim('"')
                if ($value -notmatch '^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$') { throw 'Unexpected authentication response.' }
                return $value
            }
            $token = New-EthosReadToken
            if ($Action -eq 'test') {
                $null = Invoke-EthosCheck -Path '/admin/available-resources' -Method 'GET' -Credential $token
                @{success=$true;message='Connection successful. Authentication and resource discovery passed.'} | ConvertTo-Json -Compress
                return
            }
            if ($Action -eq 'fetch' -or ($Action -eq 'preview' -and $explorerResource -eq 'academic-periods')) {
                $rows = [System.Collections.Generic.List[object]]::new(); $offset = 0; $expected = $null
                $authRenewals = 0
                do {
                    $pagePath = '/api/' + $explorerResource + "?limit=100&offset=$offset"
                    try {
                        $response = Invoke-EthosCheck -Path $pagePath -Method 'GET' -Credential $token -Accept 'application/json'
                    } catch {
                        $readFailure = $_.Exception; $statusCode = $null
                        for ($depth = 0; $depth -lt 6 -and $null -ne $readFailure; $depth++) {
                            if ($readFailure.Data.Contains('EthosStatusCode')) { $statusCode = [int]$readFailure.Data['EthosStatusCode']; break }
                            $readFailure = $readFailure.InnerException
                        }
                        if ($statusCode -ne 401 -or $authRenewals -ge 3) { throw }
                        # Only retry this GET, once, after fresh authentication. A repeated provider 401 stops the fetch.
                        $token = New-EthosReadToken
                        $authRenewals++
                        $response = Invoke-EthosCheck -Path $pagePath -Method 'GET' -Credential $token -Accept 'application/json'
                    }
                    $countText = [string]($response.Headers['X-Total-Count'] -join '')
                    if ($countText -notmatch '^\d+$') { throw 'A complete import requires a valid total-count header. The saved list has not changed.' }
                    $total = [int]$countText
                    $referenceLimit = if ($explorerResource -eq 'educational-institutions') { 50000 } else { 500 }
                    if ($total -gt $referenceLimit) { throw "This resource contains $total records and exceeds the complete reference limit of $referenceLimit records. No partial import was saved." }
                    if ($null -ne $expected -and $expected -ne $total) { throw 'The resource changed during fetching. Retry; the saved list has not changed.' }
                    $expected = $total
                    if (([string]$response.Content).Length -gt 8000000 -or -not ([string]$response.Content).TrimStart().StartsWith('[')) { throw 'This resource does not return a supported list of rows.' }
                    try { $parsed = $response.Content | ConvertFrom-Json; $batch = @($parsed) } catch { throw 'The resource did not return readable JSON.' }
                    if ($batch.Count -eq 0 -and $offset -lt $total) { throw 'The resource returned an incomplete page. The saved list has not changed.' }
                    foreach ($row in $batch) {
                        if ($explorerResource -eq 'educational-institutions') {
                            # Keep the complete institution directory bounded and omit unrelated address/contact details.
                            $rows.Add([pscustomobject]@{id=$row.id;title=$row.title;description=$row.description;type=$row.type;homeInstitution=$row.homeInstitution})
                        } else { $rows.Add($row) }
                    }
                    $offset += $batch.Count
                } while ($offset -lt $total)
                if ($rows.Count -ne $expected) { throw 'The complete resource count could not be verified. The saved list has not changed.' }
                if ($Action -eq 'preview') {
                    $recent = @($rows.ToArray() | Sort-Object -Property @{Expression={
                        $date = [DateTimeOffset]::MinValue
                        if ([DateTimeOffset]::TryParse([string]$_.startOn, [ref]$date)) { $date.UtcDateTime } else { [DateTime]::MinValue }
                    };Descending=$true}, @{Expression={ [string]$_.id };Descending=$true} | Select-Object -First 20)
                    @{success=$true;message='Latest terms by start date.';data=$recent;total=[string]$expected;order='startOn-desc';mediaType=[string]($response.Headers['X-Media-Type'] -join '')} | ConvertTo-Json -Depth 32 -Compress
                } else {
                    @{success=$true;message='Complete resource fetched.';data=@($rows.ToArray())} | ConvertTo-Json -Depth 32 -Compress
                }
                return
            }
            $path = if ($Action -eq 'resources') { '/admin/available-resources' } else { '/api/' + $explorerResource + '?limit=20&offset=0' }
            $accept = 'application/json'
            $response = Invoke-EthosCheck -Path $path -Method 'GET' -Credential $token -Accept $accept
            $previewOrder = ''
            if ($Action -eq 'preview') {
                $countText = [string]($response.Headers['X-Total-Count'] -join '')
                $previewOrder = 'sample-reversed'
                if ($countText -match '^\d{1,9}$') {
                    $offset = [Math]::Max([int]$countText - 20, 0)
                    if ($offset -gt 0) {
                        $response = Invoke-EthosCheck -Path ('/api/' + $explorerResource + "?limit=20&offset=$offset") -Method 'GET' -Credential $token -Accept $accept
                        if ([string]($response.Headers['X-Total-Count'] -join '') -ne $countText) { throw 'The resource changed during preview. Reload the resource to try again.' }
                    }
                    $previewOrder = 'api-reversed'
                }
            }
            if (([string]$response.Content).Length -gt 8000000) { throw 'The resource response exceeds the preview size limit.' }
            try { $data = $response.Content | ConvertFrom-Json } catch { throw 'The resource did not return readable JSON.' }
            if ($Action -eq 'preview') {
                if (-not ([string]$response.Content).TrimStart().StartsWith('[')) { throw 'This resource does not return a list of rows.' }
                $data = @($data | Select-Object -First 20)
                [array]::Reverse($data)
            }
            @{success=$true;message='Read-only request completed.';data=@($data);total=[string]($response.Headers['X-Total-Count'] -join '');order=$previewOrder;mediaType=[string]($response.Headers['X-Media-Type'] -join '')} | ConvertTo-Json -Depth 32 -Compress
        } finally { $token = $null; $settings.api_key = $null }
        return
    }
    if ($Action -eq 'refresh') { $null = & $diagnostic -ExportReferenceData -ConnectionId $ConnectionId 3>$null }
    else { $null = & $diagnostic -SkipDiscovery -ConnectionId $ConnectionId 3>$null }
    $message = if ($Action -eq 'refresh') { 'Reference snapshot refreshed. Open Terms or Academic Programs in Validation lists to import it.' } else { 'Connection successful. Authentication, academic periods, and academic programs all passed.' }
    @{success=$true; message=$message} | ConvertTo-Json -Compress
} catch {
    # The diagnostic throws fixed, redacted messages; never serialize the original error record.
    @{success=$false; message=[string]$_.Exception.Message} | ConvertTo-Json -Compress
}
