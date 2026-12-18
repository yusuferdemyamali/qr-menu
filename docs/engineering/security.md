# Security

The browser and the deployment proxy are separate trust boundaries. The request host selects a candidate tenant. Session and authorization checks decide who can manage it. Application queries, storage ownership, and database constraints each enforce part of the isolation.

## Trust boundaries

```mermaid
flowchart TB
    Visitor["Anonymous visitor"]
    Owner["Tenant owner browser"]
    Admin["Platform administrator browser"]
    Edge["Controlled reverse proxy<br/>TLS and forwarded headers"]
    subgraph App["Laravel application boundary"]
        Host["Host validation and tenant context"]
        Public["Public visibility and entitlement checks"]
        Tenant["Tenant session, role, and ownership checks"]
        Platform["Base-host platform role check"]
    end
    subgraph Data["Private data boundaries"]
        DB[("PostgreSQL<br/>Shared schema")]
        Cache[("Redis<br/>Scoped rendition keys")]
        Media[("Private media disk or bucket")]
    end
    Visitor -->|"Public host request"| Edge
    Owner -->|"Host-only tenant session"| Edge
    Admin -->|"Host-only base session"| Edge
    Edge -->|"Original host and trusted proxy headers"| Host
    Host -->|"Anonymous read route"| Public
    Host -->|"Tenant management route"| Tenant
    Host -->|"Base admin route"| Platform
    Public -->|"Scoped rows and publication state"| DB
    Public -->|"Authorized rendition reads"| Cache
    Public -->|"Owned media path"| Media
    Tenant -->|"Scoped reads and writes"| DB
    Tenant -->|"Owned media writes"| Media
    Platform -->|"Explicit cross-business admin operations"| DB
```

The application is the access boundary for tenant media even when deployed with an object store. Laravel sees an HTTP request after TLS termination in the documented Dokploy topology. [Production topology](../deployment/production.md).

## Identity, authorization, and isolation

- Registration creates a tenant and its sole owner in one transaction. Tenant login resolves the authenticated owner within the current tenant. The password broker checks tenant ownership for resets. A separate CLI command creates platform admins and reads the password from hidden interactive input. Registration and reset require at least 12 characters. [Registration](../../app/Modules/Auth/Http/Controllers/RegistrationController.php), [tenant login](../../app/Modules/Auth/Http/Controllers/TenantLoginController.php), [password reset](../../app/Modules/Auth/Http/Controllers/TenantPasswordResetController.php), [admin creation](../../app/Console/Commands/CreatePlatformAdmin.php).
- Owner-only routes require an owner whose tenant matches the current host and whose session tenant marker agrees when present. Platform routes require a platform admin without a tenant and execute only on the base domain. The protected groups use Laravel's `AuthenticateSession` to invalidate sessions after relevant password state changes. [Owner middleware](../../app/Modules/Auth/Http/Middleware/RequiresTenantOwner.php), [admin middleware](../../app/Modules/PlatformAdmin/Http/Middleware/RequiresPlatformAdmin.php), [route definitions](../../routes/tenant.php), [session revocation test](../../tests/Feature/Hardening/SessionRevocationTest.php).
- Public reads still enforce tenant, publication, and applicable subscription gates. Tenant binding and model scopes fail closed on foreign rows. Composite foreign keys protect product/category and block/page associations from crossing tenants. See [multi-tenancy](../architecture/multi-tenancy.md) for the full isolation contract. [Menu isolation](../../tests/Feature/Menu/MenuIsolationTest.php), [page isolation](../../tests/Feature/Pages/PageIsolationTest.php), [admin isolation](../../tests/Feature/PlatformAdmin/AdminIsolationTest.php).

## Host, session, and request controls

- `ResolveTenantHost` accepts the configured base host or a single valid tenant label, rejects unknown hosts and tenants, and stops an inactive tenant before route middleware. Trusted proxy config only accepts explicit process environment IPs/CIDRs. When configured, proxy handling runs before tenant resolution. Treat any permitted proxy as part of the trust boundary. [Host parser](../../app/Modules/Tenancy/TenantFinder/HostTenantFinder.php), [proxy parser](../../app/Shared/Http/TrustedProxyParser.php), [middleware configuration](../../bootstrap/app.php), [trusted proxy tests](../../tests/Feature/Hardening/TrustedProxyKernelTest.php).
- Laravel sessions persist in PostgreSQL in the standard runtime. The app enforces host-only cookies and forces Secure in production. Defaults are HttpOnly and SameSite=Lax. The web stack encrypts cookies with a short exception list for UI preferences. Session checks also reject the wrong role or tenant if a cookie is replayed on a different host. [Session configuration](../../config/session.php), [session cookie tests](../../tests/Feature/Hardening/SessionCookieTest.php), [root isolation tests](../../tests/Feature/Tenancy/RootSessionIsolationTest.php).
- The web middleware enforces Laravel request forgery protection. The locale form uses an extra matching token/cookie path for stateless visitors and cannot promote its token to the session-wide CSRF credential. [CSRF middleware](../../app/Http/Middleware/PreventRequestForgery.php), [public token issuer](../../app/Http/Middleware/IssuePublicFormToken.php), [CSRF tests](../../tests/Feature/Hardening/CsrfTest.php).
- Named throttles protect signup, business lookup, login, reset, public requests, and subscription mutations. Tenant buckets add the tenant identity to the client IP where applicable. The default database limiter continues to enforce limits during a Redis outage. [Limiter definitions](../../app/Providers/AppServiceProvider.php), [cache config](../../config/cache.php), [outage regression](../../tests/Feature/Reliability/RedisOutageRateLimitTest.php).

## Input, rendering, and file handling

- Controllers validate server-side input types, ranges, and permitted values. Eloquent and query builder calls bind request values in the documented application flows. Fixed migration SQL defines schema constraints. Changes that add dynamic SQL still need review. [Registration validation](../../app/Modules/Auth/Http/Controllers/RegistrationController.php), [product validation](../../app/Modules/Menu/Http/Controllers/MenuProductController.php), [menu integrity tests](../../tests/Feature/Menu/MenuIntegrityTest.php).
- Blade escapes stored text in the public menu. The CMS uses structured heading, text, image and gallery blocks. The theme settings use controlled keys and color inputs. Tenant-entered executable HTML, JavaScript, and CSS are outside those contracts. [Public menu escaping test](../../tests/Feature/Menu/PublicMenuTest.php), [block normalization](../../app/Modules/Pages/PageBlockData.php), [theme settings](../../app/Modules/Themes/ThemeSettings.php).
- Upload paths come from server-owned tenant prefixes and UUIDs. Upload controllers check image contents, extension, size, and dimensions. They accept JPEG, PNG, and WebP. Image paths must pass ownership checks before reads/deletes. A public product image also requires a visible product and category. Owner media can include unpublished content after authorization. [Shared storage](../../app/Shared/Media/TenantMediaStorage.php), [media routes](../../routes/media.php), [media access tests](../../tests/Feature/Media/PublicMediaDeliveryTest.php).
- Media replies add `nosniff` and revalidate cached public representations through the app. Cached renditions use tenant-owned paths and are read only after resource access is checked. See [caching strategy](../architecture/caching-strategy.md). [Media headers](../../app/Shared/Media/MediaResponse.php).

## Headers, secrets, and residual risks

The security header middleware applies CSP, framing policy, permissions/referrer policy, and HSTS on production HTTPS where it runs. Management has an inline script allowance and public styling allows inline CSS. The owner preview is a same-origin frame. Responses rendered before that middleware, and static assets handled by Caddy, are outside its coverage. [SecurityHeaders](../../app/Http/Middleware/SecurityHeaders.php), [global order](../../bootstrap/app.php), [security header tests](../../tests/Feature/Hardening/SecurityHeadersTest.php).

PostgreSQL isolation relies on application scoping. The migrations do not enable row-level security. A privileged database connection can see the shared schema. Docker and host operators also have access to sensitive runtime config. The Dokploy Redis service passes its password in Redis startup arguments, so treat container metadata as sensitive. Login uses passwords without a second-factor challenge. [Database design](../architecture/database-design.md), [Dokploy environment](../../compose.dokploy.yaml), [auth routes](../../routes/web.php).

Route binding can return 404 before the owner guard runs. On a protected route with model binding, an anonymous caller could see a different status for an existing in-tenant ID, which reaches the login redirect. This is an inference from middleware order. It does not expose row content. [Request lifecycle](../architecture/request-lifecycle.md), [route definitions](../../routes/tenant.php), [binding setup](../../app/Providers/AppServiceProvider.php).

Keep strong credentials, production debug disabled, the app key stable and protected, and object storage private. Verify host forwarding, secure cookies, origin access, and proxy caching in the target environment. Application visibility changes cannot recall content already downloaded by a visitor. See [configuration](../deployment/configuration.md) and [production verification](../deployment/production.md#deployment-verification).
