# Docker

Menuvilla has three Compose entry points. Choose the one that matches where PHP and the reverse proxy run.

| File | Use | Services |
| --- | --- | --- |
| [compose.yaml](../../compose.yaml) | Develop with PHP and Node on the host | PostgreSQL 18 and Redis 7, published to loopback on `55432` and `56379` |
| [compose.selfhost.yaml](../../compose.selfhost.yaml) | Run the whole app in a local or self-managed Docker environment | App, one-shot init, scheduler, PostgreSQL and Redis |
| [compose.dokploy.yaml](../../compose.dokploy.yaml) | Deploy behind an existing Dokploy Traefik proxy | App, scheduler, PostgreSQL and Redis |

The [development bootstrap](../../scripts/dev-services.sh) provisions equivalent local PostgreSQL and Redis services with Podman and creates the disposable test database. Use either path for the development services because both expect the same ports. If you choose Compose directly, provision `qrmenu_test` on that local instance before running tests.

## Image build

The [Dockerfile](../../Dockerfile) installs locked Composer dependencies, builds the Vite assets with Node 26 and Wayfinder, and copies the application into a PHP 8.5 FrankenPHP runtime. The runtime contains the production bundles and production PHP dependencies. It runs as `www-data` on port `8080` with OPcache and classic per-request PHP. [Caddy](../../deploy/Caddyfile) serves the public document root and enables gzip and zstd encoding. The [entrypoint](../../deploy/entrypoint.sh) builds Laravel configuration, route, and view caches when the HTTP process starts.

The [image workflow](../../.github/workflows/docker.yml) validates builds for pull requests and main, and publishes release tags to GHCR for amd64 and arm64. Pin a release digest when reproducibility matters.

## Start from source

Use Docker with the Compose plugin. The default configuration is for a trusted development machine. The self-host file publishes the app on all host interfaces by default. Restrict outside access with the host firewall or a loopback-only port mapping in your local Compose override.

```sh
docker compose -f compose.selfhost.yaml up -d --build
curl --fail --retry 12 --retry-delay 2 --retry-connrefused --max-time 5 \
    -H 'Host: qrmenu.localhost' http://127.0.0.1:8000/up
curl --fail --retry 12 --retry-delay 2 --retry-connrefused --max-time 5 \
    -H 'Host: qrmenu.localhost' http://127.0.0.1:8000/ready
```

Optionally copy [.env.docker.example](../../.env.docker.example) to `.env.docker` and add `--env-file .env.docker` to every Compose command for that installation. Keep `APP_URL` and `HTTP_PORT` aligned. Prefer a separate project name for each installation to preserve volume boundaries.

## Use a published image

Keep both Compose files together. Set `APP_IMAGE` to a published release reference such as a digest. The [registry overlay](../../compose.ghcr.yaml) applies `pull_policy: always` to `app`. The base self-host file gives `app`, `init`, and `scheduler` the same image name. Pull the image first and disable builds when starting the stack so all three use the release.

```sh
# Set APP_IMAGE to the chosen published tag or digest first.
docker image pull "$APP_IMAGE"
docker compose -f compose.selfhost.yaml -f compose.ghcr.yaml up -d --no-build
```

## Startup, networking, and data

- PostgreSQL initializes the database on an empty `pgdata` volume. Redis writes its AOF to `redisdata`. PostgreSQL readiness and an authenticated Redis ping gate startup.
- `init` loads or generates the application key in `secrets`, snapshots initial database/Redis passwords, and runs `migrate --force`. The app and scheduler wait for that service to finish successfully. Operator environment values remain authoritative for database and Redis credentials.
- The `app` serves HTTP and mounts `media` for private uploads. The `scheduler` runs `php artisan schedule:work` from the same image and has no HTTP port. PostgreSQL and Redis have no published ports in the full stacks.
- `/up` checks liveness and requires a recognized `Host`. `/ready` on the base domain checks dependencies. See [Production](production.md#deployment-verification).
- The scheduler inherits the image's HTTP health check because Compose does not override it. Its `schedule:work` process does not serve `/up`, so this probe can report it as unhealthy even when tasks run. Check the scheduler process, logs, and task outcomes independently. Use app liveness for HTTP traffic. [Image health check](../../Dockerfile), [scheduler definition](../../compose.selfhost.yaml).

## Troubleshooting

Use `docker compose -f compose.selfhost.yaml ps -a` and `docker compose -f compose.selfhost.yaml logs init app` to diagnose failed startup. Check data service health, app environment, migration errors, and private volume permissions. A raw IP in a health request fails host validation. If a local browser cannot resolve the tenant subdomain, map the exact host to loopback.

The image assigns `www-data` ownership to Laravel's writable paths. It does not precreate `/run/qrmenu-secrets`. On a fresh install, an empty named volume mounted there can be root-owned. If `init` reports permission denied writing the key, check the volume directory owner and grant only the runtime user access. For the intended installation with a fresh, empty secrets volume, the following process adjusts just that mount. Include any project and environment-file flags used by the deployment.

```sh
docker compose -f compose.selfhost.yaml run --rm --no-deps --user root \
    --entrypoint sh init -c 'chown www-data:www-data /run/qrmenu-secrets && chmod 0700 /run/qrmenu-secrets'
docker compose -f compose.selfhost.yaml up -d
```

For an existing installation, preserve the original key and confirm its volume ownership before making permission changes. The app and scheduler should continue to run as `www-data`. [Image ownership](../../Dockerfile), [key initialization](../../deploy/entrypoint.sh).

For an optional public demo, run `docker compose -f compose.selfhost.yaml exec app php artisan menuvilla:demo` and open `http://demo-bistro.qrmenu.localhost:8000/`. The demo has no owner. QR codes use the canonical HTTPS menu URL without a port, including in this local setup.

Plain `stop` and `down` preserve volumes. Adding `-v` to `down` deletes PostgreSQL, media, Redis, and the persisted installation key. See [troubleshooting](troubleshooting.md) and [backup and restore](backup-restore.md).
