# Menuvilla

Menuvilla gives restaurants and cafés a QR menu on their own platform subdomain. Visitors open a server-rendered menu in their browser. Owners manage content and appearance in a separate dashboard.

## Features

- Tenant subdomains with an owner dashboard and a public menu.
- Categories, products, availability, images, prices, ingredients, allergens, and calories.
- Ten Blade themes with configurable styling and an owner-only preview.
- Published pages made from structured content blocks.
- Server-generated PNG and SVG QR downloads for the canonical menu URL.
- Central business administration and English and Turkish interface copy.
- Subscription entitlements, quotas, and plan lifecycle management. Activation can be simulated in controlled environments. The repository has no payment gateway or automatic billing.

The [original MVP specification](docs/main_spec.md) predates subscriptions and interface localization. See the [architecture overview](docs/architecture/overview.md) for the current system and the [phase execution report](docs/phase-execution-report.md) for historical verification and outstanding live checks.

## Technology stack

| Layer | Locked package or deployment baseline |
| --- | --- |
| Backend | Laravel 13.47.0, PHP 8.4.1+ within the PHP 8 series, Spatie Multitenancy 4.3.1 |
| Owner and platform UI | Inertia Laravel 3.7.0, Inertia React 3.11.0, React 19.3.1, TypeScript 5.9.3 |
| Public UI and assets | Blade, Tailwind CSS 4.3.5, Vite Plus 1.5.1 |
| Data and cache | PostgreSQL 18, Redis 7, Predis 3.8.1 |
| Runtime | FrankenPHP in classic mode, Docker Compose, optional Dokploy and Traefik |

Package versions come from [Composer](composer.lock) and [npm](package-lock.json). PHP 8.5 and Node 26 match [CI](.github/workflows/tests.yml).

## Architecture at a glance

One Laravel application serves the base domain and every tenant host. The base domain serves registration and platform administration. A validated tenant host supplies the context for the public menu and owner dashboard. Tenant-owned queries use the same PostgreSQL schema with application-level scoping and database constraints. Private media lives on a local disk or S3-compatible object storage and passes through application access checks.

Start with the [system context](docs/architecture/overview.md), then follow [one HTTP request](docs/architecture/request-lifecycle.md) or inspect the [tenant safeguards](docs/architecture/multi-tenancy.md).

## Getting started

Use PHP 8.5 with PDO PostgreSQL, GD, and XMLWriter, Composer 2, Node 26 with npm 12, and rootless Podman for the development services. The following commands target the local development database from the example configuration.

```sh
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

Check the database target before migrating an existing checkout. Preserve the key of an existing installation. The service bootstrap starts PostgreSQL and Redis on loopback and creates `qrmenu_test` when it is missing.

Open `http://qrmenu.localhost:8000`. Register a local business at `/kayit`, then sign in at `http://<slug>.qrmenu.localhost:8000/yonetim/giris`. If your resolver does not map tenant hosts to loopback, add the base and chosen tenant host to your local hosts file. For a container-only setup, see [Docker](docs/deployment/docker.md).

## Local development

- Run `npm run dev` in a second terminal for asset hot reload. Use `npm run build` to check the production bundles.
- Run `php artisan menuvilla:demo` on a disposable local installation to seed an example public menu at `http://demo-bistro.qrmenu.localhost:8000/`. The seed creates no owner account.
- Run `php artisan platform:admin:create admin@example.test` from an interactive terminal to create a local platform admin. Sign in at `/admin` on the base host.
- The local mailer collects mail in memory. Use the [configuration reference](docs/deployment/configuration.md) to configure actual reset email delivery in a target environment.
- To exercise plan-gated changes locally, assign a plan to the tenant in the platform admin panel. To exercise self-service activation instead, set `SUBSCRIPTION_ACTIVATION_MODE=simulated` in local configuration. Admin assignments work independently of that setting.

## Testing

```sh
bash scripts/dev-services.sh
npm run build
composer ci:check
```

To run a focused test, use `php artisan test --filter=TenantIsolationTest`. Tests use disposable PostgreSQL and refuse to refresh the development database. See [Testing](docs/engineering/testing.md) for setup, frontend checks, and browser coverage.

## Documentation

| Architecture | Deployment | Engineering |
| --- | --- | --- |
| [Overview](docs/architecture/overview.md) | [Docker](docs/deployment/docker.md) | [Performance](docs/engineering/performance.md) |
| [System design](docs/architecture/system-design.md) | [Production](docs/deployment/production.md) | [Benchmarks](docs/engineering/benchmarks.md) |
| [Multi-tenancy](docs/architecture/multi-tenancy.md) | [Configuration](docs/deployment/configuration.md) | [Security](docs/engineering/security.md) |
| [Database design](docs/architecture/database-design.md) | [Backup and restore](docs/deployment/backup-restore.md) | [Testing](docs/engineering/testing.md) |
| [Request lifecycle](docs/architecture/request-lifecycle.md) | | |
| [Theme engine](docs/architecture/theme-engine.md) | | |
| [Caching strategy](docs/architecture/caching-strategy.md) | | |
| [Architecture decisions](docs/architecture/architecture-decisions.md) | | |

Further reading includes the [theme catalog](docs/theme-collection.md), [internationalization guide](docs/internationalization.md), and [deployment troubleshooting](docs/deployment/troubleshooting.md).

## Contributing and maintenance

Bug reports, ideas, documentation improvements, and pull requests are welcome. Start with the [contributing guide](CONTRIBUTING.md) and [Code of Conduct](CODE_OF_CONDUCT.md). Use the [security policy](SECURITY.md) to report vulnerabilities privately.

Menuvilla is a portfolio project. The maintainer reviews issues and pull requests on a best-effort basis as time allows. The software is provided as is, without warranty. There is no service-level agreement, release schedule, promise of new features, guaranteed response time, or commercial support. See the [changelog](CHANGELOG.md) and [draft v1.0.0 release notes](docs/releases/v1.0.0.md).

## Licensing

Menuvilla's original source code and project-owned materials are licensed under the [GNU Affero General Public License v3.0 only](LICENSE) (`AGPL-3.0-only`).

If you modify Menuvilla and let users interact with the modified version over a network, Section 13 requires you to prominently offer those users free network access to that version's Corresponding Source. If you distribute object code, including a container image, follow the source-distribution terms in Section 6. See the [license text](LICENSE).

Third-party code, fonts, and media retain their own terms. The Menuvilla name and logos are trademarks, and trademark use requires separate permission. See the [third-party and brand notices](THIRD_PARTY_NOTICES.md).
