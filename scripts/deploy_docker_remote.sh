#!/usr/bin/env bash
set -euo pipefail

# =============================================================================
# Remote Production Deploy Script (runs ON the Debian 13 VPS)
# Manages Docker Compose stack:
#   Octane/RoadRunner + Worker + Scheduler + Reverb (optional) + MariaDB + Redis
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
RELOAD_ENV=false
SYNC_NGINX=false
FRESH_DEPLOY=false
ASSUME_YES=false
SKIP_BACKUP=false
CLEAR_CACHE=true
BACKUP_DIR="${BACKUP_DIR:-$HOME/usim-backups}"
NGINX_SITE_SRC="${NGINX_SITE_SRC:-docker/production/nginx/usim.idei.unsj.edu.ar.conf}"
NGINX_SITE_DEST="${NGINX_SITE_DEST:-/etc/nginx/sites-available/usim.idei.unsj.edu.ar}"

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
  --reload-env        Recreate app/worker/scheduler(/reverb) to apply .env changes without rebuilding
  --sync-nginx        Backup & copy repo Nginx site config to the host, test, and reload Nginx
  --fresh             Wipe Docker volumes (MariaDB/Redis), redeploy from scratch, and run seeders
  -y, --yes           Skip interactive confirmation prompts (used with --fresh)
  --no-backup         Skip automatic MariaDB backup before migrations or --fresh
  --no-cache-clear    Skip 'php artisan cache:clear' after deploy
  -h, --help          Show this help

Environment overrides:
  BACKUP_DIR          Backup directory outside the repo (default: $HOME/usim-backups)
  NGINX_SITE_SRC      Source Nginx config file in the repo
  NGINX_SITE_DEST     Destination Nginx site file on the host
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
        --reload-env)
            RELOAD_ENV=true
            shift
            ;;
        --sync-nginx)
            SYNC_NGINX=true
            shift
            ;;
        --fresh)
            FRESH_DEPLOY=true
            RUN_SEEDERS=true
            shift
            ;;
        -y|--yes)
            ASSUME_YES=true
            shift
            ;;
        --no-backup)
            SKIP_BACKUP=true
            shift
            ;;
        --no-cache-clear)
            CLEAR_CACHE=false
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

if [[ "$RELOAD_ENV" == true && "$FRESH_DEPLOY" == true ]]; then
    error "--reload-env and --fresh cannot be used together."
    exit 1
fi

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
    grep -E "^${key}=" .env | tail -n 1 | cut -d '=' -f2- | tr -d '"' | tr -d "'" | tr -d '\r' || true
}

ENV_APP_ENV="$(get_env APP_ENV)"
ENV_APP_KEY="$(get_env APP_KEY)"
ENV_APP_URL="$(get_env APP_URL)"
ENV_APP_URL="${ENV_APP_URL:-https://usim.idei.unsj.edu.ar}"
ENV_DB_CONN="$(get_env DB_CONNECTION)"
ENV_APP_PORT="$(get_env APP_PORT)"
ENV_APP_PORT="${ENV_APP_PORT:-8000}"
ENV_BROADCAST_CONN="$(printf '%s' "$(get_env BROADCAST_CONNECTION)" | tr '[:upper:]' '[:lower:]')"
ENV_USIM_BROADCASTING="$(printf '%s' "$(get_env USIM_BROADCASTING_ENABLED)" | tr '[:upper:]' '[:lower:]')"
ENV_REVERB_APP_KEY="$(get_env REVERB_APP_KEY)"
ENV_REVERB_APP_SECRET="$(get_env REVERB_APP_SECRET)"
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

BROADCASTING_ACTIVE=false
COMPOSE_ARGS=(-f "$COMPOSE_FILE")
APP_SERVICES=(app worker scheduler)

if [[ "$ENV_USIM_BROADCASTING" == "true" || "$ENV_USIM_BROADCASTING" == "1" ]]; then
    BROADCASTING_ACTIVE=true
    COMPOSE_ARGS+=(--profile broadcasting)
    APP_SERVICES+=(reverb)

    if [[ "$ENV_BROADCAST_CONN" != "reverb" ]]; then
        warn "USIM_BROADCASTING_ENABLED is enabled, but BROADCAST_CONNECTION is '${ENV_BROADCAST_CONN:-unset}' (expected 'reverb' unless using an external broadcaster)."
    elif [[ -z "$ENV_REVERB_APP_KEY" || -z "$ENV_REVERB_APP_SECRET" ]]; then
        error "BROADCAST_CONNECTION=reverb requires non-empty REVERB_APP_KEY and REVERB_APP_SECRET in .env."
        exit 1
    fi
fi

wait_for_db_and_redis() {
    info "Ensuring MariaDB and Redis are up and healthy..."
    docker compose "${COMPOSE_ARGS[@]}" up -d mariadb redis

    local svc cid status
    for svc in mariadb redis; do
        info "Waiting for ${svc} to become healthy..."
        status="starting"
        for _ in $(seq 1 30); do
            cid="$(docker compose "${COMPOSE_ARGS[@]}" ps -q "$svc" 2>/dev/null || true)"
            status="$(docker inspect -f '{{if .State.Health}}{{.State.Health.Status}}{{else}}{{.State.Status}}{{end}}' "$cid" 2>/dev/null || echo "starting")"
            if [[ "$status" == "healthy" ]]; then
                success "${svc} is healthy."
                break
            fi
            sleep 2
        done
        if [[ "$status" != "healthy" ]]; then
            error "Service '${svc}' did not become healthy in time (status: ${status:-unknown})."
            docker compose "${COMPOSE_ARGS[@]}" logs --tail=40 "$svc"
            exit 1
        fi
    done
}

backup_mariadb() {
    if [[ "$SKIP_BACKUP" == true ]]; then
        warn "Skipping MariaDB backup (--no-backup)."
        return 0
    fi

    local cid running table_count backup_file
    cid="$(docker compose "${COMPOSE_ARGS[@]}" ps -q mariadb 2>/dev/null || true)"
    if [[ -z "$cid" ]]; then
        info "MariaDB container is not present yet; skipping backup."
        return 0
    fi

    running="$(docker inspect -f '{{.State.Running}}' "$cid" 2>/dev/null || echo "false")"
    if [[ "$running" != "true" ]]; then
        info "MariaDB container is not running; skipping backup."
        return 0
    fi

    if ! table_count="$(docker compose "${COMPOSE_ARGS[@]}" exec -T mariadb \
        sh -c 'mariadb -N -B -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE();" "$MARIADB_DATABASE"' 2>/dev/null | tr -d '[:space:]')"; then
        warn "Could not query MariaDB table count; skipping backup."
        return 0
    fi

    if [[ -z "$table_count" || "$table_count" == "0" ]]; then
        info "MariaDB has no tables yet; skipping backup."
        return 0
    fi

    mkdir -p "$BACKUP_DIR"
    backup_file="${BACKUP_DIR}/mariadb-$(date +%F-%H%M%S).sql.gz"
    info "Backing up MariaDB (${table_count} tables) to ${backup_file}..."
    docker compose "${COMPOSE_ARGS[@]}" exec -T mariadb \
        sh -c 'mariadb-dump -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE"' \
        | gzip > "$backup_file"

    if [[ ! -s "$backup_file" ]]; then
        error "MariaDB backup file is empty: ${backup_file}"
        rm -f "$backup_file"
        exit 1
    fi
    success "MariaDB backup saved to ${backup_file}."

    # Keep only the 10 most recent backups
    find "$BACKUP_DIR" -maxdepth 1 -type f -name 'mariadb-*.sql.gz' -printf '%T@ %p\n' 2>/dev/null \
        | sort -rn | tail -n +11 | cut -d' ' -f2- \
        | while IFS= read -r old_file; do
            rm -f "$old_file"
        done
}

sync_nginx() {
    if [[ ! -f "$NGINX_SITE_SRC" ]]; then
        error "Source Nginx config not found: ${NGINX_SITE_SRC}"
        exit 1
    fi

    local nginx_backup=""
    if sudo test -f "$NGINX_SITE_DEST"; then
        mkdir -p "$BACKUP_DIR"
        nginx_backup="${BACKUP_DIR}/nginx-usim-$(date +%F-%H%M%S).conf"
        info "Backing up current Nginx config to ${nginx_backup}..."
        sudo cat "$NGINX_SITE_DEST" > "$nginx_backup"
    fi

    info "Copying ${NGINX_SITE_SRC} to ${NGINX_SITE_DEST}..."
    sudo cp "$NGINX_SITE_SRC" "$NGINX_SITE_DEST"

    if sudo nginx -t; then
        sudo systemctl reload nginx
        success "Nginx configuration tested and reloaded."
    else
        error "Nginx configuration test failed!"
        if [[ -n "$nginx_backup" && -f "$nginx_backup" ]]; then
            warn "Restoring previous Nginx config from ${nginx_backup}..."
            sudo cp "$nginx_backup" "$NGINX_SITE_DEST"
            sudo nginx -t || true
        fi
        exit 1
    fi
}

check_nginx_drift() {
    if [[ -r "$NGINX_SITE_DEST" && -f "$NGINX_SITE_SRC" ]] && ! cmp -s "$NGINX_SITE_SRC" "$NGINX_SITE_DEST"; then
        warn "Nginx config in repo (${NGINX_SITE_SRC}) differs from ${NGINX_SITE_DEST}. Run again with --sync-nginx to apply it."
    fi
}

verify_services() {
    info "Waiting for application healthcheck on http://127.0.0.1:${ENV_APP_PORT}/up ..."
    local healthy=false
    for _ in $(seq 1 30); do
        if curl -fsS "http://127.0.0.1:${ENV_APP_PORT}/up" >/dev/null 2>&1; then
            healthy=true
            break
        fi
        sleep 2
    done

    if [[ "$healthy" != true ]]; then
        error "Application failed healthcheck on port ${ENV_APP_PORT}!"
        docker compose "${COMPOSE_ARGS[@]}" logs --tail=60 app
        exit 1
    fi
    success "Application healthcheck passed."

    info "Verifying Redis connectivity..."
    local redis_pong
    redis_pong="$(docker compose "${COMPOSE_ARGS[@]}" exec -T redis redis-cli ping 2>/dev/null | tr -d '\r' || true)"
    if [[ "$redis_pong" != "PONG" ]]; then
        error "Redis did not respond with PONG (got: '${redis_pong:-empty}')."
        docker compose "${COMPOSE_ARGS[@]}" logs --tail=40 redis
        exit 1
    fi
    success "Redis is responding (PONG)."

    if [[ "$BROADCASTING_ACTIVE" == true ]]; then
        info "Verifying Reverb container and port 127.0.0.1:${ENV_REVERB_HOST_PORT}..."
        local reverb_cid reverb_status reverb_ready
        reverb_cid="$(docker compose "${COMPOSE_ARGS[@]}" ps -q reverb 2>/dev/null || true)"
        reverb_status="$(docker inspect -f '{{.State.Status}}' "$reverb_cid" 2>/dev/null || echo "missing")"
        if [[ "$reverb_status" != "running" ]]; then
            error "Reverb container is not running (status: ${reverb_status})."
            docker compose "${COMPOSE_ARGS[@]}" logs --tail=60 reverb
            exit 1
        fi

        reverb_ready=false
        for _ in $(seq 1 10); do
            if bash -c "exec 3<>/dev/tcp/127.0.0.1/${ENV_REVERB_HOST_PORT}" 2>/dev/null; then
                reverb_ready=true
                break
            fi
            sleep 2
        done

        if [[ "$reverb_ready" != true ]]; then
            error "Reverb is not accepting TCP connections on 127.0.0.1:${ENV_REVERB_HOST_PORT}."
            docker compose "${COMPOSE_ARGS[@]}" logs --tail=60 reverb
            exit 1
        fi
        success "Reverb WebSockets listening on 127.0.0.1:${ENV_REVERB_HOST_PORT} (proxy via Host Nginx location /app/)."

        if [[ -r "$NGINX_SITE_DEST" ]] && ! grep -q "location /app/" "$NGINX_SITE_DEST"; then
            warn "Nginx site (${NGINX_SITE_DEST}) does not contain 'location /app/' for Reverb WebSockets. Run again with --sync-nginx."
        fi
    fi
}

run_artisan() {
    docker compose "${COMPOSE_ARGS[@]}" run --rm --no-deps \
        -e SKIP_OPTIMIZE_ON_BOOT=true \
        app php artisan "$@"
}

# Fast path: reload .env changes without pulling Git, rebuilding, backing up, or migrating
if [[ "$RELOAD_ENV" == true ]]; then
    if [[ "$SYNC_NGINX" == true ]]; then
        sync_nginx
    fi

    wait_for_db_and_redis

    info "Recreating ${APP_SERVICES[*]} containers to apply .env changes..."
    docker compose "${COMPOSE_ARGS[@]}" up -d --remove-orphans --force-recreate "${APP_SERVICES[@]}"

    verify_services

    info "Sending graceful restart signal to queue workers..."
    docker compose "${COMPOSE_ARGS[@]}" exec -T app php artisan queue:restart --no-interaction || true

    echo ""
    docker compose "${COMPOSE_ARGS[@]}" ps
    echo ""
    success "Environment reloaded successfully! (${ENV_APP_URL})"
    exit 0
fi

# Destructive clean reset path
if [[ "$FRESH_DEPLOY" == true ]]; then
    if [[ "$ASSUME_YES" != true ]]; then
        if [[ ! -t 0 ]]; then
            error "--fresh requires confirmation. Pass -y/--yes when running non-interactively."
            exit 1
        fi
        warn "WARNING: --fresh will destroy MariaDB, Redis, and storage_app Docker volumes!"
        read -r -p "Type 'yes' to continue with a clean reset: " confirm
        if [[ "$confirm" != "yes" ]]; then
            info "Aborted by user."
            exit 0
        fi
    fi

    backup_mariadb

    info "Stopping stack and removing Docker volumes (--fresh)..."
    docker compose -f "$COMPOSE_FILE" --profile broadcasting down -v --remove-orphans
fi

if [[ "$SKIP_GIT" == false ]]; then
    info "Updating repository from ${REMOTE}/${BRANCH}..."
    git fetch "$REMOTE" --prune
    git checkout "$BRANCH"
    git reset --hard "${REMOTE}/${BRANCH}"
fi

if [[ "$SYNC_NGINX" == true ]]; then
    sync_nginx
else
    check_nginx_drift
fi

wait_for_db_and_redis

if [[ "$FRESH_DEPLOY" != true ]]; then
    backup_mariadb
fi

if [[ "$PULL_IMAGE" == true ]]; then
    info "Pulling prebuilt application image..."
    docker compose "${COMPOSE_ARGS[@]}" pull app
else
    info "Building production Docker image..."
    build_args=(compose "${COMPOSE_ARGS[@]}" build)
    if [[ "$NO_CACHE" == true ]]; then
        build_args+=(--no-cache)
    fi
    build_args+=(app)
    docker "${build_args[@]}"
fi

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

info "Starting updated ${APP_SERVICES[*]} containers..."
docker compose "${COMPOSE_ARGS[@]}" up -d --remove-orphans --force-recreate "${APP_SERVICES[@]}"

verify_services

if [[ "$CLEAR_CACHE" == true ]]; then
    info "Clearing application cache in Redis (stale UI snapshots)..."
    docker compose "${COMPOSE_ARGS[@]}" exec -T app php artisan cache:clear --no-interaction
fi

info "Sending graceful restart signal to queue workers..."
docker compose "${COMPOSE_ARGS[@]}" exec -T app php artisan queue:restart --no-interaction || true

if [[ "$PRUNE_IMAGES" == true ]]; then
    info "Pruning unused dangling Docker images..."
    docker image prune -f >/dev/null || true
fi

echo ""
docker compose "${COMPOSE_ARGS[@]}" ps
echo ""
success "Deployment completed successfully! (${ENV_APP_URL})"
