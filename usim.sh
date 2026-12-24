#!/usr/bin/env bash

set -Eeuo pipefail

# ============================================================
# USIM - Development environment launcher
# Debian / Linux / WSL
# ============================================================

# Always work from the project directory, regardless of where
# the script is invoked from.
SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
cd "$SCRIPT_DIR"

QUEUE_PID=""
REVERB_PID=""
BROWSER_WAITER_PID=""
SERVER_PORT=""
APP_URL=""
RESET_DATABASE=false
OPEN_BROWSER=false

# ------------------------------------------------------------
# Colors
# ------------------------------------------------------------

if [[ -t 1 ]]; then
    RED='\033[0;31m'
    GREEN='\033[0;32m'
    YELLOW='\033[0;33m'
    BLUE='\033[0;34m'
    NC='\033[0m'
else
    RED=''
    GREEN=''
    YELLOW=''
    BLUE=''
    NC=''
fi

info()    { echo -e "${BLUE}ℹ ${1}${NC}"; }
success() { echo -e "${GREEN}✓ ${1}${NC}"; }
warning() { echo -e "${YELLOW}⚠ ${1}${NC}"; }
error()   { echo -e "${RED}✗ ${1}${NC}" >&2; }

# ------------------------------------------------------------
# Arguments
# ------------------------------------------------------------

show_help() {
    cat <<EOF
USIM Development Launcher

Usage:
    ./usim.sh [options]

Options:
    -r, --reset           Reset the database, migrate and seed
    -o, --open-browser    Open the default browser automatically when the server is ready
    -h, --help            Show this help

Examples:
    ./usim.sh
    ./usim.sh --open-browser
    ./usim.sh --reset
EOF
}

parse_arguments() {
    while [[ $# -gt 0 ]]; do
        case "$1" in
            -r|--reset)
                RESET_DATABASE=true
                ;;
            -o|--open-browser)
                OPEN_BROWSER=true
                ;;
            -h|--help)
                show_help
                exit 0
                ;;
            *)
                error "Unknown argument: $1"
                show_help
                exit 1
                ;;
        esac
        shift
    done
}

# ------------------------------------------------------------
# Environment validation
# ------------------------------------------------------------

check_environment() {
    local required_files=(
        ".env"
        "artisan"
        "vendor/autoload.php"
    )

    for file in "${required_files[@]}"; do
        if [[ ! -f "$file" ]]; then
            error "Required file not found: $file"
            exit 1
        fi
    done

    local required_commands=(
        php
        ss
    )

    for cmd in "${required_commands[@]}"; do
        if ! command -v "$cmd" >/dev/null 2>&1; then
            error "Required command not found: $cmd"
            exit 1
        fi
    done

    if ! php -r "require 'vendor/autoload.php'; exit(class_exists('Dotenv\\Dotenv') ? 0 : 1);" 2>/dev/null; then
        error "vlucas/phpdotenv is not available."
        exit 1
    fi

    if ! php artisan --version >/dev/null 2>&1; then
        error "Laravel could not be initialized."
        exit 1
    fi

    success "Environment validated."
}

# ------------------------------------------------------------
# Read .env using Laravel's dotenv dependency
# ------------------------------------------------------------

get_env_value() {
    local key="$1"

    php -r '
        require "vendor/autoload.php";

        Dotenv\Dotenv::createImmutable(getcwd())->safeLoad();

        $key = $argv[1];

        $value = $_ENV[$key]
            ?? $_SERVER[$key]
            ?? getenv($key)
            ?: "";

        echo $value;
    ' "$key"
}

# ------------------------------------------------------------
# Update APP_URL
# ------------------------------------------------------------


update_env_url() {
    local port="$1"
    local new_url="http://127.0.0.1:${port}"

    APP_URL="$new_url" php <<'PHP'
<?php

$file = '.env';
$url = getenv('APP_URL');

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
    fwrite(STDERR, "Could not update APP_URL in .env\n");
    exit(1);
}
PHP

    APP_URL="$new_url"
    success "APP_URL configured: $APP_URL"
}

# ------------------------------------------------------------
# RoadRunner binary
# ------------------------------------------------------------

find_roadrunner_binary() {
    if [[ -f "./rr" ]]; then
        [[ -x "./rr" ]] || chmod +x "./rr"
        echo "./rr"
        return 0
    fi

    local path_rr=""
    path_rr="$(command -v rr 2>/dev/null || true)"
    if [[ -n "$path_rr" && "$path_rr" != *"vendor/bin/rr"* ]]; then
        echo "$path_rr"
        return 0
    fi

    return 1
}

ensure_roadrunner_binary() {
    if find_roadrunner_binary >/dev/null 2>&1; then
        return 0
    fi

    echo
    warning "RoadRunner binary (./rr) was not found."

    if [[ ! -f "vendor/bin/rr" ]]; then
        error "vendor/bin/rr not found. Run 'composer install' first."
        exit 1
    fi

    local answer=""
    read -r -p "Do you want to download RoadRunner now? [Y/n]: " answer
    answer="${answer:-Y}"

    case "$answer" in
        [Yy]|[Yy][Ee][Ss])
            info "Downloading RoadRunner binary..."

            local args=("get-binary" "-n" "--ansi")
            if [[ -f ".rr.yaml" ]]; then
                args+=("--no-config")
            fi

            php ./vendor/bin/rr "${args[@]}"

            if [[ ! -f "./rr" ]]; then
                error "RoadRunner binary download did not produce ./rr."
                exit 1
            fi

            chmod +x ./rr
            success "RoadRunner binary installed."
            ;;
        *)
            warning "RoadRunner installation cancelled. Cannot start Octane."
            exit 1
            ;;
    esac
}

# ------------------------------------------------------------
# Port management
# ------------------------------------------------------------

port_is_available() {
    [[ -z "$(ss -H -ltn "sport = :$1" 2>/dev/null)" ]]
}

port_is_listening() {
    [[ -n "$(ss -H -ltn "sport = :$1" 2>/dev/null)" ]]
}

find_available_port() {
    local port=8000
    local max_port=8999

    while (( port <= max_port )); do
        if port_is_available "$port"; then
            echo "$port"
            return 0
        fi

        ((port += 1))
    done

    error "No available port found between 8000 and 8999."
    return 1
}

# ------------------------------------------------------------
# Database reset
# ------------------------------------------------------------

confirm_database_reset() {
    echo
    warning "You requested a database reset."
    warning "ALL DATA in the configured database will be deleted."
    echo

    read -r -p "Are you sure? Type YES to continue: " confirmation

    if [[ "$confirmation" != "YES" ]]; then
        warning "Database reset cancelled."
        exit 0
    fi
}

reset_database() {
    local db_connection
    db_connection="$(get_env_value DB_CONNECTION)"

    info "Resetting database..."

    case "$db_connection" in

        sqlite)
            php <<'PHP'
<?php

require 'vendor/autoload.php';

Dotenv\Dotenv::createImmutable(getcwd())->safeLoad();

$database = $_ENV['DB_DATABASE']
    ?? $_SERVER['DB_DATABASE']
    ?? 'database/database.sqlite';

if ($database === ':memory:') {
    fwrite(STDERR, "Cannot reset an in-memory SQLite database this way.\n");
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
PHP
            ;;

        mysql)
            php <<'PHP'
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

// Restrict the identifier to avoid SQL injection.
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
PHP
            ;;

        *)
            error "Unsupported DB_CONNECTION: ${db_connection:-not configured}"
            exit 1
            ;;
    esac

    success "Database reset completed."

    # Preserve the original USIM initialization sequence.
    # Review this order if usim:install changes its migration behavior.
    info "Running migrations..."
    php artisan migrate --force

    info "Installing USIM..."
    php artisan usim:install --no-interaction

    info "Running seeders..."
    php artisan db:seed --no-interaction

    success "Database initialization completed."
}

# ------------------------------------------------------------
# Clear Laravel caches
# ------------------------------------------------------------

clear_caches() {
    info "Clearing Laravel caches..."

    php artisan cache:clear
    php artisan config:clear
    php artisan route:clear
    php artisan view:clear

    success "Laravel caches cleared."
}

# ------------------------------------------------------------
# Discover USIM screens and components
# ------------------------------------------------------------

discover_screens() {
    info "Discovering UI screens and components..."

    php artisan usim:discover

    success "USIM discovery completed."
}

# ------------------------------------------------------------
# Queue worker
# ------------------------------------------------------------

start_queue_worker() {
    mkdir -p storage/logs

    info "Starting Laravel queue worker..."

    php artisan queue:work \
        --queue=default,emails \
        --tries=3 \
        --timeout=90 \
        --sleep=3 \
        > storage/logs/queue-worker.log 2>&1 &

    QUEUE_PID=$!

    sleep 1

    if ! kill -0 "$QUEUE_PID" 2>/dev/null; then
        error "Queue worker failed to start."
        cat storage/logs/queue-worker.log
        exit 1
    fi

    success "Queue worker started (PID: $QUEUE_PID)."
    info "Queue log: storage/logs/queue-worker.log"
}

# ------------------------------------------------------------
# Reverb WebSocket server (Broadcasting)
# ------------------------------------------------------------

is_env_truthy() {
    local value
    value="$(printf '%s' "${1:-}" | tr '[:upper:]' '[:lower:]')"
    [[ "$value" == "true" || "$value" == "1" || "$value" == "yes" || "$value" == "on" ]]
}

start_reverb_server() {
    local broadcasting_enabled
    broadcasting_enabled="$(get_env_value USIM_BROADCASTING_ENABLED)"

    if ! is_env_truthy "$broadcasting_enabled"; then
        return 0
    fi

    local broadcast_connection
    broadcast_connection="$(printf '%s' "$(get_env_value BROADCAST_CONNECTION)" | tr '[:upper:]' '[:lower:]')"

    if [[ "$broadcast_connection" != "reverb" ]]; then
        return 0
    fi

    if ! php artisan reverb:start --help >/dev/null 2>&1; then
        warning "USIM_BROADCASTING_ENABLED is true, but 'reverb:start' is unavailable. Install laravel/reverb to enable local WebSockets."
        return 0
    fi

    local reverb_host
    reverb_host="$(get_env_value REVERB_SERVER_HOST)"
    if [[ -z "$reverb_host" ]]; then
        reverb_host="$(get_env_value REVERB_HOST)"
    fi
    reverb_host="${reverb_host:-127.0.0.1}"
    if [[ "$(printf '%s' "$reverb_host" | tr '[:upper:]' '[:lower:]')" == "localhost" ]]; then
        reverb_host="127.0.0.1"
    fi

    local reverb_port
    reverb_port="$(get_env_value REVERB_SERVER_PORT)"
    if [[ -z "$reverb_port" ]]; then
        reverb_port="$(get_env_value REVERB_PORT)"
    fi
    reverb_port="${reverb_port:-8080}"

    if ! port_is_available "$reverb_port"; then
        warning "Reverb port ${reverb_port} is already in use. Skipping Reverb startup."
        return 0
    fi

    mkdir -p storage/logs

    local app_debug
    app_debug="$(get_env_value APP_DEBUG)"

    local reverb_args=(
        "artisan"
        "reverb:start"
        "--host=${reverb_host}"
        "--port=${reverb_port}"
    )

    if is_env_truthy "$app_debug"; then
        reverb_args+=("--debug")
    fi

    info "Starting Laravel Reverb server on ${reverb_host}:${reverb_port}..."

    php "${reverb_args[@]}" > storage/logs/reverb.log 2>&1 &

    REVERB_PID=$!

    sleep 1

    if ! kill -0 "$REVERB_PID" 2>/dev/null; then
        error "Reverb server failed to start."
        cat storage/logs/reverb.log
        exit 1
    fi

    success "Reverb server started (PID: $REVERB_PID) on ${reverb_host}:${reverb_port}."
    info "Reverb log: storage/logs/reverb.log"
}

# ------------------------------------------------------------
# Browser
# ------------------------------------------------------------

open_browser() {
    local url="$1"

    if [[ -n "${BROWSER:-}" ]]; then
        "$BROWSER" "$url" >/dev/null 2>&1 &
    elif grep -q Microsoft /proc/version 2>/dev/null \
        || [[ -n "${WSL_DISTRO_NAME:-}" ]]; then
        cmd.exe /c start "" "$url" >/dev/null 2>&1 &
    elif command -v xdg-open >/dev/null 2>&1; then
        xdg-open "$url" >/dev/null 2>&1 &
    else
        info "Open this URL in your browser: $url"
    fi
}

wait_and_open_browser() {
    local port="$1"
    local url="$2"
    local parent_pid="$$"

    (
        set +e
        while kill -0 "$parent_pid" 2>/dev/null; do
            if port_is_listening "$port"; then
                sleep 0.3
                open_browser "$url"
                exit 0
            fi
            sleep 0.5
        done
    ) &

    BROWSER_WAITER_PID=$!
}

# ------------------------------------------------------------
# Cleanup
# ------------------------------------------------------------

cleanup() {
    local exit_code=$?

    trap - EXIT INT TERM

    if [[ -n "$BROWSER_WAITER_PID" ]] && kill -0 "$BROWSER_WAITER_PID" 2>/dev/null; then
        kill "$BROWSER_WAITER_PID" 2>/dev/null || true
        wait "$BROWSER_WAITER_PID" 2>/dev/null || true
    fi

    if [[ -n "$REVERB_PID" ]] && kill -0 "$REVERB_PID" 2>/dev/null; then
        echo
        info "Stopping Reverb server (PID: $REVERB_PID)..."

        kill -TERM "$REVERB_PID" 2>/dev/null || true

        for _ in {1..5}; do
            if ! kill -0 "$REVERB_PID" 2>/dev/null; then
                break
            fi
            sleep 1
        done

        if kill -0 "$REVERB_PID" 2>/dev/null; then
            warning "Reverb server did not stop in time. Sending SIGKILL."
            kill -KILL "$REVERB_PID" 2>/dev/null || true
        fi

        wait "$REVERB_PID" 2>/dev/null || true
        success "Reverb server stopped."
    fi

    if [[ -n "$QUEUE_PID" ]] && kill -0 "$QUEUE_PID" 2>/dev/null; then
        echo
        info "Stopping queue worker (PID: $QUEUE_PID)..."

        kill -TERM "$QUEUE_PID" 2>/dev/null || true

        # Give Laravel time to finish its current job.
        for _ in {1..5}; do
            if ! kill -0 "$QUEUE_PID" 2>/dev/null; then
                break
            fi
            sleep 1
        done

        # Force termination only if it did not stop gracefully.
        if kill -0 "$QUEUE_PID" 2>/dev/null; then
            warning "Queue worker did not stop in time. Sending SIGKILL."
            kill -KILL "$QUEUE_PID" 2>/dev/null || true
        fi

        wait "$QUEUE_PID" 2>/dev/null || true
        success "Queue worker stopped."
    fi

    exit "$exit_code"
}

# ------------------------------------------------------------
# Main
# ------------------------------------------------------------

main() {
    parse_arguments "$@"

    if command -v clear >/dev/null 2>&1; then
        clear || true
    fi

    echo
    echo "=========================================="
    echo "          USIM DEVELOPMENT"
    echo "=========================================="
    echo

    check_environment
    ensure_roadrunner_binary

    if [[ "$RESET_DATABASE" == true ]]; then
        confirm_database_reset
        reset_database
    fi

    SERVER_PORT="$(find_available_port)"
    update_env_url "$SERVER_PORT"

    echo
    info "Development server will use port: $SERVER_PORT"

    clear_caches
    discover_screens

    # Register cleanup before starting background processes.
    trap cleanup EXIT
    trap 'exit 130' INT
    trap 'exit 143' TERM

    start_queue_worker
    start_reverb_server

    echo
    info "Starting Laravel Octane with RoadRunner..."
    info "Address: http://127.0.0.1:${SERVER_PORT}"
    if [[ -n "$REVERB_PID" ]]; then
        info "Press Ctrl+C to stop the server, queue worker, and Reverb."
    else
        info "Press Ctrl+C to stop the server and queue worker."
    fi
    echo

    if [[ "$OPEN_BROWSER" == true ]]; then
        wait_and_open_browser "$SERVER_PORT" "http://127.0.0.1:${SERVER_PORT}"
    fi

    php artisan octane:start \
        --server=roadrunner \
        --host=127.0.0.1 \
        --watch \
        --port="$SERVER_PORT"
}

main "$@"
