# System design

Menuvilla's deployment unit is one Laravel application. `app/Modules` groups code by responsibility. Modules call one another in process through PHP classes, Eloquent models, and application events. They share a Laravel container, transaction boundaries, a database schema and release cadence. Module boundaries organize code and guide reviews. PHP does not enforce them as separate packages.

## C4 container diagram

```mermaid
flowchart LR
    Phone["Browser · Guest"]
    Console["Browser · Owner or platform administrator"]
    subgraph Deployment["Menuvilla deployment"]
        Edge["Reverse proxy · Deployment-specific routing"]
        App["Web application · Laravel and FrankenPHP"]
        Schedule["Scheduled process · Same application image"]
        PG[("PostgreSQL · Shared relational store")]
        Redis[("Redis · Configured application cache")]
    end
    S3[("Optional private object storage")]
    Mail["Configured mail transport"]
    Phone -->|"HTTPS · Blade HTML, assets and media"| Edge
    Console -->|"HTTPS · Inertia pages and form requests"| Edge
    Edge -->|"Forwards approved hosts"| App
    App -->|"Tenant data, sessions and rate limits"| PG
    App -->|"Rendition cache when configured"| Redis
    App -->|"Read and write private media"| S3
    App -->|"Deliver reset notification"| Mail
    Schedule -->|"Lifecycle work, cache pruning and database locks"| PG
```

This shows the production service topology. The optional object store can be replaced by a local media volume. The scheduler runs separate processes from the same image, and the modules remain part of that application. [Dockerfile](../../Dockerfile), [Dokploy Compose](../../compose.dokploy.yaml), [Console schedules](../../routes/console.php).

## Module dependencies

```mermaid
flowchart LR
    subgraph Modules["Logical modules in one application"]
        Auth[Auth]
        Tenant[Tenancy]
        Business[Business]
        Menu[Menu]
        Pages[Pages]
        Themes[Themes]
        QR[QrCode]
        Admin[PlatformAdmin]
        Sub[Subscriptions]
        I18n[I18n]
        Show[Showcase]
    end
    Media["Shared media"]
    Auth -->|"Resolves tenant and tenant URLs"| Tenant
    Menu -->|"Reads business profile"| Business
    Menu -->|"Public controller selects renderer"| Themes
    Pages -->|"Public controller selects renderer"| Themes
    Themes -->|"Reads normalized menu"| Menu
    Themes -->|"Reads page data and navigation"| Pages
    Themes -->|"Resolves entitlements"| Sub
    Business -->|"Reads or writes tenant profile"| Tenant
    Menu -->|"Loads scoped records"| Tenant
    Pages -->|"Loads scoped records"| Tenant
    QR -->|"Builds canonical tenant URL"| Tenant
    Admin -->|"Reads and updates business status"| Tenant
    Admin -->|"Calls lifecycle services"| Sub
    Sub -->|"Scopes subscriber state"| Tenant
    Sub -->|"Enumerates cache locale variants"| I18n
    Business -->|"Stores branding"| Media
    Menu -->|"Stores and serves product images"| Media
    Pages -->|"Stores and serves block images"| Media
    Show -->|"Uses public menu data shape"| Menu
    Show -->|"Uses theme payload and demo menu"| Themes
```

This diagram selects the dependencies most useful when tracing requests. The two-way arrows around Themes reflect the current controller and reader dependencies. The public controllers call rendering code, and renderers call content readers.

| Module | Responsibility and entry point |
| --- | --- |
| Tenancy | Resolve the request host, manage the current tenant, build canonical URLs and scope content records. [Tenancy](../../app/Modules/Tenancy) |
| Auth | Register tenants and owners, locate a business, and handle tenant login and password reset. [Auth](../../app/Modules/Auth) |
| Business | Edit and read the business profile, logo and cover. [Business](../../app/Modules/Business) |
| Menu | Manage categories and products. Assemble the public menu and serve product images. [Menu](../../app/Modules/Menu) |
| Pages | Validate structured content blocks and publish pages and navigation. [Pages](../../app/Modules/Pages) |
| Themes | Own the catalog, resolve appearance settings and render Blade menus, pages and previews. [Themes](../../app/Modules/Themes) |
| QrCode | Generate PNG and SVG for the canonical public menu URL. [QrCode](../../app/Modules/QrCode) |
| PlatformAdmin | Authenticate platform administrators, inspect businesses, toggle access and manage subscription state. [PlatformAdmin](../../app/Modules/PlatformAdmin) |
| Subscriptions | Resolve plan entitlements and quotas and apply simulated subscription transitions. [Subscriptions](../../app/Modules/Subscriptions) |
| I18n | Resolve the allowed interface locales and scope translations shared with Inertia. [I18n](../../app/Modules/I18n) |
| Showcase | Render a read-only sample menu on the base domain. [Showcase](../../app/Modules/Showcase) |

## Rendering and integration

- **Public.** Controllers shape PostgreSQL data into view data before Blade renders it. Public assets have separate Vite entries. The browser receives HTML and small scripts for specific interactions such as product details. [Public routes](../../routes/public.php), [Public Blade views](../../resources/views/public), [Vite configuration](../../vite.config.ts).
- **Management.** Laravel emits Inertia responses with server-owned page props. React owns layout and form interactions. Laravel owns routes, session state, validation and authorization. [Inertia middleware](../../app/Http/Middleware/HandleInertiaRequests.php), [React pages](../../resources/js/pages), [owner routes](../../routes/tenant.php), [platform routes](../../routes/web.php).
- **Media.** The shared media layer validates tenant paths and wraps private local or S3-compatible storage. Application routes authorize media reads before streaming the result. Multiple application replicas would need shared media access. [Media route definitions](../../routes/media.php), [filesystem configuration](../../config/filesystems.php).

## Scaling and trade-offs

A single deployable keeps feature changes, transactions and releases coordinated. Public and administrative requests share process capacity, so busy public menus and cold image renditions can compete with writes. A Redis cache hit saves rendition work, but tenant lookup and data retrieval still use PostgreSQL. Adding web replicas requires a shared database, media accessible by every replica, identical session and application configuration, and a deliberate scheduler topology. The supplied persistent local media volume is per installation. Cross-host replication, independent per-module deploys and CDN caching of menu HTML are outside the supplied topology. [Caching strategy](caching-strategy.md), [Production](../deployment/production.md), [Performance](../engineering/performance.md).
