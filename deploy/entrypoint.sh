#!/bin/sh
# QR Menu production entrypoint.
#
# - Applies production-safe env defaults and requires APP_KEY/BASE_DOMAIN.
# - Warms config/route/view caches at RUNTIME (never at build time, so the
#   image carries no baked environment).
# Private tenant media is served through gated application routes, never
# through a public/storage symlink, so no symlink is created here or in the
# image. No migrations run here either: the operator migrates explicitly
#   with `docker compose -f compose.dokploy.yaml run --rm app
#   php artisan migrate --force`.
# - Any non-server invocation (e.g. `php artisan ...`) passes straight
#   through without cache warmup or DB preboot.
set -eu

if [ "${1:-}" != "frankenphp" ]; then
    exec "$@"
fi

export APP_ENV="${APP_ENV:-production}"
export APP_DEBUG="${APP_DEBUG:-false}"
export LOG_CHANNEL="${LOG_CHANNEL:-stderr}"
export LOG_LEVEL="${LOG_LEVEL:-warning}"
export DB_CONNECTION="${DB_CONNECTION:-pgsql}"
export SESSION_DRIVER="${SESSION_DRIVER:-database}"
export SESSION_SECURE_COOKIE="${SESSION_SECURE_COOKIE:-true}"
export CACHE_STORE="${CACHE_STORE:-redis}"
export QUEUE_CONNECTION="${QUEUE_CONNECTION:-sync}"

if [ -z "${APP_KEY:-}" ]; then
    echo "qrmenu-entrypoint: APP_KEY is required (generate one with 'php artisan key:generate --show')." >&2
    exit 1
fi

if [ -z "${BASE_DOMAIN:-}" ]; then
    echo "qrmenu-entrypoint: BASE_DOMAIN is required (e.g. menu.example.com)." >&2
    exit 1
fi

export APP_URL="${APP_URL:-https://${BASE_DOMAIN}}"

# Runtime-writable paths (image code itself stays root-owned read-only).
mkdir -p storage/app/private storage/app/public storage/logs \
    storage/framework/cache storage/framework/sessions storage/framework/views \
    storage/caddy/config storage/caddy/data \
    bootstrap/cache

php artisan config:cache --no-interaction --no-ansi
php artisan route:cache --no-interaction --no-ansi
php artisan view:cache --no-interaction --no-ansi

exec "$@"
