# GNU GPL v3 or later. Remove only this companion's per-user registration.
$ErrorActionPreference = 'Stop'
$root = Join-Path $env:LOCALAPPDATA 'mmoGame\MultiInput'
$manifest = Join-Path $root 'native\org.mmogame.multiinput.json'
foreach ($base in @('HKCU:\Software\Google\Chrome\NativeMessagingHosts', 'HKCU:\Software\Microsoft\Edge\NativeMessagingHosts')) {
    $location = Join-Path $base 'org.mmogame.multiinput'
    if ((Test-Path $location) -and ((Get-Item $location).GetValue('') -eq $manifest)) {
        Remove-Item -LiteralPath $location
    }
}
Write-Host 'Native host registration removed. Remove the extension in your browser, then delete the companion folder:'
Write-Host $root
