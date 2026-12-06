param(
    [ValidateRange(1024, 65535)]
    [int] $Port = 8787,
    [string] $PhpPath = 'D:\phpstudy_pro\Extensions\php\php8.2.9nts\php.exe'
)

$ErrorActionPreference = 'Stop'
$project = (Resolve-Path -LiteralPath (Join-Path $PSScriptRoot '..')).Path
if (-not (Test-Path -LiteralPath $PhpPath -PathType Leaf)) {
    $PhpPath = (Get-Command php -CommandType Application).Source
}

$loaded = @(& $PhpPath -m)
$extensions = foreach ($module in @('pdo_sqlite', 'gd', 'mbstring')) {
    if ($loaded -notcontains $module) {
        '-d'
        "extension=$module"
    }
}

& $PhpPath @extensions -r "exit(PHP_VERSION_ID >= 80200 && extension_loaded('pdo_sqlite') && function_exists('imagepng') && extension_loaded('mbstring') ? 0 : 1);"
if ($LASTEXITCODE -ne 0) {
    throw 'PHP 8.2 or newer with pdo_sqlite, gd and mbstring is required.'
}
if (-not (Test-Path -LiteralPath (Join-Path $project 'vendor/autoload.php'))) {
    throw 'Run composer install --no-dev in the project directory first.'
}

$previousDataDirectory = $env:SHORTLINK_DATA_DIR
$env:SHORTLINK_DATA_DIR = Join-Path $project "var/local-$Port"
$origin = "http://127.0.0.1:$Port"
try {
    if (-not (Test-Path -LiteralPath (Join-Path $env:SHORTLINK_DATA_DIR 'shortlink.sqlite'))) {
        $secret = Read-Host 'Create a password for admin (12-72 bytes)' -AsSecureString
        $passwordPointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secret)
        try {
            $OutputEncoding = [Text.UTF8Encoding]::new($false)
            [Runtime.InteropServices.Marshal]::PtrToStringBSTR($passwordPointer) |
                & $PhpPath @extensions (Join-Path $PSScriptRoot 'setup.php') $origin admin
            if ($LASTEXITCODE -ne 0) {
                exit $LASTEXITCODE
            }
        } finally {
            [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($passwordPointer)
            $secret.Dispose()
        }
    }

    Write-Host "Admin URL: $origin/admin/"
    & $PhpPath @extensions -S "127.0.0.1:$Port" -t (Join-Path $project 'public') (Join-Path $PSScriptRoot 'router.php')
} finally {
    $env:SHORTLINK_DATA_DIR = $previousDataDirectory
}
