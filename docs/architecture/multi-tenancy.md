# Multi-tenancy

Menuvilla uses one PostgreSQL database and one shared schema. Categories, products, pages and page blocks carry `tenant_id`. The tenant also owns its settings and media. The tenant host selects context for the request. An account must independently qualify to administer that context.

## Tenant resolution sequence

```mermaid
sequenceDiagram
    actor Client as Browser
    participant Boot as Laravel provider boot
    participant Proxy as Trusted proxy handling
    participant Resolver as ResolveTenantHost
    participant DB as PostgreSQL
    participant Context as Spatie tenant context
    participant Router as Laravel router
    Client->>Boot: Request with Host
    opt Spatie auto-discovery on classic HTTP boot with a tenant-looking host
        Boot->>DB: HostTenantFinder looks up the initial slug
        DB-->>Boot: Tenant row or no match
        opt Tenant row found
            Boot->>Context: Make provisional tenant current
        end
    end
    Boot->>Proxy: Run global middleware
    Proxy->>Resolver: Effective host after configured proxy trust
    Resolver->>Context: Forget provisional or leftover tenant
    alt Exact base domain
        Resolver->>Router: Mark root scope and continue
        Router-->>Client: Base-domain response
    else Valid single-label tenant host
        Resolver->>DB: Select tenant by slug
        DB-->>Resolver: Tenant row or no match
        alt Unknown tenant
            Resolver-->>Client: 404
        else Inactive tenant
            Resolver-->>Client: 503 with no-store and noindex
        else Active tenant
            Resolver->>Context: Make tenant current
            Resolver->>Router: Mark tenant scope and dispatch
            Router-->>Resolver: Response, or unwind on exception
            Resolver->>Context: Forget tenant in finally
            Resolver-->>Client: Response or rendered error
        end
    else Invalid host
        Resolver-->>Client: 404
    end
```

Laravel boots providers before global middleware. The Spatie lookup shown here can occur before Menuvilla applies its proxy policy. `ResolveTenantHost` clears that context before resolving the effective host, and wraps active tenant dispatch in `try/finally`. [HTTP bootstrap](../../bootstrap/app.php), [ResolveTenantHost](../../app/Modules/Tenancy/Http/Middleware/ResolveTenantHost.php).

## Identification and lifetime

`HostTenantFinder::parse()` lowercases the effective host from `Request::getHost()`, which excludes the port. It accepts the exact configured base domain and a single label beneath it. A tenant slug comes from that label and is looked up in the database. Invalid hosts, deeper subdomains and unknown tenant slugs return 404. Inactive tenants get a neutral 503 before controller, session and binding work. The resolver takes no tenant identifier from request data. [HostTenantFinder](../../app/Modules/Tenancy/TenantFinder/HostTenantFinder.php), [TrustedProxyParser](../../app/Shared/Http/TrustedProxyParser.php).

Spatie provides `makeCurrent()` and `forgetCurrent()`, which the app exposes through `TenantContext`. No database connection, cache prefix or other switch task is configured. The package supplies context. Isolation depends on the query, model, authorization, storage and constraint layers below. [TenantContext](../../app/Modules/Tenancy/TenantContext.php), [Spatie configuration](../../config/multitenancy.php).

On classic, non-console HTTP boot, the auto-discovered Spatie 4.3.1 provider calls `Multitenancy::start()`. Its request configuration calls the registered `HostTenantFinder::findForRequest()`. The finder may query by the initial host and make a matching row current without checking `is_active`. The global proxy and host middleware then use the effective host to establish the context used by routes. An ordinary tenant request can therefore query the tenant table twice, including when both lookups select the same tenant. With the current empty switch-task list and the resolver clearing context before routing, this boot ordering does not by itself establish a tenant data leak. [Composer lockfile](../../composer.lock), [Finder configuration](../../config/multitenancy.php), [HostTenantFinder](../../app/Modules/Tenancy/TenantFinder/HostTenantFinder.php), [ResolveTenantHost](../../app/Modules/Tenancy/Http/Middleware/ResolveTenantHost.php).

## Isolation controls

| Layer | Check |
| --- | --- |
| Identity and sessions | `RequiresTenantOwner` requires a tenant owner whose user row matches the current tenant. Any session tenant marker must also match. Tenant login selects credentials in the current tenant and sets the session marker. Host-only cookies limit routine sharing, and the owner guard rejects replay on another host. The platform guard requires `platform_admin` with a null tenant and a base-domain route. Root session hygiene purges replayed tenant identity. [Tenant owner guard](../../app/Modules/Auth/Http/Middleware/RequiresTenantOwner.php), [Tenant login](../../app/Modules/Auth/Http/Controllers/TenantLoginController.php), [Platform guard](../../app/Modules/PlatformAdmin/Http/Middleware/RequiresPlatformAdmin.php), [Root session hygiene](../../app/Modules/Auth/Http/Middleware/EnsureNoTenantSessionOnRoot.php) |
| Eloquent | `BelongsToTenant` adds a global scope to categories, products, pages and blocks. Queries without context match no rows. Create events stamp the server-side tenant and reject conflicts. Update and delete events check ownership, and model updates cannot reassign the tenant. `User` and `Tenant` are deliberately unscoped. [Model trait](../../app/Modules/Tenancy/Concerns/BelongsToTenant.php), [User](../../app/Models/User.php), [Tenant](../../app/Modules/Tenancy/Models/Tenant.php) |
| Route binding | The application provider registers explicit scoped category, product, page and block bindings, including when routes are cached. Foreign IDs become 404. A block can belong to the correct tenant and the wrong page, so block controllers also test its parent. Binding resolves IDs. Custom role middleware and controllers still decide whether a user may act on the result. [Binding provider](../../app/Providers/AppServiceProvider.php), [Page block controller](../../app/Modules/Pages/Http/Controllers/PageBlockController.php) |
| Validation and constraints | Product writes validate the category ID against the current tenant and recheck it in the transaction. Composite foreign keys prevent crossing tenant boundaries for product-category and block-page relationships even when writes bypass Eloquent. Owner-to-tenant constraints and case-insensitive unique emails support session and reset flows. [Product controller](../../app/Modules/Menu/Http/Controllers/MenuProductController.php), [Database design](database-design.md) |
| Service-level scope | Subscription queries derive identity from a server-selected `Tenant` and query its subscriber relation. Plan and quota decisions run server-side. Tenant deactivation is global. A separate expiry gate applies to public menu and CMS rendering for tenants with applicable subscription history. [Subscription service](../../app/Modules/Subscriptions/Services/SubscriptionService.php), [Public availability gate](../../app/Modules/Subscriptions/Services/PublicSubscriptionGate.php) |
| Media | Originals use private paths under `tenants/{tenantId}/branding/`, `products/` or `pages/` within that tenant prefix. Routes derive the object path from current tenant data and check the path's ownership and resource visibility as appropriate before streaming. [Media paths](../../app/Shared/Media/TenantMediaPath.php), [Media routes](../../routes/media.php) |
| Cache and throttles | Rate limit buckets scope tenant traffic by tenant and IP, adding email for tenant login. Renditions use a hash of the tenant-owned object path, and cached bytes are available only after route checks. Subscription lookup memoization and invalidation are per tenant. [Throttle definitions](../../app/Providers/AppServiceProvider.php), [Caching strategy](caching-strategy.md) |

Laravel role middleware and application services provide authorization for these routes. There is no database row-level security policy in the migrations. Scopes and model events can be bypassed through raw SQL, explicitly unscoped queries and some bulk operations. Review how each new query gets its tenant ID and filters relationships. [Migrations](../../database/migrations), [Security](../engineering/security.md).

## Background work and verification

Tenant-aware queued jobs are opt-in in Spatie configuration. The password-reset notification sends synchronously. Scheduled subscription lifecycle work uses explicit tenant rows, locking and idempotency checks, without an HTTP host or a queued tenant context. [Spatie configuration](../../config/multitenancy.php), [reset notification](../../app/Modules/Auth/Notifications/TenantResetPasswordNotification.php), [lifecycle command](../../app/Modules/Subscriptions/Console/ProcessLifecycleCommand.php).

- Host validation, cross-host sessions and tenant selection are exercised in [Tenancy feature tests](../../tests/Feature/Tenancy) and [Phase02AdversarialTest](../../tests/Feature/Phase02AdversarialTest.php).
- Cross-tenant resource access appears in [MenuIsolationTest](../../tests/Feature/Menu/MenuIsolationTest.php), [PageIsolationTest](../../tests/Feature/Pages/PageIsolationTest.php), [BusinessMediaIsolationTest](../../tests/Feature/Business/BusinessMediaIsolationTest.php) and [SubscriptionIsolationTest](../../tests/Feature/Subscriptions/SubscriptionIsolationTest.php).
- Binding under cached routes and database-level menu integrity have dedicated tests. [CachedRoutesTest](../../tests/Feature/Hardening/CachedRoutesTest.php), [MenuIntegrityTest](../../tests/Feature/Menu/MenuIntegrityTest.php).
- Spatie skips its boot-time request lookup when Laravel reports console mode, as in normal PHPUnit runs. Those feature tests exercise the application middleware but do not measure the preliminary lookup or total tenant queries during classic HTTP boot. [Test configuration](../../phpunit.xml), [Composer lockfile](../../composer.lock).
