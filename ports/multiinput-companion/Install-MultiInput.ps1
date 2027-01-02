# GNU GPL v3 or later. Per-user installation only; no administrator privileges.
$ErrorActionPreference = 'Stop'
$root = Join-Path $env:LOCALAPPDATA 'mmoGame\MultiInput'
$native = Join-Path $root 'native'
$extension = Join-Path $root 'extension'
$csc = @(
    (Join-Path $env:WINDIR 'Microsoft.NET\Framework64\v4.0.30319\csc.exe'),
    (Join-Path $env:WINDIR 'Microsoft.NET\Framework\v4.0.30319\csc.exe')
) | Where-Object { Test-Path $_ } | Select-Object -First 1
if (-not $csc) { throw 'The Windows .NET Framework 4.x C# compiler was not found.' }
$exe = Join-Path $native 'MultiInput.exe'
# Compile and verify in a disposable directory before changing the working installation.
$stage = Join-Path $env:TEMP ('OLG-MultiInput-' + [Guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Force -Path $stage | Out-Null
try {
    $candidate = Join-Path $stage 'MultiInput.exe'
    & $csc /nologo /target:exe /optimize+ /platform:anycpu /reference:System.Windows.Forms.dll /reference:System.Drawing.dll /reference:System.Web.Extensions.dll "/out:$candidate" (Join-Path $PSScriptRoot 'native\MultiInput.cs')
    if ($LASTEXITCODE -ne 0 -or -not (Test-Path $candidate)) { throw 'Compilation failed; previous installation untouched.' }
    & $candidate --selftest
    if ($LASTEXITCODE -ne 0) { throw 'MultiInput self-test failed; previous installation untouched.' }
    New-Item -ItemType Directory -Force -Path $native, $extension | Out-Null
    Copy-Item -Path $candidate -Destination $exe -Force
    Copy-Item -Path (Join-Path $PSScriptRoot 'native\MultiInput.cs') -Destination $native -Force
    Copy-Item -Path (Join-Path $PSScriptRoot 'extension\*') -Destination $extension -Force
} finally {
    Remove-Item -LiteralPath $stage -Recurse -Force
}
$id = (Get-Content (Join-Path $PSScriptRoot 'extension-id.txt') -Raw).Trim()
if ($id -notmatch '^[a-p]{32}$') { throw 'Invalid extension ID.' }
$manifest = @{
    name = 'org.mmogame.multiinput'
    description = 'Octopus Learning Games independent Windows mice and keyboards'
    path = $exe
    type = 'stdio'
    allowed_origins = @("chrome-extension://$id/")
}
$manifestPath = Join-Path $native 'org.mmogame.multiinput.json'
[IO.File]::WriteAllText($manifestPath, ($manifest | ConvertTo-Json -Depth 4), (New-Object System.Text.UTF8Encoding($false)))
function Ensure-RegistryKey([string] $key) {
    if (-not (Test-Path $key)) {
        Ensure-RegistryKey (Split-Path -Parent $key)
        New-Item -Path $key -Force | Out-Null
    }
}
foreach ($base in @('HKCU:\Software\Google\Chrome\NativeMessagingHosts', 'HKCU:\Software\Microsoft\Edge\NativeMessagingHosts')) {
    $location = Join-Path $base 'org.mmogame.multiinput'
    Ensure-RegistryKey $location
    Set-Item -Path $location -Value $manifestPath
}
Write-Host "Installed for the current Windows user."
Write-Host "Open chrome://extensions or edge://extensions, enable Developer mode, select Load unpacked, and choose:"
Write-Host $extension
Write-Host "Expected extension ID: $id"
Write-Host 'Open a supported Octopus Learning Games activity. Click the extension icon after entering a 2+ player game.'
