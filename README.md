<a name="menuvilla"></a>

<h1 align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="public/logo/logo-wordmark-dark.svg">
    <source media="(prefers-color-scheme: light)" srcset="public/logo/logo-wordmark.svg">
    <img src="public/logo/logo-wordmark.svg" width="300" alt="Menuvilla">
  </picture>
</h1>

<p align="center"><strong>Open-source, self-hosted QR menus for restaurants and cafés.</strong></p>

<p align="center">
  <a href="composer.lock"><img src="https://img.shields.io/badge/Laravel-13-FF2D20?style=flat" alt="Laravel 13"></a>
  <a href="docs/deployment/docker.md"><img src="https://img.shields.io/badge/Docker-Compose-2496ED?style=flat" alt="Docker Compose"></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-AGPL--3.0--only-18251C?style=flat" alt="AGPL-3.0-only license"></a>
</p>

<p align="center">
  <a href="#quick-start">Quick start</a> ·
  <a href="#documentation">Documentation</a> ·
  <a href="README.tr.md">Türkçe</a> ·
  <a href="#author">Author</a>
</p>

<picture>
  <source media="(max-width: 480px)" srcset="docs/assets/readme/public-menu-mobile.webp">
  <img src="docs/assets/readme/public-menu-desktop.webp" alt="A Menuvilla café menu showing category navigation and menu items with photos and prices.">
</picture>

Menuvilla gives each business a public menu and a separate owner dashboard on its own subdomain. Guests open the menu in their browser by scanning a QR code. Owners update dishes, prices, and availability from the dashboard.

## Features

- Organize menu categories and products with photos, prices, availability, ingredients, allergens, and calories.
- Choose from ten themes, customize the appearance, and preview changes in the owner dashboard.
- Publish additional pages using structured content blocks.
- Download server-generated PNG and SVG QR codes for the canonical menu URL.
- Switch between English and Turkish interface text. Businesses enter one set of menu and page content.
- Manage businesses and subscriptions in the platform dashboard. The assigned plan determines available features and quotas. Self-service activation is simulated in controlled environments. Payment processing and automatic billing are outside the current scope.

## Quick start

Use Docker with the Compose plugin on a trusted machine. Clone the repository and run the full stack.

```sh
git clone https://github.com/yusuferdemyamali/qr-menu.git
cd qr-menu
docker compose -f compose.selfhost.yaml up -d --build
```

To try the setup from an unmerged pull request, add `--branch <branch-name>` after `git clone` and use the pull request branch name.

Open [qrmenu.localhost:8000](http://qrmenu.localhost:8000/) and register a business at `/kayit`, or view the [local demo menu](http://qrmenu.localhost:8000/demo). If your local resolver needs help, map `qrmenu.localhost` and your chosen `<slug>.qrmenu.localhost` to `127.0.0.1`.

The default stack initializes PostgreSQL, Redis, the database schema, and a persistent application key. The app maps host port `8000` to container port `8080`. Compose publishes the app on all host interfaces by default. For local use, restrict external access with a firewall or a loopback-only Compose override. PostgreSQL and Redis stay on the Compose network.

For overrides, copy [`.env.docker.example`](.env.docker.example) to `.env.docker` and add `--env-file .env.docker` to each Compose command. Keep `APP_URL` in sync with `HTTP_PORT` and set `BASE_DOMAIN` to a hostname without a scheme or port. For public hosting, set strong `DB_PASSWORD` and `REDIS_PASSWORD` values and configure wildcard DNS, HTTPS, and a trusted reverse proxy. [Docker guide](docs/deployment/docker.md) · [Production guide](docs/deployment/production.md)

## Theme showcase

See the same menu in Noir, Botanica, and Bistro, three of the [ten themes](docs/theme-collection.md).

<p align="center">
  <img src="docs/assets/readme/theme-noir.webp" width="30%" alt="Noir theme on mobile, with dark surfaces and warm accents.">
  <img src="docs/assets/readme/theme-botanica.webp" width="30%" alt="Botanica theme on mobile, with green accents and botanical styling.">
  <img src="docs/assets/readme/theme-bistro.webp" width="30%" alt="Bistro theme on mobile, with an editorial layout for café dishes.">
</p>

## Owner dashboard

<details>
  <summary>Dashboard overview</summary>

  ![Owner dashboard with business details and shortcuts for managing the menu.](docs/assets/readme/owner-dashboard.webp)

</details>

<details>
  <summary>Categories and products</summary>

  ![Menu management screen with categories and a list of products, prices, and publication states.](docs/assets/readme/owner-products.webp)

</details>

<details>
  <summary>Theme selection</summary>

  ![Appearance screen with theme options for the public menu.](docs/assets/readme/owner-theme.webp)

</details>

<details>
  <summary>QR downloads</summary>

  ![Owner QR screen with the public menu address and PNG and SVG download actions.](docs/assets/readme/owner-qr.webp)

</details>

## Getting started

### Local development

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
- The local mailer collects messages in memory. For reset email delivery, follow the [configuration reference](docs/deployment/configuration.md).
- To exercise plan-gated features, assign a plan in the platform dashboard. To test self-service activation locally, set `SUBSCRIPTION_ACTIVATION_MODE` to `simulated`. Admin assignments work independently of that setting.

## Technology stack

| Layer | Stack |
| --- | --- |
| Backend | PHP, Laravel, Spatie Multitenancy |
| Owner and platform interfaces | Inertia, React, TypeScript |
| Public menus and pages | Blade, Tailwind CSS |
| Data and cache | PostgreSQL, Redis |
| Build and runtime | Vite Plus, FrankenPHP, Docker Compose, optional Dokploy and Traefik |

The [Composer lockfile](composer.lock) and [npm lockfile](package-lock.json) pin package versions. [CI](.github/workflows/tests.yml) runs PHP 8.5 and Node 26.

## Architecture at a glance

One modular Laravel application serves registration and platform administration on the base domain. Each validated tenant host serves its public menu at `/` and the owner dashboard at `/yonetim`. Tenant data shares one PostgreSQL schema and is scoped in the application and by database constraints. Private media uses local or S3-compatible storage with application access checks.

[System overview](docs/architecture/overview.md) · [Request lifecycle](docs/architecture/request-lifecycle.md) · [Tenant isolation](docs/architecture/multi-tenancy.md)

## Testing

```sh
bash scripts/dev-services.sh
npm run build
composer ci:check
```

The suite uses disposable PostgreSQL and guards against refreshing the development database. Run `php artisan test --filter=TenantIsolationTest` for a focused check. [Testing guide](docs/engineering/testing.md)

## Documentation

| Architecture | Deployment | Engineering |
| --- | --- | --- |
| [Overview](docs/architecture/overview.md) | [Docker](docs/deployment/docker.md) | [Performance](docs/engineering/performance.md) |
| [System design](docs/architecture/system-design.md) | [Production](docs/deployment/production.md) | [Benchmarks](docs/engineering/benchmarks.md) |
| [Multi-tenancy](docs/architecture/multi-tenancy.md) | [Configuration](docs/deployment/configuration.md) | [Security](docs/engineering/security.md) |
| [Database design](docs/architecture/database-design.md) | [Backup and restore](docs/deployment/backup-restore.md) | [Testing](docs/engineering/testing.md) |
| [Request lifecycle](docs/architecture/request-lifecycle.md) | [Troubleshooting](docs/deployment/troubleshooting.md) | |
| [Theme engine](docs/architecture/theme-engine.md) | | |
| [Caching strategy](docs/architecture/caching-strategy.md) | | |
| [Architecture decisions](docs/architecture/architecture-decisions.md) | | |

The [original MVP specification](docs/main_spec.md) predates subscriptions and interface localization. See the [theme catalog](docs/theme-collection.md), [internationalization guide](docs/internationalization.md), and [phase execution report](docs/phase-execution-report.md) for additional context and verification history.

## Author

[Yusuf Erdem Yamalı (@yusuferdemyamali)](https://github.com/yusuferdemyamali) · Full Stack Web Developer

## Contributing and maintenance

Bug reports, ideas, documentation improvements, and pull requests are welcome. Start with the [contributing guide](CONTRIBUTING.md) and [Code of Conduct](CODE_OF_CONDUCT.md). Use the [security policy](SECURITY.md) to report vulnerabilities privately.

Menuvilla is a portfolio project. The maintainer reviews issues and pull requests on a best-effort basis as time allows. The software is provided as is, without warranty. There is no service-level agreement, release schedule, promise of new features, guaranteed response time, or commercial support. [Changelog](CHANGELOG.md) · [Draft v1.0.0 release notes](docs/releases/v1.0.0.md)

## Licensing

Menuvilla's original source code and project-owned materials are licensed under the [GNU Affero General Public License v3.0 only](LICENSE) (`AGPL-3.0-only`).

If you modify Menuvilla and let users interact with the modified version over a network, Section 13 requires you to prominently offer those users free network access to that version's Corresponding Source. If you distribute object code, including a container image, follow the source-distribution terms in Section 6. See the [license text](LICENSE).

Third-party code, fonts, and media retain their own terms. The Menuvilla name and logos are trademarks, and trademark use requires separate permission. See the [third-party and brand notices](THIRD_PARTY_NOTICES.md).
