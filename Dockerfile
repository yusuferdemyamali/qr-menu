# QR Menu production image: single non-root FrankenPHP app (classic
# per-request PHP mode — NEVER worker mode, which would risk tenant
# context persisting across requests).
#
# Builder and runtime share the same PHP base
# (dunglas/frankenphp:1.14.0-php8.5.13-trixie) so compiled extensions and
# libraries match. Node 26 is copied from the pinned node image into the
# builder because `npm run build` invokes `php artisan wayfinder:generate`.

# Build-time OCI metadata (populated by CI via --build-arg from git).
ARG REVISION=unknown
ARG VERSION=dev

# ---------------------------------------------------------------- builder
FROM docker.io/dunglas/frankenphp:1.14.1-php8.5.13-trixie AS builder

COPY --from=docker.io/library/node:26-bookworm-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=docker.io/library/node:26-bookworm-slim /usr/local/lib/node_modules/npm /usr/local/lib/node_modules/npm
COPY --from=docker.io/library/composer:2.11.1 /usr/bin/composer /usr/bin/composer

# npm/npx ship as relative-symlink stubs; recreate the links so their
# ../lib/node_modules/npm requires resolve (flat COPY breaks them).
RUN ln -sf ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -sf ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx \
    && node --version && npm --version

ENV COMPOSER_ALLOW_SUPERUSER=1

RUN apt-get update \
    && install-php-extensions \
        bcmath \
        curl \
        gd \
        intl \
        mbstring \
        opcache \
        pcntl \
        pdo_pgsql \
        pgsql \
        xml \
        xmlwriter \
        zip \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app

# Dummy build-time env so artisan (wayfinder) boots without real secrets.
# Real values are injected at deploy time; nothing here leaves the builder.
ENV APP_ENV=production \
    APP_DEBUG=false \
    APP_KEY="base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA" \
    APP_URL=https://build.invalid \
    BASE_DOMAIN=build.invalid \
    DB_CONNECTION=pgsql \
    DB_HOST=127.0.0.1 \
    DB_PORT=5432 \
    DB_DATABASE=build \
    DB_USERNAME=build \
    DB_PASSWORD=build \
    TRUSTED_PROXIES=

# Dependency layers first: they rebuild ONLY when the lockfiles change.
# composer install keeps --no-scripts (no artisan yet) but MUST generate
# the autoloader here: `npm run build` invokes `php artisan
# wayfinder:generate`, which cannot boot without vendor/autoload.php.
# The authoritative dump below refreshes it once the full source is in.
COPY composer.json composer.lock ./
RUN composer install --no-interaction --prefer-dist --no-dev --no-scripts

# .npmrc travels with the JS manifests: it carries registry/script policy
# (ignore-scripts) that `npm ci` must honour.
COPY package.json package-lock.json .npmrc ./
RUN npm ci --allow-remote=all --no-audit --no-fund

# Full source LAST: app edits never invalidate the dependency layers above.
COPY . .

RUN mkdir -p storage/app/private storage/app/public storage/logs \
        storage/framework/cache storage/framework/sessions storage/framework/views \
        bootstrap/cache \
    && npm run build \
    && rm -rf node_modules \
    && composer dump-autoload --no-interaction --no-dev --optimize --classmap-authoritative \
    && php artisan package:discover --ansi --no-interaction

# ---------------------------------------------------------------- runtime
FROM docker.io/dunglas/frankenphp:1.14.1-php8.5.13-trixie

ARG REVISION=unknown
ARG VERSION=dev

LABEL org.opencontainers.image.title="QR Menu" \
    org.opencontainers.image.description="QR Menu SaaS: single-service FrankenPHP production image (classic per-request mode)" \
    org.opencontainers.image.source="https://github.com/yusuferdemyamali/qr-menu" \
    org.opencontainers.image.revision="${REVISION}" \
    org.opencontainers.image.version="${VERSION}"

RUN apt-get update \
    && apt-get install -y --no-install-recommends curl libcap2-bin \
    && install-php-extensions \
        bcmath \
        curl \
        gd \
        intl \
        mbstring \
        opcache \
        pcntl \
        pdo_pgsql \
        pgsql \
        xml \
        xmlwriter \
        zip \
    && rm -rf /var/lib/apt/lists/*

# Start from the stock production php.ini; deploy/php.ini only overrides it.
# opcache lives in deploy/php.ini alone — never duplicated here.
# Drop the net-bind capability granted by the base image (port :8080 needs
# no privileges). Deliberately NO broad `|| true` here: any failure in this
# step must fail the build visibly.
RUN cp /usr/local/etc/php/php.ini-production /usr/local/etc/php/php.ini \
    && setcap -r /usr/local/bin/frankenphp \
    && apt-get purge -y --auto-remove libcap2-bin \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app

# Only /app travels from the builder, so builder tooling (composer binary,
# npm caches) and node_modules (removed above) never reach the runtime.
# No config/route/view cache is baked here: the entrypoint warms those
# caches at RUNTIME from operator env (see deploy/entrypoint.sh).
COPY --from=builder /app /app
COPY deploy/Caddyfile /etc/caddy/Caddyfile
COPY deploy/php.ini /usr/local/etc/php/conf.d/50-qrmenu.ini
COPY deploy/entrypoint.sh /usr/local/bin/qrmenu-entrypoint.sh

# Code stays root-owned; only runtime-writable paths belong to www-data.
# 0775 on dirs (never 777): www-data writes, root-owned code stays read-only.
RUN chmod 0755 /usr/local/bin/qrmenu-entrypoint.sh \
    && install -d -m 0700 -o www-data -g www-data /run/qrmenu-secrets \
    && mkdir -p storage/app/private storage/app/public storage/logs \
        storage/framework/cache storage/framework/sessions storage/framework/views \
        bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 0775 storage bootstrap/cache

# Production-safe defaults (operator secrets stay in compose environment).
ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    LOG_LEVEL=warning \
    DB_CONNECTION=pgsql \
    SESSION_DRIVER=database \
    SESSION_SECURE_COOKIE=true \
    CACHE_STORE=redis \
    CACHE_LIMITER_STORE=database \
    REDIS_CLIENT=predis \
    QUEUE_CONNECTION=sync \
    XDG_CONFIG_HOME=/app/storage/caddy/config \
    XDG_DATA_HOME=/app/storage/caddy/data

EXPOSE 8080

# Image-level liveness probe for orchestrators WITHOUT compose healthchecks
# (plain `podman run` / `docker run`). Laravel's /up passes through the
# global tenant-host middleware, which 404s unknown hosts — raw IPs
# included — so the probe MUST send BASE_DOMAIN as Host, exactly like the
# compose healthcheck does. Host validation is never weakened to satisfy a
# probe: -f treats the 404-from-wrong-Host as failure instead.
HEALTHCHECK --interval=15s --timeout=6s --start-period=60s --retries=5 \
    CMD curl -fsS -m 5 -H "Host: ${BASE_DOMAIN:-localhost}" http://127.0.0.1:8080/up > /dev/null || exit 1

USER www-data

# exec-form entrypoint preserves signals (graceful shutdown); logs go to
# stderr via LOG_CHANNEL=stderr + php.ini error_log=/dev/stderr.
ENTRYPOINT ["/usr/local/bin/qrmenu-entrypoint.sh"]
CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]
