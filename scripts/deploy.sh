#!/usr/bin/env bash
#
# Deploy the Posyandu API server on the target Linux server.
# Run from anywhere after the new code is already in place (git pull / rsync):
#
#   bash scripts/deploy.sh
#   APP_DIR=/var/www/posyandu-api BUILD_ASSETS=1 bash scripts/deploy.sh
#
# Environment overrides:
#   APP_DIR           application directory        (default: /var/www/posyandu-api)
#   PHP_FPM_SERVICE   PHP-FPM systemd service      (default: php8.3-fpm)
#   WEB_USER          owner of storage/cache       (default: www-data)
#   BUILD_ASSETS      1 = run npm ci && npm run build (default: 0; requires Node 20.19+/24)
set -euo pipefail

APP_DIR="${APP_DIR:-/var/www/posyandu-api}"
PHP_FPM_SERVICE="${PHP_FPM_SERVICE:-php8.3-fpm}"
WEB_USER="${WEB_USER:-www-data}"
BUILD_ASSETS="${BUILD_ASSETS:-0}"

cd "$APP_DIR"

if [ ! -f .env ]; then
    echo "ERROR: .env not found in $APP_DIR" >&2
    exit 1
fi

echo "==> Enabling maintenance mode"
php artisan down --retry=10 || true
trap 'php artisan up || true' EXIT

echo "==> Installing Composer dependencies"
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader

echo "==> Running database migrations"
php artisan migrate --force

if [ "$BUILD_ASSETS" = "1" ]; then
    echo "==> Building frontend assets"
    npm ci
    npm run build
elif [ ! -f public/build/manifest.json ]; then
    echo "ERROR: public/build/manifest.json is missing." >&2
    echo "Build the assets locally/CI and upload public/build, or rerun with BUILD_ASSETS=1." >&2
    exit 1
fi

echo "==> Caching configuration, events, routes and views"
php artisan optimize

echo "==> Fixing storage permissions"
chown -R "$WEB_USER:$WEB_USER" storage bootstrap/cache

echo "==> Reloading PHP-FPM"
if [ "${EUID:-$(id -u)}" -ne 0 ] && command -v sudo >/dev/null 2>&1; then
    sudo systemctl reload "$PHP_FPM_SERVICE"
else
    systemctl reload "$PHP_FPM_SERVICE"
fi

php artisan up
trap - EXIT

echo "==> API server deployed successfully."
