#!/usr/bin/env bash
set -euo pipefail

# =============================================================================
# Local Wrapper: Push & Deploy USIM Framework to VPS via SSH (Docker)
# =============================================================================
#
# Configure via environment variables or flags:
#   VPS_HOST=vps-test                (SSH alias from ~/.ssh/config or user@host)
#   VPS_APP_DIR=/var/www/usim-app    (Directory of the git repo on the VPS)
#   DEPLOY_BRANCH=main
#
# Example:
#   ./scripts/deploy_docker_vps.sh --host user@vps-ip
#   ./scripts/deploy_docker_vps.sh --host usim-vps -d
#   ./scripts/deploy_docker_vps.sh --host usim-vps --sync-nginx
#   ./scripts/deploy_docker_vps.sh --host usim-vps --reload-env
#   ./scripts/deploy_docker_vps.sh --host usim-vps --fresh
# =============================================================================

RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
CYAN='\033[0;36m'
NC='\033[0m'

info()    { echo -e "${CYAN}[LOCAL] ${1}${NC}"; }
warn()    { echo -e "${YELLOW}[LOCAL] ${1}${NC}"; }
success() { echo -e "${GREEN}[LOCAL] ${1}${NC}"; }
error()   { echo -e "${RED}[LOCAL] ${1}${NC}" >&2; }

VPS_HOST="${VPS_HOST:-vps-test}"
VPS_APP_DIR="${VPS_APP_DIR:-/var/www/usim-app}"
BRANCH="${DEPLOY_BRANCH:-main}"
PUSH_FIRST=true
RELOAD_ENV=false
FRESH_DEPLOY=false
REMOTE_ARGS=()

show_help() {
    cat <<'EOF'
Usage: scripts/deploy_docker_vps.sh [options]

Options:
  --host <ssh_target>   SSH host, user@ip, or alias from ~/.ssh/config (default: vps-test, overrides VPS_HOST)
  --dir <remote_dir>    Remote repo directory (default: /var/www/usim-app)
  -b <branch>           Git branch to push and deploy (default: main)
  --no-push             Do not run 'git push origin <branch>' before deploying
  -d                    Run DatabaseSeeder on the VPS
  -c <seeder_class>     Run a specific seeder class on the VPS
  --pull                Pull prebuilt Docker image on VPS instead of building
  --no-cache            Build Docker image without cache on VPS
  --no-prune            Do not prune dangling Docker images after deploy
  --reload-env          Recreate containers on VPS to apply .env changes (skips git push/pull and rebuild)
  --sync-nginx          Backup & sync host Nginx config from the repo, test, and reload Nginx
  --fresh               Wipe VPS Docker volumes (MariaDB/Redis), redeploy from scratch, and run seeders
  -y, --yes             Skip interactive confirmation prompts (used with --fresh)
  --no-backup           Skip automatic MariaDB backup before migrations or --fresh
  --no-cache-clear      Skip 'php artisan cache:clear' after deploy
  -h, --help            Show this help

Examples:
  ./scripts/deploy_docker_vps.sh --host user@vps-ip
  ./scripts/deploy_docker_vps.sh --host usim-vps -d
  ./scripts/deploy_docker_vps.sh --host usim-vps --sync-nginx
  ./scripts/deploy_docker_vps.sh --host usim-vps --reload-env
  ./scripts/deploy_docker_vps.sh --host usim-vps --fresh
EOF
}

while [[ $# -gt 0 ]]; do
    case "$1" in
        --host)
            VPS_HOST="${2:?Missing value for --host}"
            shift 2
            ;;
        --dir)
            VPS_APP_DIR="${2:?Missing value for --dir}"
            shift 2
            ;;
        -b)
            BRANCH="${2:?Missing value for -b}"
            shift 2
            ;;
        --no-push)
            PUSH_FIRST=false
            shift
            ;;
        --reload-env)
            PUSH_FIRST=false
            RELOAD_ENV=true
            REMOTE_ARGS+=("$1")
            shift
            ;;
        --fresh)
            FRESH_DEPLOY=true
            REMOTE_ARGS+=("$1")
            shift
            ;;
        -d|--pull|--no-cache|--no-prune|--sync-nginx|-y|--yes|--no-backup|--no-cache-clear)
            REMOTE_ARGS+=("$1")
            shift
            ;;
        -c)
            REMOTE_ARGS+=("-c" "${2:?Missing seeder class for -c}")
            shift 2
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

if [[ -z "$VPS_HOST" ]]; then
    error "VPS host not specified. Pass --host <user@ip-or-ssh-alias> or set VPS_HOST."
    exit 1
fi

if [[ "$RELOAD_ENV" == true && "$FRESH_DEPLOY" == true ]]; then
    error "--reload-env and --fresh cannot be used together."
    exit 1
fi

if [[ "$RELOAD_ENV" == false ]]; then
    REMOTE_ARGS+=("-b" "$BRANCH")
fi

if [[ "$PUSH_FIRST" == true ]]; then
    if [[ -n "$(git status --porcelain)" ]]; then
        warn "You have uncommitted local changes. Only committed changes on '${BRANCH}' will be pushed."
    fi

    info "Pushing '${BRANCH}' to origin..."
    git push origin "$BRANCH"
fi

# Safely escape remote arguments
ESCAPED_ARGS=""
for arg in "${REMOTE_ARGS[@]}"; do
    ESCAPED_ARGS+=" $(printf '%q' "$arg")"
done

if [[ "$RELOAD_ENV" == true ]]; then
    REMOTE_CMD="cd $(printf '%q' "$VPS_APP_DIR") && bash scripts/deploy_docker_remote.sh${ESCAPED_ARGS}"
    info "Connecting to ${VPS_HOST} and reloading .env in ${VPS_APP_DIR}..."
else
    REMOTE_CMD="cd $(printf '%q' "$VPS_APP_DIR") && git fetch origin --prune && git checkout $(printf '%q' "$BRANCH") && git reset --hard origin/$(printf '%q' "$BRANCH") && bash scripts/deploy_docker_remote.sh --skip-git${ESCAPED_ARGS}"
    info "Connecting to ${VPS_HOST} and running remote Docker deploy in ${VPS_APP_DIR}..."
fi

SSH_OPTS=(-o ConnectTimeout=15)
if [[ -t 0 ]]; then
    SSH_OPTS=(-t "${SSH_OPTS[@]}")
else
    SSH_OPTS=(-o BatchMode=yes "${SSH_OPTS[@]}")
fi

ssh "${SSH_OPTS[@]}" "$VPS_HOST" "$REMOTE_CMD"

success "Remote deploy finished."
