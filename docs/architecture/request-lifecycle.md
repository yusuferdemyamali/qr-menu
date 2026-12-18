# HTTP request lifecycle

Laravel boots providers before it runs global middleware. On classic HTTP boot, Spatie can look up a tenant from the initial host and make it current. The app prepends proxy processing when explicit trusted IPs or CIDRs are configured. `ResolveTenantHost` then clears provisional context, sets an initial locale for early errors and revalidates the effective host, including the tenant's active state. Laravel selects the route group after this check and before route-level sessions or bindings. See the tenant-resolution sequence for the possible duplicate lookup and the difference in PHPUnit. [HTTP bootstrap](../../bootstrap/app.php), [Tenant resolution middleware](../../app/Modules/Tenancy/Http/Middleware/ResolveTenantHost.php), [Multi-tenancy](multi-tenancy.md#tenant-resolution-sequence).

## Public menu request

```mermaid
flowchart TD
    Incoming["GET / on a tenant host"]
    Boot["Laravel provider boot · Spatie may look up initial tenant"]
    Proxy["Apply configured proxy trust"]
    Resolve{"Clear provisional context, validate effective host and look up slug"}
    Invalid["404 · Invalid or unknown host"]
    Inactive["503 · Inactive tenant"]
    Public["Activate context and select public menu route"]
    Cookies["Decrypt cookies and queue response cookies"]
    Limit{"Tenant plus IP throttle"}
    Rate["429 · Rate limit exceeded"]
    Bind["SubstituteBindings, then appearance and public locale"]
    Preloads["Asset preload headers middleware and public form token"]
    Gate{"PublicMenuController checks subscription availability"}
    Expired["503 · Public access unavailable"]
    Read["Read menu data, page navigation and entitled theme"]
    Blade["Render public.menu through the shared Blade theme"]
    Done["HTML response · Clear tenant context"]
    Incoming --> Boot --> Proxy --> Resolve
    Resolve -->|"Invalid or unknown"| Invalid
    Resolve -->|"Known and inactive"| Inactive
    Resolve -->|"Known and active"| Public
    Public --> Cookies --> Limit
    Limit -->|"Exceeded"| Rate
    Limit -->|"Allowed"| Bind
    Bind --> Preloads --> Gate
    Gate -->|"Expired where applicable"| Expired
    Gate -->|"Available"| Read --> Blade --> Done
```

The diagram includes provider boot and follows inbound order for relevant middleware. Cookie handling includes a root-only replay check that passes through on a tenant host. Laravel's route middleware priority moves the throttle ahead of `SubstituteBindings`. Response headers, cookies and cleanup apply while unwinding the middleware stack. [HTTP bootstrap](../../bootstrap/app.php), [Public routes](../../routes/public.php), [Throttle definitions](../../app/Providers/AppServiceProvider.php).

The public menu requires no authentication and does not start an owner session. The controller checks public subscription availability. The renderer reads the tenant's visible categories and products, published page links and resolved theme settings. PostgreSQL provides menu data on each request. Subscription lookups may reuse a memoized row inside the same request. There is no shared HTML or menu-data cache. Media fetches come later through their own public routes and follow a different cache policy. [PublicMenuController](../../app/Modules/Menu/Http/Controllers/PublicMenuController.php), [MenuThemeRenderer](../../app/Modules/Themes/MenuThemeRenderer.php), [Caching strategy](caching-strategy.md).

## Tenant administration request

1. A request to `{slug}.{BASE_DOMAIN}/yonetim` reaches an active tenant through the global host resolver. Tenant login and password-reset entry points have guest middleware. Protected owner routes use the session-backed `web` stack.
2. Cookies are decrypted and Laravel starts the session. The CSRF middleware checks mutating requests. `AuthenticateSession` revokes stale authenticated sessions. The route priority places it before `SubstituteBindings`. The explicit bindings resolve menu and CMS IDs in the current tenant. Appearance, locale and Inertia sharing run in the web group. `RequiresTenantOwner` then checks the authenticated owner's role, tenant ID and session marker.
3. The controller reads scoped data or validates and applies a change. Entitlement checks and tenant-specific quota checks apply where implemented. For example the menu management controller reads categories with product counts. Inertia returns the management page. Other routes may return JSON, redirects or files. The appearance preview route renders Blade inside the owner panel.
4. Guests, invalid owners and stale sessions on protected routes are redirected to that tenant's login. A missing or foreign bound ID may produce 404 before the custom owner guard. The public subscription expiration gate is separate and does not wrap owner routes.

[Tenant routes](../../routes/tenant.php), [Owner guard](../../app/Modules/Auth/Http/Middleware/RequiresTenantOwner.php), [Menu management controller](../../app/Modules/Menu/Http/Controllers/MenuController.php), [Preview controller](../../app/Modules/Themes/Http/Controllers/ThemePreviewController.php).

## Central platform request

1. The exact base domain resolves to root scope with no current tenant. Landing and `/demo` use the public stack. A root public request with a valid encrypted session cookie can start the session to purge a foreign tenant identity. Anonymous public requests skip that branch.
2. Registration, business lookup and platform administration use the web stack. Root session hygiene clears replayed tenant identities before `SetLocale` and Inertia sharing. State-changing requests use CSRF protection. Platform login has its own throttle.
3. Protected `/admin` routes use stale-session revocation and require a platform administrator with a null tenant ID. Controllers deliberately query the central tenant catalog or operate on an explicitly selected business. Platform-admin access does not publish a tenant context or sign the caller into the owner's panel. A failed role check redirects to `/admin/giris`. Admin pages render through Inertia and PostgreSQL supplies business data. These reads do not use the public rendition cache.
4. `/locale` is a separate web route on either accepted host. In addition to normal session CSRF it accepts a scoped double-submit token issued by public HTML. Health probes run outside the web group. The global host guard still applies.

[Base-domain web routes](../../routes/web.php), [Public routes](../../routes/public.php), [Root public session hygiene](../../app/Http/Middleware/PurgeForeignRootSessionOnPublic.php), [Platform guard](../../app/Modules/PlatformAdmin/Http/Middleware/RequiresPlatformAdmin.php), [Admin business controller](../../app/Modules/PlatformAdmin/Http/Controllers/AdminBusinessController.php), [HTTP bootstrap](../../bootstrap/app.php).

## Failure responses

| Condition | Result |
| --- | --- |
| Invalid or unrelated host, malformed subdomain or unknown tenant | 404 at the host resolver |
| Inactive tenant | 503 before routing, with `private, no-store` and `noindex` |
| Applicable expired subscription | Neutral 503 on public menu, pages and media |
| Missing, foreign or unpublished resource | 404 where the route binding or public resource check cannot resolve it |
| Rate limit exceeded | 429 |
| Missing valid CSRF credentials on writes | Rejected by request-forgery middleware. Status depends on the check and request. |
| Recognized database or Redis connection failure escaping to the exception handler | Controlled 503 response |

[Host resolver](../../app/Modules/Tenancy/Http/Middleware/ResolveTenantHost.php), [Subscription availability gate](../../app/Modules/Subscriptions/Services/PublicSubscriptionGate.php), [Request-forgery middleware](../../app/Http/Middleware/PreventRequestForgery.php), [Exception handler configuration](../../bootstrap/app.php).
