param(
    [string]$Php = 'C:\Program Files\PHP\8.3.32\ts\x64\php.exe',
    [string]$Composer = '.tools\composer.phar'
)

$ErrorActionPreference = 'Stop'
$project = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$buildRoot = Join-Path $project '.build'
$stage = Join-Path $buildRoot 'com_freecaldav'
[xml]$manifest = Get-Content -LiteralPath (Join-Path $project 'freecaldav.xml')
$version = [string]$manifest.extension.version
$zip = Join-Path $buildRoot "free-caldav-dpcalendar-$version.zip"

if (-not $buildRoot.StartsWith($project + [IO.Path]::DirectorySeparatorChar)) {
    throw 'Unsafe build path.'
}

if (Test-Path -LiteralPath $buildRoot) {
    $resolved = (Resolve-Path -LiteralPath $buildRoot).Path
    if (-not $resolved.StartsWith($project + [IO.Path]::DirectorySeparatorChar)) {
        throw 'Refusing to remove an unsafe build path.'
    }
    Remove-Item -LiteralPath $buildRoot -Recurse -Force
}

New-Item -ItemType Directory -Path $stage | Out-Null

foreach ($item in @(
    'administrator',
    'site',
    'media',
    'docs',
    'tests',
    'freecaldav.xml',
    'script.php',
    'README.md',
    'FILE_TREE.md',
    'TEST_REPORT.md',
    'LICENSE',
    'THIRD_PARTY_NOTICES.md'
)) {
    Copy-Item -LiteralPath (Join-Path $project $item) -Destination $stage -Recurse
}

Copy-Item -LiteralPath (Join-Path $project 'composer.json') -Destination (Join-Path $stage 'administrator')
Copy-Item -LiteralPath (Join-Path $project 'composer.lock') -Destination (Join-Path $stage 'administrator')

$stageAdmin = Join-Path $stage 'administrator'
$composerPath = Join-Path $project $Composer
$composerArguments = @(
    'install',
    "--working-dir=$stageAdmin",
    '--no-dev',
    '--no-interaction',
    '--prefer-dist',
    '--optimize-autoloader'
)

if (Test-Path -LiteralPath $composerPath) {
    & $Php -d extension=mbstring -d extension=openssl -d extension=curl -d extension=zip `
        $composerPath @composerArguments
} else {
    & $Composer @composerArguments
}

if ($LASTEXITCODE -ne 0) {
    throw 'Composer production install failed.'
}

$runtimeRoot = (Resolve-Path -LiteralPath (Join-Path $stageAdmin 'vendor')).Path

foreach ($relativePath in @(
    'bin',
    'sabre/dav/bin',
    'sabre/http/bin',
    'sabre/http/tests',
    'sabre/vobject/bin',
    'sabre/xml/bin'
)) {
    $target = Join-Path $runtimeRoot $relativePath

    if (-not (Test-Path -LiteralPath $target)) {
        continue
    }

    $resolvedTarget = (Resolve-Path -LiteralPath $target).Path

    if (-not $resolvedTarget.StartsWith($runtimeRoot + [IO.Path]::DirectorySeparatorChar)) {
        throw 'Refusing to prune an unsafe runtime path.'
    }

    Remove-Item -LiteralPath $resolvedTarget -Recurse -Force
}

Remove-Item -LiteralPath (Join-Path $stage 'administrator/composer.json') -Force
Remove-Item -LiteralPath (Join-Path $stage 'administrator/composer.lock') -Force

& $Php -d extension=zip (Join-Path $project 'build\create-zip.php') $stage $zip

if ($LASTEXITCODE -ne 0) {
    throw 'ZIP creation failed.'
}

Write-Output $zip
