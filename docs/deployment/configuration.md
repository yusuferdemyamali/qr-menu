# Configuration reference

The tables cover the variables used by the development and deployment profiles, plus relevant application overrides. The repository's example files contain development values. Supply real secrets through a protected environment store and keep them out of source, rendered Compose output, support tickets, and logs.

- Source development reads [.env.example](../../.env.example) as the template for a private local dotenv file.
- Self-host starts with [Compose defaults](../../compose.selfhost.yaml). Copy [.env.docker.example](../../.env.docker.example) to a private override file when needed and supply it with `--env-file`.
- Dokploy interpolates [compose.dokploy.yaml](../../compose.dokploy.yaml) from the operator environment, then injects the values declared for each service. An application config variable needs explicit pass-through if the Compose file does not already forward it.

## Application, locale, and deployment

| Variable | Required | Default/Example | Description |
| --- | --- | --- | --- |
| `APP_NAME` | Optional | `QR Menu` in templates | Display name and basis for derived cookie and cache names. |
| `APP_ENV` | Profile | `local` for development and self-host, `production` in Dokploy | Runtime mode sets production-only safeguards. |
| `APP_DEBUG` | Profile | `true` in local source template, `false` in both deployment profiles | Keep disabled on public deployments. |
| `APP_KEY` | Dokploy required, generated on first self-host boot if absent | Protected generated key | Laravel encryption. Preserve the same installation key for updates and recovery. Generate a new key only for a new install. |
| `APP_URL` | Profile | `http://qrmenu.localhost:8000`, `https://menu.example.com` | Canonical app URL. Dokploy derives it from `BASE_DOMAIN`. Keep the self-host port aligned with `HTTP_PORT`. |
| `BASE_DOMAIN` | Dokploy required | `qrmenu.localhost` in development and self-host | Validated base host. Supply a hostname without scheme, path, or port. |
| `APP_LOCALE` | Optional | `tr` in templates/Compose, `en` in app config | Laravel bootstrap locale. HTTP middleware resolves the user-facing locale under the separate i18n rules. |
| `APP_FALLBACK_LOCALE` | Optional | `en` | Laravel translation fallback. |
| `APP_FAKER_LOCALE` | Optional | `en_US` | Faker locale for factory data. |
| `APP_MAINTENANCE_DRIVER` | Optional | `file` | Maintenance state backend. |
| `BCRYPT_ROUNDS` | Optional | `12` in local template | Password hashing cost. Tests use a lower cost. |
| `BROADCAST_CONNECTION` | Optional | `log` in local template | Development broadcasting setting. Neither deployment stack provisions a broadcast service. |
| `VITE_APP_NAME` | Optional | `${APP_NAME}` in source template | Frontend build variable. Vite variables are public. |
| `APP_IMAGE` | Required for GHCR overlay | `qrmenu-app:selfhost` or `qrmenu-app:latest` with base files | Image reference shared by app and scheduler, and by init in self-host. Pin an immutable reference for controlled releases. |
| `HTTP_PORT` | Optional, self-host | `8000` | Host port mapped to container `8080`. The published port binds on all interfaces unless overridden. |
| `COMPOSE_PROJECT_NAME` | Recommended | `qrmenu-selfhost` in the self-host template | Stable Compose identity for volumes and networks. Dokploy uses it to prefix router names, with `qrmenu` as the label fallback. |
| `DOKPLOY_NETWORK` | Optional in Dokploy | `dokploy-network` | Existing external proxy network. |
| `TLS_RESOLVER` | Dokploy required | Operator's DNS-01 resolver name | Traefik ACME resolver configured outside the app. |
| `TRUSTED_PROXIES` | Dokploy required | Empty locally | Comma-separated proxy IPs or CIDRs from the real process environment. The parser drops wildcard and invalid entries. |
| `SELFHOST_BOOTSTRAP` | Set by self-host Compose | `1` | Enables init and persisted-key loading in the image entrypoint. |
| `SELFHOST_SECRETS_DIR` | Set by self-host Compose | `/run/qrmenu-secrets` | Mount point for the self-host secrets volume. |

Sources for app configuration and boot order are [app.php](../../config/app.php), [i18n.php](../../config/i18n.php), [bootstrap/app.php](../../bootstrap/app.php), and the [entrypoint](../../deploy/entrypoint.sh).

## PostgreSQL and Redis

| Variable | Required | Default/Example | Description |
| --- | --- | --- | --- |
| `DB_CONNECTION` | Profile | `pgsql` | Supported application database. |
| `DB_HOST` | Profile | `127.0.0.1` in source dev, `postgres` in Compose | Database endpoint. |
| `DB_PORT` | Profile | `55432` in source dev, `5432` in Compose | Database port from the app's network. |
| `DB_DATABASE` | Profile | `qrmenu_dev` locally, `qrmenu_test` in PHPUnit, `qrmenu` in Compose | Database name from the application's perspective. |
| `DB_NAME` | Optional in full stacks | `qrmenu` | Compose input for Laravel's `DB_DATABASE` and PostgreSQL's `POSTGRES_DB`. |
| `DB_USERNAME` | Profile | `qrmenu` | Database login. Compose uses the same input for PostgreSQL's initial role. |
| `DB_PASSWORD` | Dokploy required | Local-only development value or protected production password | Database role password. Changing the container's startup environment does not rotate an existing PostgreSQL role password. |
| `DB_URL` | Optional | Unset, explicitly empty in PHPUnit | Optional connection URL for app configuration. Treat the URL as a secret when it embeds credentials. |
| `DB_SSLMODE` | Optional | `prefer` | PostgreSQL client SSL mode. Choose a verified TLS policy if using a remote database. |
| `REDIS_CLIENT` | Profile | `predis` | PHP client selection. |
| `REDIS_HOST` | Profile | `127.0.0.1` in source dev, `redis` in Compose | Redis endpoint. |
| `REDIS_PORT` | Profile | `56379` in source dev, `6379` in Compose | Redis port from the app's network. |
| `REDIS_USERNAME` | Optional | Unset | Optional Redis ACL username. |
| `REDIS_PASSWORD` | Dokploy required | Unset for isolated source dev | Protected password for both app and data service in the full stacks. |
| `REDIS_URL` | Optional | Unset | Optional Redis connection URL. Protect any embedded credentials. |
| `REDIS_DB` / `REDIS_CACHE_DB` | Optional | `0` / `1` | Logical Redis databases for default and cache connections. |
| `REDIS_PREFIX` / `CACHE_PREFIX` | Optional | Derived from the app name | Redis and Laravel cache key namespaces. Use distinct namespaces if installations share a service. |
| `REDIS_TIMEOUT` / `REDIS_READ_WRITE_TIMEOUT` | Optional | `2` / `2` seconds | Redis connect and read/write timeout settings. |
| `REDIS_MAX_RETRIES` | Optional | `3` | Redis retry setting when supported by the active connector. |
| `CACHE_STORE` | Profile | `redis` in deployment templates, `array` in tests | General cache store. |
| `CACHE_LIMITER_STORE` | Profile | `database` | Rate-limit counter store. Keep database to preserve throttling during Redis outages. |
| `QUEUE_CONNECTION` | Profile | `redis` in source template, `sync` in full stacks and tests | Queue transport. Compose does not start a queue worker. |

Review [database.php](../../config/database.php), [cache.php](../../config/cache.php), and [queue.php](../../config/queue.php) for additional Laravel adapter options.

## Sessions

| Variable | Required | Default/Example | Description |
| --- | --- | --- | --- |
| `SESSION_DRIVER` | Profile | `database` for runtime, `array` in tests | Session persistence. |
| `SESSION_LIFETIME` | Optional | `120` minutes | Idle lifetime. |
| `SESSION_ENCRYPT` | Optional | `false` | Encryption of stored session payloads. Laravel cookie encryption is a separate middleware concern. |
| `SESSION_PATH` | Optional | `/` | Cookie path. |
| `SESSION_DOMAIN` | Keep unset | `null` | The application forces a host-only session cookie, regardless of this input. |
| `SESSION_SECURE_COOKIE` | Profile | Blank/false on local HTTP, true in production | Production forces Secure. |
| `SESSION_HTTP_ONLY` | Optional | `true` | Disallows script access to the session cookie. |
| `SESSION_SAME_SITE` | Optional | `lax` | Browser same-site policy. |
| `SESSION_COOKIE` | Optional | Derived from `APP_NAME` | Session cookie name. |

See [session.php](../../config/session.php) and [AppServiceProvider](../../app/Providers/AppServiceProvider.php).

## Media and mail

| Variable | Required | Default/Example | Description |
| --- | --- | --- | --- |
| `FILESYSTEM_DISK` | Optional | `local` | Default Laravel filesystem. |
| `BUSINESS_MEDIA_DISK` | Optional | `local` or `s3` | Tenant media storage. Self-host Compose pins local. |
| `AWS_ACCESS_KEY_ID` / `AWS_SECRET_ACCESS_KEY` | For R2 | Blank | Protected access credentials scoped to the bucket. |
| `AWS_DEFAULT_REGION` | For R2 | `auto` in Compose | Region for the S3-compatible client. |
| `AWS_BUCKET` | For R2 | Blank | Private media bucket. |
| `AWS_ENDPOINT` | For R2 | Blank | S3-compatible endpoint. |
| `AWS_USE_PATH_STYLE_ENDPOINT` | Optional | `false` | Enable when the provider requires path-style requests. |
| `MAIL_MAILER` | For actual email | `array` in both Compose profiles and local template | Use a configured delivery transport on deployments that send reset mail. Avoid the log mailer for live reset links. |
| `MAIL_SCHEME` | For SMTP as required by provider | Blank locally | Transport scheme and TLS behavior. Coordinate with port and provider settings. |
| `MAIL_HOST` | For SMTP | `127.0.0.1` locally | SMTP server endpoint. |
| `MAIL_PORT` | For SMTP | `2525` locally | SMTP port. |
| `MAIL_USERNAME` / `MAIL_PASSWORD` | For authenticated SMTP | Blank locally | Protected SMTP credentials. |
| `MAIL_FROM_ADDRESS` / `MAIL_FROM_NAME` | For actual email | `hello@example.com` / app name | Verified sender identity with the chosen provider. |

Use a private object store for tenant media. See [filesystems.php](../../config/filesystems.php), [business.php](../../config/business.php), and [mail.php](../../config/mail.php).

## Logging and subscriptions

| Variable | Required | Default/Example | Description |
| --- | --- | --- | --- |
| `LOG_CHANNEL` | Optional | `stack` in source dev, `stderr` in full stacks | Main log channel. |
| `LOG_STACK` / `LOG_DEPRECATIONS_CHANNEL` | Optional | `single` / `null` | Stack membership and deprecation channel in source development. |
| `LOG_LEVEL` | Optional | `debug` locally, `info` in self-host, `warning` in Dokploy | Main log threshold. |
| `LOG_SECURITY_LEVEL` | Optional | `info` | Dedicated security channel threshold. |
| `OBSERVABILITY_SLOW_MS` | Optional | `1500` | Slow-request threshold in milliseconds. Set to zero to disable slow-request events. |
| `SUBSCRIPTION_ACTIVATION_MODE` | Optional | `disabled` | `simulated` is a local/test activation adapter. Neither base production stack forwards an activation override. |
| `SUBSCRIPTIONS_LEGACY_CUTOFF` | Optional | Unset | Tenants created on or before the configured timestamp can retain legacy access if they lack subscription history. A missing cutoff disables grandfathering. Neither full stack forwards it by default. |

See [logging.php](../../config/logging.php), [observability.php](../../config/observability.php), [subscription.php](../../config/subscription.php), and [subscriptions.php](../../config/subscriptions.php).
