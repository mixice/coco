$ErrorActionPreference = "Stop"

$root = (Resolve-Path -LiteralPath ".").Path
$distRoot = Join-Path $root "dist"
$launcherOut = Join-Path $root "build\portable-launchers"
$out = Join-Path $distRoot "coco"
$zip = Join-Path $distRoot "coco.zip"
$legacyZip = Join-Path $distRoot "coco-light.zip"

if (Test-Path -LiteralPath $launcherOut) {
    $launcherOutResolved = (Resolve-Path -LiteralPath $launcherOut).Path
    if (-not $launcherOutResolved.StartsWith($root, [System.StringComparison]::OrdinalIgnoreCase)) {
        throw "Refusing to remove launcher output outside workspace: $launcherOutResolved"
    }
    Remove-Item -LiteralPath $launcherOutResolved -Recurse -Force
}
New-Item -ItemType Directory -Path $launcherOut | Out-Null

python -m PyInstaller --clean --noconfirm --distpath $launcherOut coco-portable-main.spec
python -m PyInstaller --clean --noconfirm --distpath $launcherOut coco-portable-setup.spec

if (-not (Test-Path -LiteralPath $distRoot)) {
    New-Item -ItemType Directory -Path $distRoot | Out-Null
}
if (Test-Path -LiteralPath $out) {
    $outResolved = (Resolve-Path -LiteralPath $out).Path
    if (-not $outResolved.StartsWith($root, [System.StringComparison]::OrdinalIgnoreCase)) {
        throw "Refusing to remove output outside workspace: $outResolved"
    }
    Remove-Item -LiteralPath $outResolved -Recurse -Force
}

New-Item -ItemType Directory -Path $out | Out-Null
New-Item -ItemType Directory -Path (Join-Path $out "core") | Out-Null

Copy-Item -LiteralPath (Join-Path $launcherOut "coco.exe") -Destination (Join-Path $out "coco.exe") -Force
Copy-Item -LiteralPath (Join-Path $launcherOut "setup.exe") -Destination (Join-Path $out "setup.exe") -Force

Copy-Item -LiteralPath (Join-Path $root "coco.pyw") -Destination (Join-Path $out "core\coco.pyw") -Force
Copy-Item -LiteralPath (Join-Path $root "cli.py") -Destination (Join-Path $out "core\cli.py") -Force
Copy-Item -LiteralPath (Join-Path $root "requirements.txt") -Destination (Join-Path $out "core\requirements.txt") -Force
Copy-Item -LiteralPath (Join-Path $root "coco") -Destination (Join-Path $out "core\coco") -Recurse -Force
Copy-Item -LiteralPath (Join-Path $root "gui") -Destination (Join-Path $out "core\gui") -Recurse -Force
Copy-Item -LiteralPath (Join-Path $root "agents") -Destination (Join-Path $out "agents") -Recurse -Force

Get-ChildItem -LiteralPath $out -Recurse -Directory -Force |
    Where-Object { $_.Name -eq "__pycache__" } |
    ForEach-Object { Remove-Item -LiteralPath $_.FullName -Recurse -Force }

foreach ($staleRootFile in @("coco.exe", "setup.exe")) {
    $stalePath = Join-Path $distRoot $staleRootFile
    if (Test-Path -LiteralPath $stalePath) {
        Remove-Item -LiteralPath $stalePath -Force
    }
}

foreach ($archive in @($zip, $legacyZip)) {
    if (Test-Path -LiteralPath $archive) {
        Remove-Item -LiteralPath $archive -Force
    }
}
Compress-Archive -LiteralPath $out -DestinationPath $zip -Force

$size = (Get-ChildItem -LiteralPath $out -Recurse -File | Measure-Object -Property Length -Sum).Sum
"Portable package: $out"
"Portable package size without runtime deps: {0:N2} MB" -f ($size / 1MB)
"Portable archive: $zip"
