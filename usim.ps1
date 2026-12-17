#requires -Version 5.1

<#
    USIM Development Launcher
    Windows PowerShell 5.1 / PowerShell 7

    Usage:
        .\usim.ps1
        .\usim.ps1 -OpenBrowser
        .\usim.ps1 -Reset
        .\usim.ps1 -Help
#>

[CmdletBinding()]
param(
    [switch]$Reset,
    [switch]$OpenBrowser,
    [switch]$Help
)

Set-StrictMode -Version Latest
$ErrorActionPreference = "Stop"

# ============================================================
# PROJECT DIRECTORY
# ============================================================

$ProjectDir = $PSScriptRoot

if ([string]::IsNullOrWhiteSpace($ProjectDir)) {
    $ProjectDir = (Get-Location).Path
}

Set-Location $ProjectDir

$QueueProcess = $null
$ReverbProcess = $null
$BrowserWaiterJob = $null
$ServerPort = $null
$AppUrl = $null

# ============================================================
# OUTPUT
# ============================================================

function Write-Info {
    param([string]$Message)
    Write-Host "[INFO] $Message" -ForegroundColor Cyan
}

function Write-Success {
    param([string]$Message)
    Write-Host "[OK] $Message" -ForegroundColor Green
}

function Write-WarningMessage {
    param([string]$Message)
    Write-Host "[WARNING] $Message" -ForegroundColor Yellow
}

function Write-ErrorMessage {
    param([string]$Message)
    Write-Host "[ERROR] $Message" -ForegroundColor Red
}

# ============================================================
# HELP
# ============================================================

if ($Help) {
    @"
USIM Development Launcher

Usage:
    .\usim.ps1 [options]

Options:
    -Reset          Reset database, migrate and seed
    -OpenBrowser    Open the default browser automatically when the server is ready
    -Help           Show this help

Examples:
    .\usim.ps1
    .\usim.ps1 -OpenBrowser
    .\usim.ps1 -Reset
"@
    exit 0
}

# ============================================================
# EXECUTE PHP
# ============================================================

function Invoke-PHP {
    param(
        [Parameter(Mandatory)]
        [string]$Code,

        [string[]]$Arguments = @()
    )

    $Code | & php @Arguments

    if ($LASTEXITCODE -ne 0) {
        throw "PHP execution failed (exit code: $LASTEXITCODE)."
    }
}

# ============================================================
# EXECUTE ARTISAN
# ============================================================

function Invoke-Artisan {
    param(
        [Parameter(Mandatory)]
        [string[]]$Arguments
    )

    Write-Info "php artisan $($Arguments -join ' ')"

    & php artisan @Arguments

    if ($LASTEXITCODE -ne 0) {
        throw "Artisan command failed: $($Arguments -join ' ')"
    }
}

# ============================================================
# ENVIRONMENT VALIDATION
# ============================================================

function Test-Environment {

    $requiredFiles = @(
        ".env",
        "artisan",
        "vendor/autoload.php"
    )

    foreach ($file in $requiredFiles) {
        if (-not (Test-Path $file -PathType Leaf)) {
            throw "Required file not found: $file"
        }
    }

    if (-not (Get-Command php -ErrorAction SilentlyContinue)) {
        throw "PHP executable not found in PATH."
    }

    # Validate PHP and Composer autoload.
    & php -r "require 'vendor/autoload.php'; exit(class_exists('Dotenv\Dotenv') ? 0 : 1);"

    if ($LASTEXITCODE -ne 0) {
        throw "vlucas/phpdotenv is not available."
    }

    & php artisan --version

    if ($LASTEXITCODE -ne 0) {
        throw "Laravel could not be initialized."
    }

    Write-Success "Environment validated."
}

# ============================================================
# READ ENVIRONMENT VARIABLES
# ============================================================

function Get-EnvValue {
    param(
        [Parameter(Mandatory)]
        [string]$Key
    )

    $previousValue = $env:USIM_ENV_KEY
    $env:USIM_ENV_KEY = $Key

    try {
        $phpCode = @'
<?php

require 'vendor/autoload.php';

Dotenv\Dotenv::createImmutable(getcwd())->safeLoad();

$key = getenv('USIM_ENV_KEY');

echo $_ENV[$key] ?? $_SERVER[$key] ?? '';
'@

        $value = $phpCode | & php

        if ($LASTEXITCODE -ne 0) {
            throw "Could not read environment variable: $Key"
        }

        return ($value -join "`n").Trim()
    }
    finally {
        if ($null -eq $previousValue) {
            Remove-Item Env:USIM_ENV_KEY -ErrorAction SilentlyContinue
        }
        else {
            $env:USIM_ENV_KEY = $previousValue
        }
    }
}

# ============================================================
# UPDATE APP_URL
# ============================================================

function Update-EnvUrl {
    param(
        [Parameter(Mandatory)]
        [int]$Port
    )

    $newUrl = "http://127.0.0.1:$Port"

    $previousValue = $env:USIM_APP_URL
    $env:USIM_APP_URL = $newUrl

    try {
        $phpCode = @'
<?php

$file = '.env';
$url = getenv('USIM_APP_URL');

$content = file_get_contents($file);

if ($content === false) {
    fwrite(STDERR, "Could not read .env\n");
    exit(1);
}

if (preg_match('/^APP_URL=.*$/m', $content)) {
    $content = preg_replace(
        '/^APP_URL=.*$/m',
        'APP_URL=' . $url,
        $content,
        1
    );
} else {
    $content = rtrim($content) . PHP_EOL . 'APP_URL=' . $url . PHP_EOL;
}

if (file_put_contents($file, $content) === false) {
    fwrite(STDERR, "Could not update APP_URL\n");
    exit(1);
}
'@

        Invoke-PHP -Code $phpCode

        $script:AppUrl = $newUrl

        Write-Success "APP_URL configured: $newUrl"
    }
    finally {
        if ($null -eq $previousValue) {
            Remove-Item Env:USIM_APP_URL -ErrorAction SilentlyContinue
        }
        else {
            $env:USIM_APP_URL = $previousValue
        }
    }
}

# ============================================================
# ROADRUNNER BINARY
# ============================================================

function Find-RoadRunnerBinary {

    $localPath = Join-Path $ProjectDir "rr.exe"
    if (Test-Path $localPath -PathType Leaf) {
        return $localPath
    }

    $cmd = Get-Command rr.exe -ErrorAction SilentlyContinue
    if ($null -ne $cmd -and $cmd.Source -notmatch 'vendor[\\/]bin[\\/]rr') {
        return $cmd.Source
    }

    return $null
}

function Ensure-RoadRunnerBinary {

    if ($null -ne (Find-RoadRunnerBinary)) {
        return
    }

    Write-Host ""
    Write-WarningMessage "RoadRunner binary (rr.exe) was not found."

    $rrCli = Join-Path $ProjectDir "vendor/bin/rr"
    if (-not (Test-Path $rrCli -PathType Leaf)) {
        throw "vendor/bin/rr not found. Run 'composer install' first."
    }

    $answer = Read-Host "Do you want to download RoadRunner now? [Y/n]"
    if ([string]::IsNullOrWhiteSpace($answer)) {
        $answer = "Y"
    }

    if ($answer -notmatch '^(y|yes)$') {
        throw "RoadRunner installation cancelled. Cannot start RoadRunner."
    }

    Write-Info "Downloading RoadRunner binary..."

    $rrDownloadArgs = @(
        "-d", "memory_limit=-1",
        "./vendor/bin/rr",
        "get-binary",
        "-n",
        "--ansi",
        "--no-config"
    )

    & php @rrDownloadArgs

    if ($LASTEXITCODE -ne 0 -or $null -eq (Find-RoadRunnerBinary)) {
        throw "RoadRunner binary download failed."
    }

    Write-Success "RoadRunner binary installed."
}

# ============================================================
# PORT MANAGEMENT
# ============================================================

function Test-PortAvailable {
    param(
        [Parameter(Mandatory)]
        [int]$Port
    )

    $listener = $null

    try {
        $listener = [System.Net.Sockets.TcpListener]::new(
            [System.Net.IPAddress]::Loopback,
            $Port
        )

        $listener.Start()
        return $true
    }
    catch {
        return $false
    }
    finally {
        if ($null -ne $listener) {
            $listener.Stop()
        }
    }
}

function Find-AvailablePort {
    param(
        [int]$StartPort = 8000,
        [int]$MaxPort = 8999
    )

    $port = $StartPort

    while ($port -le $MaxPort) {

        if (Test-PortAvailable -Port $port) {
            return $port
        }

        $port++
    }

    throw "No available port found between $StartPort and $MaxPort."
}

# ============================================================
# DATABASE RESET
# ============================================================

function Confirm-DatabaseReset {

    Write-Host ""
    Write-WarningMessage "You requested a database reset."
    Write-WarningMessage "ALL DATA in the configured database will be deleted."
    Write-Host ""

    $confirmation = Read-Host "Type YES to continue"

    if ($confirmation -cne "YES") {
        Write-WarningMessage "Database reset cancelled."
        exit 0
    }
}

function Reset-Database {

    $connection = Get-EnvValue "DB_CONNECTION"

    Write-Info "Resetting database..."

    switch ($connection) {

        "sqlite" {

            $phpCode = @'
<?php

require 'vendor/autoload.php';

Dotenv\Dotenv::createImmutable(getcwd())->safeLoad();

$database = $_ENV['DB_DATABASE']
    ?? $_SERVER['DB_DATABASE']
    ?? 'database/database.sqlite';

if ($database === ':memory:') {
    fwrite(STDERR, "Cannot reset an in-memory SQLite database.\n");
    exit(1);
}

if (!str_starts_with($database, DIRECTORY_SEPARATOR)) {
    $database = getcwd() . DIRECTORY_SEPARATOR . $database;
}

if (file_exists($database) && !unlink($database)) {
    fwrite(STDERR, "Could not remove SQLite database: {$database}\n");
    exit(1);
}

echo "SQLite database reset: {$database}\n";
'@

            Invoke-PHP -Code $phpCode
        }

        "mysql" {

            $phpCode = @'
<?php

require 'vendor/autoload.php';

Dotenv\Dotenv::createImmutable(getcwd())->safeLoad();

function envValue(string $key, string $default = ''): string
{
    return (string) (
        $_ENV[$key]
        ?? $_SERVER[$key]
        ?? getenv($key)
        ?: $default
    );
}

$database = envValue('DB_DATABASE');

if ($database === '') {
    fwrite(STDERR, "DB_DATABASE is not configured.\n");
    exit(1);
}

if (!preg_match('/^[a-zA-Z0-9_$]+$/', $database)) {
    fwrite(STDERR, "DB_DATABASE contains unsupported characters.\n");
    exit(1);
}

$host = envValue('DB_HOST', '127.0.0.1');
$port = envValue('DB_PORT', '3306');
$username = envValue('DB_USERNAME');
$password = envValue('DB_PASSWORD');

$dsn = "mysql:host={$host};port={$port};charset=utf8mb4";

try {
    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);

    $quotedDatabase = "`{$database}`";

    $pdo->exec("DROP DATABASE IF EXISTS {$quotedDatabase}");

    $pdo->exec(
        "CREATE DATABASE {$quotedDatabase} " .
        "CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
    );

    echo "MySQL database reset: {$database}\n";

} catch (Throwable $e) {
    fwrite(STDERR, "MySQL reset failed: {$e->getMessage()}\n");
    exit(1);
}
'@

            Invoke-PHP -Code $phpCode
        }

        default {
            throw "Unsupported DB_CONNECTION: $connection"
        }
    }

    Write-Success "Database reset completed."

    # Preserve the original USIM initialization sequence.

    Invoke-Artisan -Arguments @("migrate", "--force")

    Invoke-Artisan -Arguments @(
        "usim:install",
        "--no-interaction"
    )

    Invoke-Artisan -Arguments @(
        "db:seed",
        "--no-interaction"
    )

    Write-Success "Database initialization completed."
}

# ============================================================
# CLEAR LARAVEL CACHES
# ============================================================

function Clear-Caches {

    Write-Info "Clearing Laravel caches..."

    Invoke-Artisan -Arguments @("cache:clear")
    Invoke-Artisan -Arguments @("config:clear")
    Invoke-Artisan -Arguments @("route:clear")
    Invoke-Artisan -Arguments @("view:clear")

    Write-Success "Laravel caches cleared."
}

# ============================================================
# USIM DISCOVERY
# ============================================================

function Discover-Screens {

    Write-Info "Discovering UI screens and components..."

    Invoke-Artisan -Arguments @("usim:discover")

    Write-Success "USIM discovery completed."
}

# ============================================================
# QUEUE WORKER
# ============================================================

function Start-QueueWorker {

    $logDirectory = Join-Path $ProjectDir "storage/logs"

    New-Item -ItemType Directory -Force -Path $logDirectory |
        Out-Null

    $stdout = Join-Path $logDirectory "queue-worker.log"
    $stderr = Join-Path $logDirectory "queue-worker-error.log"

    # Start PHP queue worker as an independent process.

    $phpPath = (Get-Command php).Source

    Write-Info "Starting Laravel queue worker..."

    $script:QueueProcess = Start-Process `
        -FilePath $phpPath `
        -ArgumentList @(
            "artisan",
            "queue:work",
            "--queue=default,emails",
            "--tries=3",
            "--timeout=90",
            "--sleep=3"
        ) `
        -WorkingDirectory $ProjectDir `
        -RedirectStandardOutput $stdout `
        -RedirectStandardError $stderr `
        -NoNewWindow `
        -PassThru

    Start-Sleep -Seconds 1

    $script:QueueProcess.Refresh()

    if ($script:QueueProcess.HasExited) {
        throw "Queue worker failed to start. Check storage/logs/queue-worker-error.log"
    }

    Write-Success "Queue worker started (PID: $($script:QueueProcess.Id))."
    Write-Info "Queue log: $stdout"
    Write-Info "Queue errors: $stderr"
}

# ============================================================
# STOP QUEUE WORKER
# ============================================================

function Stop-QueueWorker {

    if ($null -eq $script:QueueProcess) {
        return
    }

    $script:QueueProcess.Refresh()

    if ($script:QueueProcess.HasExited) {
        return
    }

    Write-Info "Stopping queue worker (PID: $($script:QueueProcess.Id))..."

    # Allow a short grace period before terminating the process.
    Start-Sleep -Seconds 5

    $script:QueueProcess.Refresh()

    if (-not $script:QueueProcess.HasExited) {

        Write-WarningMessage "Stopping queue worker process."

        Stop-Process `
            -Id $script:QueueProcess.Id `
            -Force `
            -ErrorAction SilentlyContinue

        try {
            $script:QueueProcess.WaitForExit(5000) | Out-Null
        }
        catch {
            # Process may already have exited.
        }
    }

    Write-Success "Queue worker stopped."
}

# ============================================================
# REVERB WEBSOCKET SERVER (BROADCASTING)
# ============================================================

function Test-EnvTruthy {
    param(
        [string]$Value
    )

    if ([string]::IsNullOrWhiteSpace($Value)) {
        return $false
    }

    return ($Value.Trim().ToLowerInvariant() -in @("true", "1", "yes", "on"))
}

function Start-ReverbServer {

    $broadcastingEnabled = Get-EnvValue "USIM_BROADCASTING_ENABLED"
    if (-not (Test-EnvTruthy $broadcastingEnabled)) {
        return
    }

    $broadcastConnection = (Get-EnvValue "BROADCAST_CONNECTION").Trim().ToLowerInvariant()
    if ($broadcastConnection -ne "reverb") {
        return
    }

    & php artisan reverb:start --help *> $null
    if ($LASTEXITCODE -ne 0) {
        Write-WarningMessage "USIM_BROADCASTING_ENABLED is true, but 'reverb:start' is unavailable. Install laravel/reverb to enable local WebSockets."
        return
    }

    $reverbHost = Get-EnvValue "REVERB_SERVER_HOST"
    if ([string]::IsNullOrWhiteSpace($reverbHost)) {
        $reverbHost = Get-EnvValue "REVERB_HOST"
    }
    if ([string]::IsNullOrWhiteSpace($reverbHost) -or $reverbHost.Trim().ToLowerInvariant() -eq "localhost") {
        $reverbHost = "127.0.0.1"
    }
    else {
        $reverbHost = $reverbHost.Trim()
    }

    $reverbPortText = Get-EnvValue "REVERB_SERVER_PORT"
    if ([string]::IsNullOrWhiteSpace($reverbPortText)) {
        $reverbPortText = Get-EnvValue "REVERB_PORT"
    }
    $reverbPort = 8080
    if (-not [string]::IsNullOrWhiteSpace($reverbPortText)) {
        $parsedPort = 0
        if ([int]::TryParse($reverbPortText.Trim(), [ref]$parsedPort) -and $parsedPort -gt 0) {
            $reverbPort = $parsedPort
        }
    }

    if (-not (Test-PortAvailable -Port $reverbPort)) {
        Write-WarningMessage "Reverb port $reverbPort is already in use. Skipping Reverb startup."
        return
    }

    $logDirectory = Join-Path $ProjectDir "storage/logs"

    New-Item -ItemType Directory -Force -Path $logDirectory |
        Out-Null

    $stdout = Join-Path $logDirectory "reverb.log"
    $stderr = Join-Path $logDirectory "reverb-error.log"

    $phpPath = (Get-Command php).Source

    $reverbArgs = @(
        "artisan",
        "reverb:start",
        "--host=$reverbHost",
        "--port=$reverbPort"
    )

    if (Test-EnvTruthy (Get-EnvValue "APP_DEBUG")) {
        $reverbArgs += "--debug"
    }

    Write-Info "Starting Laravel Reverb server on ${reverbHost}:${reverbPort}..."

    $script:ReverbProcess = Start-Process `
        -FilePath $phpPath `
        -ArgumentList $reverbArgs `
        -WorkingDirectory $ProjectDir `
        -RedirectStandardOutput $stdout `
        -RedirectStandardError $stderr `
        -NoNewWindow `
        -PassThru

    Start-Sleep -Seconds 1

    $script:ReverbProcess.Refresh()

    if ($script:ReverbProcess.HasExited) {
        throw "Reverb server failed to start. Check storage/logs/reverb-error.log"
    }

    Write-Success "Reverb server started (PID: $($script:ReverbProcess.Id)) on ${reverbHost}:${reverbPort}."
    Write-Info "Reverb log: $stdout"
    Write-Info "Reverb errors: $stderr"
}

function Stop-ReverbServer {

    if ($null -eq $script:ReverbProcess) {
        return
    }

    $script:ReverbProcess.Refresh()

    if ($script:ReverbProcess.HasExited) {
        return
    }

    Write-Info "Stopping Reverb server (PID: $($script:ReverbProcess.Id))..."

    Stop-Process `
        -Id $script:ReverbProcess.Id `
        -Force `
        -ErrorAction SilentlyContinue

    try {
        $script:ReverbProcess.WaitForExit(5000) | Out-Null
    }
    catch {
        # Process may already have exited.
    }

    Write-Success "Reverb server stopped."
}

# ============================================================
# OPEN BROWSER
# ============================================================

function Open-Browser {
    param(
        [Parameter(Mandatory)]
        [string]$Url
    )

    try {
        Start-Process $Url | Out-Null
    }
    catch {
        Write-WarningMessage "Could not open browser automatically."
        Write-Info "Open this URL manually: $Url"
    }
}

function Start-BrowserWaiter {
    param(
        [Parameter(Mandatory)]
        [int]$Port,

        [Parameter(Mandatory)]
        [string]$Url
    )

    $parentPid = $PID

    $script:BrowserWaiterJob = Start-Job -ArgumentList $Port, $Url, $parentPid -ScriptBlock {
        param([int]$TargetPort, [string]$TargetUrl, [int]$OwnerPid)

        while ($null -ne (Get-Process -Id $OwnerPid -ErrorAction SilentlyContinue)) {
            $client = $null
            try {
                $client = [System.Net.Sockets.TcpClient]::new()
                $async = $client.BeginConnect("127.0.0.1", $TargetPort, $null, $null)
                if ($async.AsyncWaitHandle.WaitOne(250, $false) -and $client.Connected) {
                    $client.EndConnect($async)
                    $client.Close()
                    Start-Sleep -Milliseconds 300
                    Start-Process $TargetUrl | Out-Null
                    return
                }
            }
            catch {
                # Server is not listening yet.
            }
            finally {
                if ($null -ne $client) {
                    $client.Dispose()
                }
            }

            Start-Sleep -Milliseconds 500
        }
    }
}

function Stop-BrowserWaiter {

    if ($null -eq $script:BrowserWaiterJob) {
        return
    }

    try {
        if ($script:BrowserWaiterJob.State -eq "Running") {
            Stop-Job -Job $script:BrowserWaiterJob -ErrorAction SilentlyContinue
        }
        Remove-Job -Job $script:BrowserWaiterJob -Force -ErrorAction SilentlyContinue
    }
    catch {
        # Ignore cleanup errors.
    }

    $script:BrowserWaiterJob = $null
}

# ============================================================
# ROADRUNNER + OCTANE SERVER (NATIVE WINDOWS)
# ============================================================

function Start-RoadRunnerServer {
    param(
        [Parameter(Mandatory)]
        [int]$Port
    )

    $rrBinary = Find-RoadRunnerBinary
    if ($null -eq $rrBinary) {
        throw "RoadRunner binary (rr.exe) was not found."
    }

    $phpBinary = (Get-Command php).Source

    $workerCommand = Get-EnvValue "OCTANE_ROADRUNNER_COMMAND"
    if ([string]::IsNullOrWhiteSpace($workerCommand)) {
        $workerCommand = "vendor/bin/roadrunner-worker"
    }

    if ([System.IO.Path]::IsPathRooted($workerCommand)) {
        $workerPath = $workerCommand
    }
    else {
        $workerPath = Join-Path $ProjectDir $workerCommand
    }

    if (-not (Test-Path $workerPath -PathType Leaf)) {
        throw "Octane RoadRunner worker not found: $workerPath. Run 'composer install' first."
    }

    $rrConfig = Join-Path $ProjectDir ".rr.yaml"
    if (-not (Test-Path $rrConfig -PathType Leaf)) {
        New-Item -ItemType File -Path $rrConfig -Force | Out-Null
    }

    $appEnv = Get-EnvValue "APP_ENV"
    if ([string]::IsNullOrWhiteSpace($appEnv)) {
        $appEnv = "local"
    }

    $workers = Get-EnvValue "OCTANE_WORKERS"
    if ([string]::IsNullOrWhiteSpace($workers) -or $workers -eq "auto") {
        $workers = "0"
    }

    $httpMiddleware = Get-EnvValue "OCTANE_ROADRUNNER_HTTP_MIDDLEWARE"
    if ([string]::IsNullOrWhiteSpace($httpMiddleware)) {
        $httpMiddleware = "static"
    }

    $rpcStartPort = [Math]::Max(6001, $Port - 1999)
    $rpcPort = Find-AvailablePort -StartPort $rpcStartPort -MaxPort 6999

    $phpFwd = $phpBinary -replace '\\', '/'
    $workerFwd = $workerPath -replace '\\', '/'
    $publicFwd = (Join-Path $ProjectDir "public") -replace '\\', '/'

    $rrArgs = @(
        "-c", $rrConfig,
        "-o", "version=3",
        "-o", "http.address=127.0.0.1:$Port",
        "-o", "server.command=$phpFwd,$workerFwd",
        "-o", "server.relay=pipes",
        "-o", "http.pool.num_workers=$workers",
        "-o", "http.pool.max_jobs=500",
        "-o", "rpc.listen=tcp://127.0.0.1:$rpcPort",
        "-o", "http.pool.supervisor.exec_ttl=30s",
        "-o", "http.static.dir=$publicFwd",
        "-o", "http.middleware=$httpMiddleware",
        "-o", "logs.mode=development",
        "-o", "logs.level=info",
        "-o", "logs.output=stdout",
        "serve"
    )

    $previousAppEnv = $env:APP_ENV
    $previousBasePath = $env:APP_BASE_PATH
    $previousOctane = $env:LARAVEL_OCTANE
    $previousErrorAction = $ErrorActionPreference

    $env:APP_ENV = $appEnv
    $env:APP_BASE_PATH = $ProjectDir
    $env:LARAVEL_OCTANE = "1"
    $ErrorActionPreference = "Continue"

    try {
        & $rrBinary @rrArgs
        $exitCode = $LASTEXITCODE
    }
    finally {
        $ErrorActionPreference = $previousErrorAction

        if ($null -eq $previousAppEnv) {
            Remove-Item Env:APP_ENV -ErrorAction SilentlyContinue
        }
        else {
            $env:APP_ENV = $previousAppEnv
        }

        if ($null -eq $previousBasePath) {
            Remove-Item Env:APP_BASE_PATH -ErrorAction SilentlyContinue
        }
        else {
            $env:APP_BASE_PATH = $previousBasePath
        }

        if ($null -eq $previousOctane) {
            Remove-Item Env:LARAVEL_OCTANE -ErrorAction SilentlyContinue
        }
        else {
            $env:LARAVEL_OCTANE = $previousOctane
        }
    }

    if ($exitCode -ne 0) {
        throw "RoadRunner exited with code $exitCode."
    }
}

# ============================================================
# MAIN
# ============================================================

function Start-USIM {

    Write-Host ""
    Write-Host "==========================================" -ForegroundColor Cyan
    Write-Host "          USIM DEVELOPMENT" -ForegroundColor Cyan
    Write-Host "==========================================" -ForegroundColor Cyan
    Write-Host ""

    Test-Environment
    Ensure-RoadRunnerBinary

    if ($Reset) {
        Confirm-DatabaseReset
        Reset-Database
    }

    $script:ServerPort = Find-AvailablePort

    Update-EnvUrl -Port $script:ServerPort

    Write-Host ""
    Write-Info "Development server will use port: $script:ServerPort"

    Clear-Caches
    Discover-Screens

    Start-QueueWorker
    Start-ReverbServer

    $url = "http://127.0.0.1:$script:ServerPort"

    Write-Host ""
    Write-Info "Starting RoadRunner with Laravel Octane worker..."
    Write-Info "Address: $url"
    if ($null -ne $script:ReverbProcess) {
        Write-Info "Press Ctrl+C to stop the server, queue worker, and Reverb."
    }
    else {
        Write-Info "Press Ctrl+C to stop the server and queue worker."
    }
    Write-Host ""

    if ($OpenBrowser) {
        Start-BrowserWaiter -Port $script:ServerPort -Url $url
    }

    # Run RoadRunner directly with Laravel Octane's worker in the foreground.
    # On native Windows, PHP lacks the pcntl and posix extensions required by
    # `php artisan octane:start`, while rr.exe + roadrunner-worker run natively.
    Start-RoadRunnerServer -Port $script:ServerPort
}

# ============================================================
# EXECUTION AND CLEANUP
# ============================================================

try {
    Start-USIM
}
catch {
    Write-ErrorMessage $_.Exception.Message
    exit 1
}
finally {
    Stop-BrowserWaiter
    Stop-ReverbServer
    Stop-QueueWorker
}
