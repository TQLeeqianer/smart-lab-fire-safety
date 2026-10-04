$ErrorActionPreference = 'Stop'

$chrome = 'C:\Program Files (x86)\Google\Chrome\Application\chrome.exe'
$edge = 'C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe'
$ffmpeg = (Get-Command ffmpeg -ErrorAction SilentlyContinue).Source
$ffprobe = (Get-Command ffprobe -ErrorAction SilentlyContinue).Source

$browser = if (Test-Path -LiteralPath $chrome) { $chrome } elseif (Test-Path -LiteralPath $edge) { $edge } else { $null }
if (-not $browser) {
    throw 'A Chromium browser was not found at the expected Chrome or Edge path.'
}
if (-not $ffmpeg) {
    throw 'ffmpeg is required to render the design simulation video.'
}
if (-not $ffprobe) {
    throw 'ffprobe is required to verify the rendered video.'
}

$sourceRoot = [IO.Path]::GetFullPath($PSScriptRoot)
$framesDir = [IO.Path]::GetFullPath((Join-Path $PSScriptRoot 'frames'))
$profileDir = [IO.Path]::GetFullPath((Join-Path $PSScriptRoot '.edge-profiles'))
$repoRoot = [IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..\..'))
$artifactDir = Join-Path $repoRoot 'artifacts\safety-drill-studio'
$outputPath = Join-Path $artifactDir 'Safety_Drill_Studio_Design_Simulation.mp4'
$concatPath = Join-Path $framesDir 'concat.txt'

foreach ($temporaryPath in @($framesDir, $profileDir)) {
    if (-not $temporaryPath.StartsWith($sourceRoot, [StringComparison]::OrdinalIgnoreCase)) {
        throw "Refusing to remove a temporary path outside the preview directory: $temporaryPath"
    }
    if (Test-Path -LiteralPath $temporaryPath) {
        Remove-Item -LiteralPath $temporaryPath -Recurse -Force
    }
}

New-Item -ItemType Directory -Path $framesDir -Force | Out-Null
New-Item -ItemType Directory -Path $profileDir -Force | Out-Null
New-Item -ItemType Directory -Path $artifactDir -Force | Out-Null

$indexPath = [IO.Path]::GetFullPath((Join-Path $PSScriptRoot 'index.html'))
$indexUri = ([Uri]$indexPath).AbsoluteUri

for ($scene = 0; $scene -lt 7; $scene++) {
    $framePath = Join-Path $framesDir ('scene-{0:D2}.png' -f $scene)
    $sceneProfile = Join-Path $profileDir ('scene-{0:D2}' -f $scene)
    New-Item -ItemType Directory -Path $sceneProfile -Force | Out-Null
    $arguments = @(
        '--headless=new',
        '--disable-gpu',
        '--hide-scrollbars',
        '--force-device-scale-factor=1',
        '--window-size=1920,1080',
        "--user-data-dir=$sceneProfile",
        "--screenshot=$framePath",
        "${indexUri}?scene=$scene"
    )
    & $browser @arguments | Out-Null
    $captureDeadline = [DateTime]::UtcNow.AddSeconds(120)
    while ([DateTime]::UtcNow -lt $captureDeadline) {
        if ((Test-Path -LiteralPath $framePath) -and (Get-Item -LiteralPath $framePath).Length -gt 0) {
            break
        }
        Start-Sleep -Milliseconds 250
    }
    if (-not (Test-Path -LiteralPath $framePath) -or (Get-Item -LiteralPath $framePath).Length -eq 0) {
        throw "Edge failed to capture scene $scene."
    }
}

$frames = @(Get-ChildItem -LiteralPath $framesDir -Filter 'scene-*.png' | Sort-Object Name)
if ($frames.Count -ne 7) {
    throw "Expected exactly seven scene screenshots, found $($frames.Count)."
}

$concatLines = foreach ($frame in $frames) {
    $ffmpegPath = $frame.FullName.Replace('\', '/')
    "file '$ffmpegPath'"
    'duration 10'
}
$lastPath = $frames[-1].FullName.Replace('\', '/')
$concatLines += "file '$lastPath'"
[System.IO.File]::WriteAllLines(
    $concatPath,
    $concatLines,
    [System.Text.UTF8Encoding]::new($false)
)

& $ffmpeg -y -f concat -safe 0 -i $concatPath -vf 'fps=30,format=yuv420p' -c:v libx264 -movflags +faststart $outputPath
if ($LASTEXITCODE -ne 0 -or -not (Test-Path -LiteralPath $outputPath)) {
    throw 'ffmpeg failed to create the design simulation video.'
}

$probe = & $ffprobe -v error -show_entries 'stream=width,height:format=duration' -of default=noprint_wrappers=1 $outputPath
$probeText = $probe -join "`n"
if ($probeText -notmatch 'width=1920' -or $probeText -notmatch 'height=1080') {
    throw "Unexpected video dimensions.`n$probeText"
}
$durationMatch = [regex]::Match($probeText, 'duration=([0-9.]+)')
if (-not $durationMatch.Success) {
    throw "Unable to read video duration.`n$probeText"
}
$duration = [double]$durationMatch.Groups[1].Value
if ($duration -lt 60 -or $duration -gt 90) {
    throw "Video duration $duration seconds is outside the required 60-90 second range."
}

Write-Output $outputPath
Write-Output $probeText
