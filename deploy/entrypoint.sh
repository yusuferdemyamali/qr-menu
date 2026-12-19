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

# Self-hosted bootstrap (compose.selfhost.yaml sets SELFHOST_BOOTSTRAP=1).
# Self-contained: every branch below ends in exec/exit, so the production
# (Dokploy) path underneath runs unchanged when this is unset — APP_KEY and
# BASE_DOMAIN stay hard-required there, no auto-migrate, Secure default stays
# true. Init (`selfhost-init`, single runner via compose depends_on) may
# generate APP_KEY; app/scheduler only ever load it.
if [ "${SELFHOST_BOOTSTRAP:-0}" = "1" ]; then
    export APP_ENV="${APP_ENV:-local}"
    export APP_DEBUG="${APP_DEBUG:-false}"
    export LOG_CHANNEL="${LOG_CHANNEL:-stderr}"
    export LOG_LEVEL="${LOG_LEVEL:-info}"
    export DB_CONNECTION="${DB_CONNECTION:-pgsql}"
    export SESSION_DRIVER="${SESSION_DRIVER:-database}"
    # Plain-HTTP local default: the prod default (true) would stop the
    # browser sending the session cookie over http:// login. Explicit env wins.
    export SESSION_SECURE_COOKIE="${SESSION_SECURE_COOKIE:-false}"
    export CACHE_STORE="${CACHE_STORE:-redis}"
    export QUEUE_CONNECTION="${QUEUE_CONNECTION:-sync}"
    export BASE_DOMAIN="${BASE_DOMAIN:-qrmenu.localhost}"
    export APP_URL="${APP_URL:-http://${BASE_DOMAIN}}"

    SELFHOST_SECRETS_DIR="${SELFHOST_SECRETS_DIR:-/run/qrmenu-secrets}"
    mkdir -p "$SELFHOST_SECRETS_DIR"
    SELFHOST_KEY_FILE="$SELFHOST_SECRETS_DIR/APP_KEY"

    if [ -z "${APP_KEY:-}" ] && [ -f "$SELFHOST_KEY_FILE" ]; then
        APP_KEY="$(cat "$SELFHOST_KEY_FILE")"
        export APP_KEY
    fi

    # Runtime-writable paths (image code itself stays root-owned read-only).
    mkdir -p storage/app/private storage/app/public storage/logs \
        storage/framework/cache storage/framework/sessions storage/framework/views \
        storage/caddy/config storage/caddy/data \
        bootstrap/cache

    if [ "${1:-}" = "selfhost-init" ]; then
        # One-shot bootstrap: validate, persist secrets, migrate, exit.
        if [ -z "${DB_PASSWORD:-}" ]; then
            echo "qrmenu-entrypoint(selfhost-init): DB_PASSWORD is required." >&2
            exit 1
        fi
        if [ -z "${REDIS_PASSWORD:-}" ]; then
            echo "qrmenu-entrypoint(selfhost-init): REDIS_PASSWORD is required." >&2
            exit 1
        fi
        # Persist installation secrets (0600, never logged). APP_KEY is
        # generated ONLY when missing from both env and volume; an
        # env-provided key is only stored when the volume has none yet.
        # DB/Redis passwords: env stays source of truth, volume is a copy.
        umask 077
        if [ -z "${APP_KEY:-}" ]; then
            php artisan key:generate --show > "$SELFHOST_KEY_FILE"
            APP_KEY="$(cat "$SELFHOST_KEY_FILE")"
            export APP_KEY
            echo "qrmenu-entrypoint(selfhost-init): generated APP_KEY into secrets volume." >&2
        elif [ ! -f "$SELFHOST_KEY_FILE" ]; then
            printf '%s' "$APP_KEY" > "$SELFHOST_KEY_FILE"
        fi
        if [ ! -f "$SELFHOST_SECRETS_DIR/DB_PASSWORD" ]; then
            printf '%s' "$DB_PASSWORD" > "$SELFHOST_SECRETS_DIR/DB_PASSWORD"
        fi
        if [ ! -f "$SELFHOST_SECRETS_DIR/REDIS_PASSWORD" ]; then
            printf '%s' "$REDIS_PASSWORD" > "$SELFHOST_SECRETS_DIR/REDIS_PASSWORD"
        fi
        # Explicit migrate only (never migrate:fresh/migrate:reset/db:wipe);
        # set -eu makes any failure exit loudly without starting the app.
        php artisan migrate --force --no-interaction --no-ansi
        echo "qrmenu-entrypoint(selfhost-init): bootstrap complete." >&2
        exit 0
    fi

    if [ -z "${APP_KEY:-}" ]; then
        echo "qrmenu-entrypoint: APP_KEY is missing and no persisted key was found; start the init service first." >&2
        exit 1
    fi

    # Scheduler (`php artisan ...`) passes straight through like prod.
    if [ "${1:-}" != "frankenphp" ]; then
        exec "$@"
    fi

    php artisan config:cache --no-interaction --no-ansi
    php artisan route:cache --no-interaction --no-ansi
    php artisan view:cache --no-interaction --no-ansi

    exec "$@"
fi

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
