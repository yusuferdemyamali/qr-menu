# Menuvilla documentation

[Product overview](../README.md) · [Türkçe](README.tr.md)

## Docker self-hosting

Start with the [Docker quick start](../README.md#quick-start). The stack starts PostgreSQL and Redis, runs the database migrations, and generates a persistent application key. Host port `8000` maps to container port `8080`. PostgreSQL and Redis stay on the Compose network. When local DNS does not resolve tenant hosts, map `qrmenu.localhost` and the chosen `<slug>.qrmenu.localhost` to `127.0.0.1`.

For overrides, copy [`.env.docker.example`](../.env.docker.example) to `.env.docker` and add `--env-file .env.docker` to each Compose command. Keep `APP_URL` in sync with `HTTP_PORT` and set `BASE_DOMAIN` to a hostname without a scheme or port. For public hosting, set strong `DB_PASSWORD` and `REDIS_PASSWORD` values and configure wildcard DNS, HTTPS, and a trusted reverse proxy. [Docker guide](deployment/docker.md) · [Production guide](deployment/production.md)

## Local development

Use PHP 8.5 with PDO PostgreSQL, GD, and XMLWriter, Composer 2, Node 26 with npm 12, and rootless Podman. The example configuration uses `qrmenu_dev` on loopback PostgreSQL port `55432` and Redis port `56379`.

```sh
git clone https://github.com/yusuferdemyamali/qr-menu.git
cd qr-menu
bash scripts/dev-services.sh
composer install --no-interaction --prefer-dist
npm ci --allow-remote=all

if [ ! -f .env ]; then
    cp .env.example .env
    php artisan key:generate --quiet
fi

php artisan migrate
npm run build
php artisan serve --host=127.0.0.1 --port=8000
```

Check the database target before migrating an existing checkout and preserve its application key. Open [qrmenu.localhost:8000](http://qrmenu.localhost:8000/) and register a business at `/kayit`. The owner signs in on the tenant host at `/yonetim/giris`.

- Run `npm run dev` in a second terminal for asset hot reload.
- On a disposable installation, run `php artisan menuvilla:demo` to seed a public menu at `http://demo-bistro.qrmenu.localhost:8000/`. The demo has no owner account.
- Run `php artisan platform:admin:create admin@example.test` in an interactive terminal to create a local platform admin. Sign in at `/admin` on the base host.
- The local mailer collects messages in memory. For reset email delivery, follow the [configuration reference](deployment/configuration.md).
- To exercise plan-gated features, assign a plan in the platform dashboard. To test self-service activation locally, set `SUBSCRIPTION_ACTIVATION_MODE` to `simulated`. Admin assignments work independently of that setting.

## Technology stack

| Layer | Stack |
| --- | --- |
| Backend | PHP, Laravel, Spatie Multitenancy |
| Owner and platform interfaces | Inertia, React, TypeScript |
| Public menus and pages | Blade, Tailwind CSS |
| Data and cache | PostgreSQL, Redis |
| Build and runtime | Vite Plus, FrankenPHP, Docker Compose, optional Dokploy and Traefik |

The [Composer lockfile](../composer.lock) and [npm lockfile](../package-lock.json) pin package versions. [CI](../.github/workflows/tests.yml) runs PHP 8.5 and Node 26.

## Architecture at a glance

One modular Laravel application serves registration and platform administration on the base domain. Each validated tenant host serves its public menu at `/` and the owner dashboard at `/yonetim`. Tenant data shares one PostgreSQL schema and is scoped in the application and by database constraints. Private media uses local or S3-compatible storage with application access checks.

[System overview](architecture/overview.md) · [Request lifecycle](architecture/request-lifecycle.md) · [Tenant isolation](architecture/multi-tenancy.md)

## Testing

```sh
bash scripts/dev-services.sh
npm run build
composer ci:check
```

The suite uses disposable PostgreSQL and guards against refreshing the development database. Run `php artisan test --filter=TenantIsolationTest` for a focused check. [Testing guide](engineering/testing.md)

## Documentation

| Architecture | Deployment | Engineering |
| --- | --- | --- |
| [Overview](architecture/overview.md) | [Docker](deployment/docker.md) | [Performance](engineering/performance.md) |
| [System design](architecture/system-design.md) | [Production](deployment/production.md) | [Benchmarks](engineering/benchmarks.md) |
| [Multi-tenancy](architecture/multi-tenancy.md) | [Configuration](deployment/configuration.md) | [Security](engineering/security.md) |
| [Database design](architecture/database-design.md) | [Backup and restore](deployment/backup-restore.md) | [Testing](engineering/testing.md) |
| [Request lifecycle](architecture/request-lifecycle.md) | [Troubleshooting](deployment/troubleshooting.md) | |
| [Theme engine](architecture/theme-engine.md) | | |
| [Caching strategy](architecture/caching-strategy.md) | | |
| [Architecture decisions](architecture/architecture-decisions.md) | | |

The [original MVP specification](main_spec.md) predates subscriptions and interface localization. See the [theme catalog](theme-collection.md), [internationalization guide](internationalization.md), and [phase execution report](phase-execution-report.md) for additional context and verification history.

## Contributing and maintenance

Bug reports, ideas, documentation improvements, and pull requests are welcome. Start with the [contributing guide](../CONTRIBUTING.md) and [Code of Conduct](../CODE_OF_CONDUCT.md). Use the [security policy](../SECURITY.md) to report vulnerabilities privately.

Menuvilla is a portfolio project. The maintainer reviews issues and pull requests on a best-effort basis as time allows. The software is provided as is, without warranty. There is no service-level agreement, release schedule, promise of new features, guaranteed response time, or commercial support. [Changelog](../CHANGELOG.md) · [v1.0.0 release notes](releases/v1.0.0.md)

## Licensing

Menuvilla's original source code and project-owned materials are licensed under the [GNU Affero General Public License v3.0 only](../LICENSE) (`AGPL-3.0-only`).

If you modify Menuvilla and let users interact with the modified version over a network, Section 13 requires you to prominently offer those users free network access to that version's Corresponding Source. If you distribute object code, including a container image, follow the source-distribution terms in Section 6. See the [license text](../LICENSE).

Third-party code, fonts, and media retain their own terms. The Menuvilla name and logos are trademarks, and trademark use requires separate permission. See the [third-party and brand notices](../THIRD_PARTY_NOTICES.md).
