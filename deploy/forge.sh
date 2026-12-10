#!/usr/bin/env bash
# Standard (non-zero-downtime) Forge deployment script.
set -euo pipefail
cd "$FORGE_SITE_PATH"
git pull --ff-only origin "$FORGE_SITE_BRANCH"
$FORGE_COMPOSER install --no-dev --no-interaction --prefer-dist --optimize-autoloader
npm ci --include=dev --ignore-scripts
npm run build
$FORGE_PHP artisan optimize:clear
$FORGE_PHP artisan migrate --force
$FORGE_PHP artisan config:cache
$FORGE_PHP artisan route:cache
$FORGE_PHP artisan view:cache
$FORGE_PHP artisan queue:restart
( flock -w 10 9 || exit 1
    sudo -S service "$FORGE_PHP_FPM" reload
) 9>/tmp/fpmlock
