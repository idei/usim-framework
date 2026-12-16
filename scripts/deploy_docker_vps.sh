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
#   ./scripts/deploy_docker_vps.sh
#   ./scripts/deploy_docker_vps.sh -d
#   ./scripts/deploy_docker_vps.sh --host otro-vps --dir /var/www/app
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
REMOTE_ARGS=()

show_help() {
    cat <<'EOF'
Usage: scripts/deploy_docker_vps.sh [options]

Options:
  --host <ssh_target>   SSH host or alias (default: vps-test, overrides VPS_HOST)
  --dir <remote_dir>    Remote repo directory (default: /var/www/usim-app)
  -b <branch>           Git branch to push and deploy (default: main)
  --no-push             Do not run 'git push origin <branch>' before deploying
  -d                    Run DatabaseSeeder on the VPS
  -c <seeder_class>     Run a specific seeder class on the VPS
  --pull                Pull prebuilt Docker image on VPS instead of building
  --no-cache            Build Docker image without cache on VPS
  -h, --help            Show this help

Examples:
  ./scripts/deploy_docker_vps.sh
  ./scripts/deploy_docker_vps.sh -d
  ./scripts/deploy_docker_vps.sh --host vps-test --dir /var/www/app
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
        -d|--pull|--no-cache|--no-prune)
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

REMOTE_ARGS+=("-b" "$BRANCH")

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

info "Connecting to ${VPS_HOST} and running remote Docker deploy in ${VPS_APP_DIR}..."
ssh -o BatchMode=yes -o ConnectTimeout=15 "$VPS_HOST" \
    "cd $(printf '%q' "$VPS_APP_DIR") && git fetch origin --prune && git checkout $(printf '%q' "$BRANCH") && git reset --hard origin/$(printf '%q' "$BRANCH") && bash scripts/deploy_docker_remote.sh --skip-git${ESCAPED_ARGS}"

success "Remote deploy finished."
