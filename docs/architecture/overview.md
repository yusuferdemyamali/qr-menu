# Menuvilla architecture

Menuvilla gives a restaurant or café a public menu at `{slug}.{BASE_DOMAIN}`. A QR code points to that address. Owners maintain business details, categories, products, pages and appearance at `/yonetim` on the same host. Platform administrators use `/admin` on `BASE_DOMAIN` to manage businesses and subscriptions.

## C4 system context

```mermaid
flowchart LR
    Visitor["Person · Guest"]
    Owner["Person · Business owner"]
    Admin["Person · Platform administrator"]
    System["Software system · Menuvilla"]
    Mail["External system · Configured mail transport"]
    Media["External system · S3-compatible storage, if enabled"]
    Visitor -->|"Scans QR and browses menu and pages"| System
    Owner -->|"Registers and manages a business"| System
    Admin -->|"Manages businesses and plan lifecycle"| System
    System -->|"Sends password reset notifications"| Mail
    System -->|"Stores and reads private media"| Media
```

The guest, owner and administrator access one system through a browser. Mail and optional object storage sit outside the application boundary. QR generation runs inside Menuvilla.

## Architecture at a glance

Menuvilla is a modular monolith. One Laravel application uses host-based routing and one PostgreSQL database with a shared schema. Laravel renders the public menu, published pages and landing page with Blade. React and Inertia provide the stateful owner and platform interfaces. Redis supports the application cache in the supplied Compose configurations. Session state and rate limits use PostgreSQL under the supplied defaults.

| Layer | Repository baseline |
| --- | --- |
| Server | Laravel 13.47.0, Spatie Multitenancy 4.3.1, Inertia Laravel 3.7.0 |
| Browser | React 19.3.1, Inertia React 3.11.0, TypeScript 5.9.3, Tailwind CSS 4.3.5 |
| Assets | Vite Plus 1.4.0, with separate management and public entry points |
| Data and media | PostgreSQL 18, Redis 7, private local media disk or S3-compatible media disk |

Package versions come from the lockfiles. Service major versions come from deployment configuration. [PHP lockfile](../../composer.lock), [npm lockfile](../../package-lock.json), [Vite setup](../../vite.config.ts), [local Compose](../../compose.yaml), [production Compose](../../compose.dokploy.yaml).

## Product specification and current implementation

The original MVP specifies active businesses at registration, a single immutable platform subdomain per business, and tenant-scoped menu, CMS, theme, media and QR capabilities. The current implementation also includes simulated subscription activation, plan limits and a subscription lifecycle. Administrative deactivation and subscription expiration are distinct controls. Expiration may make public content unavailable for tenants with subscription history, subject to the legacy-access rules. The application also localizes interface text in English and Turkish. Tenant-authored menu and page content retains a single stored value per field. [Original MVP specification](../main_spec.md), [subscription lifecycle plan](../subscriptions-phase-10-4.md), [public subscription gate](../../app/Modules/Subscriptions/Services/PublicSubscriptionGate.php), [interface localization](../internationalization.md).

## Where to start

1. Read [Request lifecycle](request-lifecycle.md), then trace `GET /` from [public routes](../../routes/public.php) to [PublicMenuController](../../app/Modules/Menu/Http/Controllers/PublicMenuController.php) and [BusinessMenuReader](../../app/Modules/Menu/BusinessMenuReader.php).
2. Read [Multi-tenancy](multi-tenancy.md) and [Database design](database-design.md) before touching any owner route, model or media path.
3. Compare [owner routes](../../routes/tenant.php) with [base-domain web routes](../../routes/web.php) to see how the application separates the two management surfaces.

| Topic | Documents |
| --- | --- |
| Application structure | [System design](system-design.md), [Architecture decisions](architecture-decisions.md) |
| Public presentation | [Theme engine](theme-engine.md), [Caching strategy](caching-strategy.md) |
| Operations | [Docker](../deployment/docker.md), [Production](../deployment/production.md), [Configuration](../deployment/configuration.md), [Backup and restore](../deployment/backup-restore.md) |
| Engineering | [Security](../engineering/security.md), [Testing](../engineering/testing.md), [Performance](../engineering/performance.md), [Benchmarks](../engineering/benchmarks.md) |
