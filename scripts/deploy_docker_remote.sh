#!/usr/bin/env bash
set -euo pipefail

# =============================================================================
# Remote Production Deploy Script (runs ON the Debian 13 VPS)
# Manages Docker Compose stack: Octane/RoadRunner + Worker + Scheduler + MariaDB + Redis
# =============================================================================

RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
CYAN='\033[0;36m'
NC='\033[0m'

info()    { echo -e "${CYAN}[INFO] ${1}${NC}"; }
warn()    { echo -e "${YELLOW}[WARN] ${1}${NC}"; }
success() { echo -e "${GREEN}[OK]   ${1}${NC}"; }
error()   { echo -e "${RED}[ERR]  ${1}${NC}" >&2; }

COMPOSE_FILE="compose.prod.yaml"
BRANCH="main"
REMOTE="origin"
RUN_SEEDERS=false
SEEDER_CLASS="DatabaseSeeder"
PULL_IMAGE=false
NO_CACHE=false
SKIP_GIT=false
PRUNE_IMAGES=true

show_help() {
    cat <<'EOF'
Usage: scripts/deploy_docker_remote.sh [options]

Options:
  -b <branch>         Git branch to deploy (default: main)
  -d                  Run DatabaseSeeder after migrations
  -c <seeder_class>   Run a specific seeder class (implies -d)
  --pull              Pull prebuilt image instead of building locally on the VPS
  --no-cache          Build Docker image without layer cache
  --skip-git          Skip git fetch/reset (useful when deploying from a pre-synced directory)
  --no-prune          Do not prune dangling Docker images after deploy
  -h, --help          Show this help
EOF
}

while [[ $# -gt 0 ]]; do
    case "$1" in
        -b)
            BRANCH="${2:?Missing branch name for -b}"
            shift 2
            ;;
        -d)
            RUN_SEEDERS=true
            shift
            ;;
        -c)
            RUN_SEEDERS=true
            SEEDER_CLASS="${2:?Missing seeder class for -c}"
            shift 2
            ;;
        --pull)
            PULL_IMAGE=true
            shift
            ;;
        --no-cache)
            NO_CACHE=true
            shift
            ;;
        --skip-git)
            SKIP_GIT=true
            shift
            ;;
        --no-prune)
            PRUNE_IMAGES=false
            shift
            ;;
        -h|--help)
            show_help
            exit 0
            ;;
        *)
            error "Unknown option: $1"
            show_help
            exit 1
            ;;
    esac
done

SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
APP_DIR="$(cd -- "$SCRIPT_DIR/.." && pwd)"
cd "$APP_DIR"

if ! command -v docker >/dev/null 2>&1; then
    error "Docker is not installed on this server."
    exit 1
fi

if ! docker compose version >/dev/null 2>&1; then
    error "Docker Compose plugin (docker compose) is not installed."
    exit 1
fi

if [[ ! -f ".env" ]]; then
    error "Missing .env file in $APP_DIR. Create it from .env.production.example first."
    exit 1
fi

# Validate key production settings in .env
get_env() {
    local key="$1"
    grep -E "^${key}=" .env | tail -n 1 | cut -d '=' -f2- | tr -d '"' | tr -d "'" || true
}

ENV_APP_ENV="$(get_env APP_ENV)"
ENV_APP_KEY="$(get_env APP_KEY)"
ENV_DB_CONN="$(get_env DB_CONNECTION)"
ENV_APP_PORT="$(get_env APP_PORT)"
ENV_APP_PORT="${ENV_APP_PORT:-8000}"
ENV_USIM_BROADCASTING="$(printf '%s' "$(get_env USIM_BROADCASTING_ENABLED)" | tr '[:upper:]' '[:lower:]')"
ENV_REVERB_HOST_PORT="$(get_env REVERB_HOST_PORT)"
ENV_REVERB_HOST_PORT="${ENV_REVERB_HOST_PORT:-8080}"

if [[ "$ENV_APP_ENV" != "production" ]]; then
    warn "APP_ENV is '${ENV_APP_ENV:-unset}' (expected 'production')."
fi

if [[ -z "$ENV_APP_KEY" ]]; then
    error "APP_KEY is empty in .env. Generate one before deploying."
    exit 1
fi

if [[ "$ENV_DB_CONN" != "mariadb" && "$ENV_DB_CONN" != "mysql" ]]; then
    error "DB_CONNECTION is '${ENV_DB_CONN:-unset}'. Production requires 'mariadb' or 'mysql'."
    exit 1
fi

if [[ "$SKIP_GIT" == false ]]; then
    info "Updating repository from ${REMOTE}/${BRANCH}..."
    git fetch "$REMOTE" --prune
    git checkout "$BRANCH"
    git reset --hard "${REMOTE}/${BRANCH}"
fi

info "Ensuring MariaDB and Redis are up and healthy..."
docker compose -f "$COMPOSE_FILE" up -d mariadb redis

# Wait for MariaDB & Redis healthchecks
for svc in mariadb redis; do
    info "Waiting for ${svc} to become healthy..."
    for _ in $(seq 1 30); do
        cid="$(docker compose -f "$COMPOSE_FILE" ps -q "$svc")"
        status="$(docker inspect -f '{{if .State.Health}}{{.State.Health.Status}}{{else}}{{.State.Status}}{{end}}' "$cid" 2>/dev/null || echo "starting")"
        if [[ "$status" == "healthy" ]]; then
            success "${svc} is healthy."
            break
        fi
        sleep 2
    done
    if [[ "${status:-}" != "healthy" ]]; then
        error "Service '${svc}' did not become healthy in time (status: ${status:-unknown})."
        docker compose -f "$COMPOSE_FILE" logs --tail=40 "$svc"
        exit 1
    fi
done

if [[ "$PULL_IMAGE" == true ]]; then
    info "Pulling prebuilt application image..."
    docker compose -f "$COMPOSE_FILE" pull app
else
    info "Building production Docker image..."
    build_args=(compose -f "$COMPOSE_FILE" build)
    if [[ "$NO_CACHE" == true ]]; then
        build_args+=(--no-cache)
    fi
    build_args+=(app)
    docker "${build_args[@]}"
fi

run_artisan() {
    docker compose -f "$COMPOSE_FILE" run --rm --no-deps \
        -e SKIP_OPTIMIZE_ON_BOOT=true \
        app php artisan "$@"
}

info "Running database migrations..."
run_artisan migrate --force --no-interaction

info "Syncing USIM screen permissions..."
run_artisan usim:discover --force --no-interaction

info "Syncing USIM roles, units, users, devices, and languages..."
run_artisan usim:sync --no-interaction

if [[ "$RUN_SEEDERS" == true ]]; then
    info "Running seeder: ${SEEDER_CLASS}..."
    run_artisan db:seed --class="$SEEDER_CLASS" --force --no-interaction
fi

if [[ "$ENV_USIM_BROADCASTING" == "true" || "$ENV_USIM_BROADCASTING" == "1" ]]; then
    info "Starting updated app, worker, scheduler, and reverb containers..."
    docker compose -f "$COMPOSE_FILE" --profile broadcasting up -d --remove-orphans --force-recreate app worker scheduler reverb
    info "Reverb WebSockets listening on 127.0.0.1:${ENV_REVERB_HOST_PORT} (proxy via Host Nginx location /app)."
else
    info "Starting updated app, worker, and scheduler containers..."
    docker compose -f "$COMPOSE_FILE" up -d --remove-orphans --force-recreate app worker scheduler
fi

info "Waiting for application healthcheck on http://127.0.0.1:${ENV_APP_PORT}/up ..."
HEALTHY=false
for _ in $(seq 1 30); do
    if curl -fsS "http://127.0.0.1:${ENV_APP_PORT}/up" >/dev/null 2>&1; then
        HEALTHY=true
        break
    fi
    sleep 2
done

if [[ "$HEALTHY" != true ]]; then
    error "Application failed healthcheck on port ${ENV_APP_PORT}!"
    docker compose -f "$COMPOSE_FILE" logs --tail=60 app
    exit 1
fi

success "Application healthcheck passed."

info "Sending graceful restart signal to queue workers..."
docker compose -f "$COMPOSE_FILE" exec -T app php artisan queue:restart --no-interaction || true

if [[ "$PRUNE_IMAGES" == true ]]; then
    info "Pruning unused dangling Docker images..."
    docker image prune -f >/dev/null || true
fi

echo ""
docker compose -f "$COMPOSE_FILE" ps
echo ""
success "Deployment completed successfully! (https://usim.idei.unsj.edu.ar)"
