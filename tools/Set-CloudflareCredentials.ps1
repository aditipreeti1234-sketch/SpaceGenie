$ErrorActionPreference = 'Stop'

$accountId = Read-Host 'Cloudflare account ID (32 hexadecimal characters)'
if ($accountId -notmatch '^[a-fA-F0-9]{32}$') {
    throw 'The account ID must be exactly 32 hexadecimal characters.'
}

$secureToken = Read-Host 'Cloudflare Workers AI API token' -AsSecureString
if ($secureToken.Length -lt 10) {
    throw 'The API token appears too short; no variables were changed.'
}

$tokenPointer = [IntPtr]::Zero
try {
    $tokenPointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secureToken)
    $plainToken = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($tokenPointer)
    [Environment]::SetEnvironmentVariable('CLOUDFLARE_ACCOUNT_ID', $accountId, 'User')
    [Environment]::SetEnvironmentVariable('CLOUDFLARE_API_TOKEN', $plainToken, 'User')
} finally {
    if ($tokenPointer -ne [IntPtr]::Zero) {
        [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($tokenPointer)
    }
    $plainToken = $null
    $secureToken.Dispose()
}

Write-Output 'Credentials stored in the current Windows user environment. Restart the XAMPP Control Panel and Apache, then run tools/Check-CloudflareCredentials.ps1.'
