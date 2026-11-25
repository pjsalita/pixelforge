#!/bin/sh
set -e

cd /app

mkdir -p \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

if [ ! -f .env ]; then
    cp .env.example .env
fi

# Vendor lives in a Docker volume — install before any artisan commands.
if [ ! -f vendor/autoload.php ]; then
    composer install --no-interaction --prefer-dist
fi

if ! grep -qE '^APP_KEY=.+' .env || grep -qE '^APP_KEY=\s*$' .env; then
    php artisan key:generate --force --no-interaction
fi

if [ ! -d node_modules/vue ]; then
    npm ci
fi

# Vite "hot" file breaks production asset loading behind Caddy.
if [ -f public/hot ]; then
    rm public/hot
fi

if [ ! -f public/build/manifest.json ] || [ "${FORCE_ASSETS:-false}" = "true" ]; then
    php artisan wayfinder:generate --with-form --no-interaction
    npm run build
fi

php artisan optimize:clear --no-interaction >/dev/null 2>&1 || true

php artisan migrate --force --no-interaction
php artisan storage:link --force --no-interaction >/dev/null 2>&1 || true

php artisan optimize --no-interaction >/dev/null 2>&1 || true

exec "$@"
