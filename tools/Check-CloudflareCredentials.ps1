$names = @('CLOUDFLARE_ACCOUNT_ID', 'CLOUDFLARE_API_TOKEN')
$missing = $false
foreach ($name in $names) {
    $value = [Environment]::GetEnvironmentVariable($name, 'Process')
    if ([string]::IsNullOrWhiteSpace($value)) {
        Write-Output "$name=missing"
        $missing = $true
    } else {
        Write-Output "$name=set"
    }
}
if ($missing) { exit 1 }
