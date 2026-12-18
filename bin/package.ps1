# Builds a clean deploy package for the NAS: only what the server needs.
# No local config.php and an empty data/ folder.
#   powershell -ExecutionPolicy Bypass -File bin\package.ps1            update package (no setup.php)
#   powershell -ExecutionPolicy Bypass -File bin\package.ps1 -Install   first install (with setup.php)
# Result: dist\rating-update-<date>.zip, or dist\rating-install-<date>.zip. Unzip over /web/rating on
# the NAS: it never contains config.php or anything in data/ except data/.htaccess.
param([switch]$Install)

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$stamp = Get-Date -Format 'yyyyMMdd-HHmm'
$dist = Join-Path $root 'dist'
$stage = Join-Path $dist ($(if ($Install) { "rating-install-$stamp" } else { "rating-update-$stamp" }))
$zip = "$stage.zip"

if (Test-Path $stage) { Remove-Item -Recurse -Force $stage }
New-Item -ItemType Directory -Force -Path $stage | Out-Null

# Folders copied whole.
foreach ($dir in 'public', 'src', 'views', 'lang', 'migrations') {
    Copy-Item -Recurse -Force (Join-Path $root $dir) (Join-Path $stage $dir)
}

# setup.php creates the admin on a first install only; an update package leaves it out, so
# unzipping over a running site never brings it back.
if (-not $Install) {
    Remove-Item -Force (Join-Path (Join-Path $stage 'public') 'setup.php')
}

# Single files. config.sample.php only: the real config.php is made on the NAS.
# .htaccess forwards to public/ when the portal points at the app folder instead.
foreach ($file in '.htaccess', 'config.sample.php', 'README.md', 'LICENSE', 'SHARED-LOGIN.md') {
    Copy-Item (Join-Path $root $file) (Join-Path $stage $file)
}

# The shared-login merge script (see SHARED-LOGIN.md).
New-Item -ItemType Directory -Force -Path (Join-Path $stage 'bin') | Out-Null
Copy-Item (Join-Path $root 'bin\merge-accounts.php') (Join-Path $stage 'bin\merge-accounts.php')

# An empty data/ folder with its safety net; the database is created on first visit.
New-Item -ItemType Directory -Force -Path (Join-Path $stage 'data') | Out-Null
Copy-Item (Join-Path (Join-Path $root 'data') '.htaccess') (Join-Path (Join-Path $stage 'data') '.htaccess')

# Safety checks: nothing from development may slip in.
$forbidden = Get-ChildItem -Recurse -Force $stage | Where-Object {
    $_.Name -in @('config.php', 'app.key', 'vapid.pem', '.DS_Store', 'Thumbs.db', '__pycache__') -or
    $_.Name -like '*.sqlite*' -or
    $_.FullName -match '[\\/]data[\\/](sessions|logs|images|files)'
}
if ($forbidden) {
    Remove-Item -Recurse -Force $stage
    throw "Refusing to package development files: $($forbidden.FullName -join ', ')"
}

if (Test-Path $zip) { Remove-Item $zip }
# ZipFile rather than Compress-Archive: it keeps dot files such as .htaccess on every system.
Add-Type -AssemblyName System.IO.Compression.FileSystem
[System.IO.Compression.ZipFile]::CreateFromDirectory($stage, $zip, [System.IO.Compression.CompressionLevel]::Optimal, $false)
Remove-Item -Recurse -Force $stage
$size = [math]::Round((Get-Item $zip).Length / 1MB, 2)
Write-Output "Built $zip ($size MB)"
