[CmdletBinding()]
param([string]$Address = $env:CRM_LAN_PREVIEW_IP, [switch]$Background)

$ErrorActionPreference = 'Stop'
$crmRoot = Split-Path -Parent $PSScriptRoot
$crmLocalConfig = Join-Path $crmRoot 'config/lan-preview.local.json'
if (!$Address -and (Test-Path -LiteralPath $crmLocalConfig -PathType Leaf)) {
    $Address = (Get-Content -LiteralPath $crmLocalConfig -Raw | ConvertFrom-Json).address
}
if (!$Address) { throw 'Pass a private IPv4 address with -Address or set address in config/lan-preview.local.json.' }
$crmPhp = Join-Path $env:TEMP 'crm-php-runtime\php\php.exe'
if (!(Test-Path -LiteralPath $crmPhp -PathType Leaf)) {
    $crmPhp = (Get-Command php -CommandType Application -ErrorAction Stop | Select-Object -First 1).Source
}
$crmAddresses = @([Net.NetworkInformation.NetworkInterface]::GetAllNetworkInterfaces() | ForEach-Object {
    $_.GetIPProperties().UnicastAddresses | Where-Object { $_.Address.AddressFamily -eq 'InterNetwork' -and $_.Address.ToString() -eq $Address }
})
if ($crmAddresses.Count -ne 1 -or $Address -notmatch '^(10\.|172\.(1[6-9]|2[0-9]|3[01])\.|192\.168\.)') { throw 'Choose a private IPv4 address currently assigned to this computer.' }
$crmIpBytes = $crmAddresses[0].Address.GetAddressBytes()
$crmMaskBytes = $crmAddresses[0].IPv4Mask.GetAddressBytes()
$crmNetwork = for ($i=0; $i -lt 4; $i++) { $crmIpBytes[$i] -band $crmMaskBytes[$i] }
$crmPrefix = 0
foreach ($crmByte in $crmMaskBytes) { for ($bit=7; $bit -ge 0; $bit--) { if ($crmByte -band (1 -shl $bit)) { $crmPrefix++ } } }
$crmSubnet = ($crmNetwork -join '.') + '/' + $crmPrefix
$crmSocket = [Net.Sockets.TcpClient]::new()
try {
    try { $crmListening = $crmSocket.ConnectAsync($Address, 8000).Wait(750) -and $crmSocket.Connected } catch { $crmListening = $false }
    if ($crmListening) { throw 'The LAN address already has a server on port 8000. No credentials were changed.' }
} finally { $crmSocket.Dispose() }
$crmStorage = Join-Path $crmRoot 'storage'
$crmTemporary = Join-Path $crmStorage 'runtime-tmp'
if (!(Test-Path -LiteralPath $crmTemporary -PathType Container)) { New-Item -ItemType Directory -Path $crmTemporary | Out-Null }
& $crmPhp -d "sys_temp_dir=$crmTemporary" -r '$f=tmpfile(); if (!$f) { exit(1); } fclose($f);'
if ($LASTEXITCODE -ne 0) { throw 'CRM temporary storage is not writable. The server was not started.' }
$crmStaffStore = if ($env:CRM_STAFF_STORE) { $env:CRM_STAFF_STORE } else { Join-Path $crmStorage 'staff-users.json' }
$crmNamedLogin = (Test-Path -LiteralPath $crmStaffStore) -or (Test-Path -LiteralPath ($crmStaffStore + '.enabled'))
$crmHash = ''
$crmAccessFile = Join-Path $crmStorage 'lan-preview-access.txt'
if (!$crmNamedLogin) {
    $crmPassword = [Guid]::NewGuid().ToString('N')
    $crmHash = $crmPassword | & $crmPhp -r 'echo password_hash(trim(stream_get_contents(STDIN)), PASSWORD_DEFAULT);'
    if ($LASTEXITCODE -ne 0 -or !$crmHash) { throw 'Could not prepare the temporary preview credentials.' }
    [IO.File]::WriteAllText($crmAccessFile, "URL: http://${Address}:8000/?page=work`r`nUsername: preview`r`nPassword: $crmPassword`r`nTemporary LAN demo only. Password changes on restart.`r`n", [Text.UTF8Encoding]::new($false))
}
$crmPreviousIp = $env:CRM_LAN_PREVIEW_IP
$crmPreviousSubnet = $env:CRM_LAN_PREVIEW_SUBNET
$crmPreviousHash = $env:CRM_LAN_PREVIEW_PASSWORD_HASH
$env:CRM_LAN_PREVIEW_IP = $Address
$env:CRM_LAN_PREVIEW_SUBNET = $crmSubnet
$env:CRM_LAN_PREVIEW_PASSWORD_HASH = [string]$crmHash
try {
    Write-Host "LAN preview: http://${Address}:8000/?page=work"
    if ($crmNamedLogin) { Write-Host "Staff sign-in: http://${Address}:8000/login.php (passwords persist across restarts)" } else { Write-Host "Temporary login details: $crmAccessFile" }
    Write-Host 'Forms and lists are shared. Staff use their own accounts; authorized API tests and previews are available over LAN.'
    if ($Background) {
        $crmProcess = Start-Process -FilePath $crmPhp -ArgumentList @('-d', "`"sys_temp_dir=$crmTemporary`"", '-d', "`"upload_tmp_dir=$crmTemporary`"", '-S', "${Address}:8000", '-t', 'public') -WorkingDirectory $crmRoot -WindowStyle Hidden -RedirectStandardOutput (Join-Path $crmStorage 'lan-preview.stdout.log') -RedirectStandardError (Join-Path $crmStorage 'lan-preview.stderr.log') -PassThru
        @{pid=$crmProcess.Id;startedAt=$crmProcess.StartTime.ToUniversalTime().ToString('o');address=$Address;php=$crmPhp} | ConvertTo-Json | Set-Content -LiteralPath (Join-Path $crmStorage 'lan-preview-server.json') -Encoding UTF8
        Write-Host 'LAN server started in the background.'
    } else {
        Write-Host 'Keep this window open. Ctrl+C stops the LAN preview.'
        Push-Location -LiteralPath $crmRoot
        try { & $crmPhp -d "sys_temp_dir=$crmTemporary" -d "upload_tmp_dir=$crmTemporary" -S "${Address}:8000" -t public; if ($LASTEXITCODE -ne 0) { throw 'LAN server could not start.' } } finally { Pop-Location }
    }
} finally {
    $env:CRM_LAN_PREVIEW_IP = $crmPreviousIp
    $env:CRM_LAN_PREVIEW_SUBNET = $crmPreviousSubnet
    $env:CRM_LAN_PREVIEW_PASSWORD_HASH = $crmPreviousHash
    $crmPassword = $null; $crmHash = $null
}
