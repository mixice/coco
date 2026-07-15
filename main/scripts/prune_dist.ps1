param(
    [string]$DistDir = "dist\coco"
)

$ErrorActionPreference = "Stop"

$root = (Resolve-Path -LiteralPath $DistDir).Path
$qtRoot = Join-Path $root "_internal\PyQt6\Qt6"

function Remove-InDist {
    param([string]$Path)
    $resolved = Resolve-Path -LiteralPath $Path -ErrorAction SilentlyContinue
    if (-not $resolved) {
        return
    }
    foreach ($item in $resolved) {
        if (-not $item.Path.StartsWith($root, [System.StringComparison]::OrdinalIgnoreCase)) {
            throw "Refusing to remove path outside dist: $($item.Path)"
        }
        Remove-Item -LiteralPath $item.Path -Recurse -Force
    }
}

$resources = Join-Path $qtRoot "resources"
foreach ($name in @(
    "qtwebengine_devtools_resources.debug.pak",
    "qtwebengine_devtools_resources.pak",
    "qtwebengine_resources.debug.pak",
    "qtwebengine_resources_100p.debug.pak",
    "qtwebengine_resources_200p.debug.pak",
    "v8_context_snapshot.debug.bin"
)) {
    Remove-InDist (Join-Path $resources $name)
}

$locales = Join-Path $qtRoot "translations\qtwebengine_locales"
if (Test-Path -LiteralPath $locales) {
    Get-ChildItem -LiteralPath $locales -File |
        Where-Object { $_.Name -notin @("en-US.pak", "zh-CN.pak", "zh-TW.pak") } |
        ForEach-Object { Remove-InDist $_.FullName }
}

$beforeZipFiles = @(
    (Join-Path $root ".coco"),
    (Join-Path $root "bridge.err.log"),
    (Join-Path $root "bridge.out.log"),
    (Join-Path $root "desktop.err.log"),
    (Join-Path $root "desktop.out.log")
)
foreach ($item in $beforeZipFiles) {
    Remove-InDist $item
}

$size = (Get-ChildItem -LiteralPath $root -Recurse -File | Measure-Object -Property Length -Sum).Sum
"Pruned package size: {0:N2} MB" -f ($size / 1MB)
