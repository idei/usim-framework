#!/usr/bin/env bash

set -e

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DEV_DIR="$ROOT_DIR/dev"
CACHE_DIR="$ROOT_DIR/.laravel-template"

clear 2>/dev/null || true

echo "---------------------------------------"
echo "USIM dev environment rebuild"
echo "---------------------------------------"

cd "$ROOT_DIR"

echo ""
echo "1) Preparing Laravel template..."

if [ ! -d "$CACHE_DIR" ]; then
	echo "Downloading Laravel template (first time only)..."
	# composer create-project laravel/laravel:^12.0 "$CACHE_DIR" --prefer-dist --no-interaction --no-progress
    composer create-project laravel/laravel:^13.0 "$CACHE_DIR" --prefer-dist --no-interaction --no-progress
	cd "$CACHE_DIR"

	rm composer.lock

	# Install Pest
	composer require pestphp/pest --dev -w --no-interaction

	# Initialize Pest
	./vendor/bin/pest --init --no-interaction

	# Now Install Octane in the cached template to speed up future installs
	composer require laravel/octane
	php artisan octane:install --server=roadrunner -n

	# Config the storagele symlink for the cached template
	php artisan storage:link

	# Install Spatie Laravel-Permission
	composer require spatie/laravel-permission --no-interaction
	php artisan vendor:publish --provider="Spatie\Permission\PermissionServiceProvider" --no-interaction

	# Enable teams support in permission config
	sed -i "s/'teams' => false,/'teams' => true,/" config/permission.php
	sed -i "s/'team_foreign_key' => 'team_id',/'team_foreign_key' => 'usim_unit_id',/" config/permission.php

else
	echo "Laravel template already cached."
fi

echo ""
echo "2) Recreating dev environment..."
echo "Removing existing dev/ directory..."
rm -rf "$DEV_DIR"
echo "Copying Laravel template to dev/ directory..."
cp -r "$CACHE_DIR" "$DEV_DIR"

cd "$DEV_DIR"

echo ""
echo "3) Configuring local USIM repository..."

composer config repositories.usim path ../packages/idei/usim
composer require idei/usim:@dev

echo ""
echo "4) Copying USIM launchers and .env to $DEV_DIR directory..."
cp "$ROOT_DIR/usim.sh" "$DEV_DIR/usim.sh"
cp "$ROOT_DIR/usim.ps1" "$DEV_DIR/usim.ps1"
cp "$ROOT_DIR/.env" "$DEV_DIR/.env"

echo ""
echo "---------------------------------------"
echo "Dev environment ready"
echo "---------------------------------------"
echo ""
echo "Test installer with:"
echo "php artisan usim:install"
echo "php artisan usim:sync"
echo ""
echo "Run:"
echo "./usim.sh --reset"
echo ""

# Leave the terminal positioned inside dev/. A plain 'cd' here would only
# affect this script's own subshell and be lost once it exits, so instead
# we replace this process with a fresh interactive shell already inside
# dev/. Type 'exit' to return to the shell you started from.
cd "$DEV_DIR"
if [ -t 0 ]; then
    exec "$SHELL"
fi
