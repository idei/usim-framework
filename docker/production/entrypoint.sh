#!/usr/bin/env bash
set -euo pipefail

cd /var/www/html

# Ensure persistent and runtime directories exist
mkdir -p \
    storage/app/public \
    storage/app/private \
    storage/app/usim \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

# Ensure public/storage symlink exists
if [ ! -L public/storage ]; then
    php artisan storage:link --no-interaction >/dev/null 2>&1 || true
fi

# Warm production caches with runtime environment variables
if [ "${SKIP_OPTIMIZE_ON_BOOT:-false}" != "true" ]; then
    php artisan config:cache --no-interaction
    php artisan route:cache --no-interaction
    php artisan view:cache --no-interaction
    php artisan event:cache --no-interaction

    if [ ! -f bootstrap/cache/usim_screens.php ]; then
        php artisan usim:discover --force --manifest-only --no-interaction
    fi
fi

exec "$@"
