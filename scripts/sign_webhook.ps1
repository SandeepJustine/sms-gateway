Param(
    [Parameter(Mandatory=$true)] [string]$PayloadFile,
    [Parameter(Mandatory=$true)] [string]$Secret,
    [string]$Url = "http://localhost/sms-gateway/api/onekhusa_webhook.php"
)
$raw = Get-Content -Raw -Path $PayloadFile
$hmac = New-Object System.Security.Cryptography.HMACSHA256
$hmac.Key = [Text.Encoding]::UTF8.GetBytes($Secret)
$bytes = $hmac.ComputeHash([Text.Encoding]::UTF8.GetBytes($raw))
$b64 = [Convert]::ToBase64String($bytes)
# base64url
$b64url = $b64.Replace('+','-').Replace('/','_').TrimEnd('=')
Write-Host "Signature: $b64url"

Invoke-RestMethod -Uri $Url -Method Post -Headers @{ 'Content-Type' = 'application/json'; 'Signature' = $b64url } -Body $raw -Verbose
