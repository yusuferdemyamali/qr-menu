# Architecture decision records

These records describe decisions reflected in the specification and current implementation. The alternatives are technical comparisons. The repository does not record whether each alternative was considered when the original decision was made. Accepted status describes the observed design, without assigning a decision date.

## ADR-001 · Why Modular Monolith Instead of Microservices?

- **Status** — Accepted.
- **Context** — Business registration, menu editing, public rendering and administration share data and evolve together.
- **Decision Drivers** — A single deployable, low operational cost, and transactional updates across related data.
- **Considered Alternatives** — A monolith organized only by technical layer, separate services for administration and serving, or independent services per domain.
- **Decision** — Ship one Laravel application with domain modules in `app/Modules`. Run scheduled work from the same image.
- **Rationale** — Direct PHP calls and local transactions suit the current domain and allow the public and administrative contracts to evolve in one release.
- **Positive Consequences** — Shared framework facilities, fewer deployables, and one integration-test environment.
- **Negative Consequences** — A release or overloaded process can affect multiple surfaces. In-process dependencies can accumulate, including the renderer and content relationships.
- **Trade-offs** — Shared releases and process capacity in return for simple transactions and lower coordination overhead.
- **Implementation Evidence** — [Module map](system-design.md), [Laravel bootstrap](../../bootstrap/app.php), [Dokploy Compose](../../compose.dokploy.yaml).
- **Reconsideration Criteria** — Repeated resource contention or separate ownership and release schedules that cannot be managed within the deployment.

## ADR-002 · Why Shared-Schema Multi-Tenancy?

- **Status** — Accepted.
- **Context** — Each business serves content on its own subdomain. The platform manages a central business catalog.
- **Decision Drivers** — One PostgreSQL instance and schema, consistent migrations, tenant ownership, and platform-wide administration.
- **Considered Alternatives** — One schema per tenant, one database per tenant, or a separate installation for each business.
- **Decision** — Store tenants and tenant-owned rows together, using tenant-scoped queries, role checks and relational constraints.
- **Rationale** — Registration can create a tenant and owner in one transaction. Database changes and platform operations can target one schema.
- **Positive Consequences** — No per-tenant schema provisioning. Composite constraints enforce local ownership across content relations.
- **Negative Consequences** — Queries and data exports need explicit scope. Backups and migrations have a larger blast radius, and resource contention is shared.
- **Trade-offs** — Operational simplicity in exchange for less physical isolation and harder tenant-specific recovery.
- **Implementation Evidence** — [Multitenancy configuration](../../config/multitenancy.php), [Registration controller](../../app/Modules/Auth/Http/Controllers/RegistrationController.php), [Database and relationships](database-design.md).
- **Reconsideration Criteria** — Contractual physical separation, data residency needs, disproportionate tenant load, or a recurring need for tenant-specific restores.

## ADR-003 · Why Blade SSR for Public Menus?

- **Status** — Accepted.
- **Context** — Guests commonly arrive from a QR scan on a phone and need readable menu content on first navigation.
- **Decision Drivers** — Server-owned publication rules, limited public JavaScript, a single theme renderer and direct links.
- **Considered Alternatives** — An interactive SPA fed by a menu API, a separate SSR frontend, or static menu generation on publish.
- **Decision** — Render public HTML with Blade and use targeted scripts for interactive details.
- **Rationale** — Laravel can resolve the host, validate content availability and render the menu in one request. The owner preview can use exactly that renderer.
- **Positive Consequences** — The first response contains the menu. No client-side menu fetch or SPA hydration precedes access to that content.
- **Negative Consequences** — Repeated visits incur server data and rendering work. Complex browser state would require more scripting.
- **Trade-offs** — Straightforward public navigation and shared server rendering in exchange for render cost on each visit.
- **Implementation Evidence** — [Public routes](../../routes/public.php), [MenuThemeRenderer](../../app/Modules/Themes/MenuThemeRenderer.php), [Product detail script](../../resources/js/public/product-details.ts), [Public menu tests](../../tests/Feature/Menu/PublicMenuTest.php).
- **Reconsideration Criteria** — Measured rendering cost exceeds capacity under expected traffic, or public interaction flows require substantial client state.

## ADR-004 · Why React and Inertia for the Admin Panel?

- **Status** — Accepted.
- **Context** — Management pages combine editable collections, image uploads, previews and server validation.
- **Decision Drivers** — React components and form state, existing Laravel routing and session auth, and shared backend/frontend releases.
- **Considered Alternatives** — Blade forms with targeted JavaScript, Livewire, or a separate React client and versioned REST or GraphQL API.
- **Decision** — Render management pages as Inertia responses to a React and TypeScript client.
- **Rationale** — The UI can own interactions while Laravel's routes, guards and controllers own permissions, reads and writes.
- **Positive Consequences** — Existing session and CSRF behavior, shared application routes, and server-calculated page props and validation errors.
- **Negative Consequences** — The client still requires a JavaScript build. Some prop contracts are maintained on both sides of the Inertia boundary.
- **Trade-offs** — Rich client interactions and one deployment, with tighter coupling between controller props and the UI than an independent API.
- **Implementation Evidence** — [Inertia middleware](../../app/Http/Middleware/HandleInertiaRequests.php), [Owner routes](../../routes/tenant.php), [React page tree](../../resources/js/pages), [Business settings tests](../../tests/Feature/Business/BusinessSettingsTest.php).
- **Reconsideration Criteria** — A durable public API requirement, independently released clients, or costs from coupled page interfaces.

## ADR-005 · Why PostgreSQL and Redis?

- **Status** — Accepted.
- **Context** — Tenant relationships need durable integrity. Image resizing benefits from reusing derived bytes.
- **Decision Drivers** — Composite foreign keys, indexed case-insensitive identity, partial indexes, JSONB, bounded cache lifetimes, and production service recovery.
- **Considered Alternatives** — Another relational database with equivalent application-side integrity work, optional cache-free operation, or a single database cache for all resources.
- **Decision** — Use PostgreSQL as the source of truth. Use Redis as the application cache under production defaults. Keep session state, throttles and scheduler locks in the database under the supplied deployment configuration.
- **Rationale** — Database-specific constraints protect shared data even outside Eloquent. Redis keeps expendable rendition bytes out of PostgreSQL. Database-backed throttles and locks continue while only Redis is degraded.
- **Positive Consequences** — Strong relational rules, explicit failure modes and a bounded image cache.
- **Negative Consequences** — PostgreSQL-specific migrations limit portability. Redis adds capacity and availability monitoring. Database-backed counters add write traffic.
- **Trade-offs** — Durable coordination and an additional cache service in exchange for extra operations and dependency-specific testing.
- **Implementation Evidence** — [Database configuration](../../config/database.php), [Cache configuration](../../config/cache.php), [Lifecycle partial indexes](../../database/migrations/2026_12_08_100001_create_subscription_lifecycle_tables.php), [Redis outage test](../../tests/Feature/Reliability/RedisOutageRateLimitTest.php).
- **Reconsideration Criteria** — Sustained throttle write load, low rendition hit rate, or new recovery requirements for shared coordination state.

## ADR-006 · How Tenant Isolation Is Enforced

- **Status** — Accepted.
- **Context** — Routable tenant subdomains share storage and execution. Numeric IDs and session cookies can appear on an unintended host.
- **Decision Drivers** — Fail-closed host resolution, independent user authorization, same-tenant references, scoped media and meaningful regression tests.
- **Considered Alternatives** — Manual scoping on every query, PostgreSQL row-level security with a transaction-local tenant context, or physical database isolation.
- **Decision** — Combine trusted-host resolution, Spatie context, tenant-aware model scopes and bindings, role/session guards, scoped media and selected database constraints.
- **Rationale** — Each layer checks the boundary it understands. Host resolution chooses a tenant. Guards check the caller. Constraints reject invalid relationships.
- **Positive Consequences** — Foreign resource IDs fail to bind, cross-host sessions fail authorization, and critical content associations are constrained in PostgreSQL.
- **Negative Consequences** — Shared-database credentials can query across tenants. Raw SQL and bulk operations need deliberate scoping. The middleware order and exception paths add review and test obligations.
- **Trade-offs** — Central control and straightforward platform queries alongside application-level isolation duties across multiple entry points.
- **Implementation Evidence** — [Tenant model scope](../../app/Modules/Tenancy/Concerns/BelongsToTenant.php), [Owner guard](../../app/Modules/Auth/Http/Middleware/RequiresTenantOwner.php), [Product composite FK](../../database/migrations/2026_11_08_000002_create_products_table.php), [Menu isolation tests](../../tests/Feature/Menu/MenuIsolationTest.php).
- **Reconsideration Criteria** — More direct SQL entry points, new internal actors with restricted data access, or a requirement for database-enforced read isolation.

## ADR-007 · Theme Engine Architecture

- **Status** — Accepted.
- **Context** — Businesses need distinct presentation for the same data and a faithful preview.
- **Decision Drivers** — Compatibility of saved keys, safe customization, content portability, and parity between preview and public output.
- **Considered Alternatives** — A separate renderer for each theme, a client-side preview replica, or user-authored templates.
- **Decision** — Keep a code-owned catalog, normalized data contracts, shared Blade entries, and variant layouts and assets. Preview changes pass through the production renderer under owner authorization.
- **Rationale** — Stable settings identify approved layouts and fonts. Server-rendered views can adapt the same data for menus and pages. Stored content stays independent of appearance.
- **Positive Consequences** — Low preview drift, consistent publication behavior, and controlled fields and asset paths.
- **Negative Consequences** — New layouts require a release and updates to multiple code-owned maps. A shared contract can limit theme-specific semantics.
- **Trade-offs** — Controlled variations and predictable rendering in exchange for less customization than a template engine open to tenants.
- **Implementation Evidence** — [ThemeRegistry](../../app/Modules/Themes/ThemeRegistry.php), [MenuThemeRenderer](../../app/Modules/Themes/MenuThemeRenderer.php), [Canonical layout](../../resources/views/themes/layout.blade.php), [Theme preview tests](../../tests/Feature/Themes/ThemePreviewTest.php).
- **Reconsideration Criteria** — More variants routinely require changes to normalized data or the shared shell, or validated product requirements call for controlled new appearance fields.

## ADR-008 · Internationalization Strategy

- **Status** — Accepted for interface localization.
- **Context** — Guests and authenticated users can choose English or Turkish interface text. The original MVP excludes multilingual tenant content.
- **Decision Drivers** — Keep host and QR URLs stable, centralize locale selection, share terminology across Blade and React, and keep public rendering stateless.
- **Considered Alternatives** — Language prefixes, client-owned dictionaries, browser-language negotiation, or localized tenant records with separate publication and fallback rules.
- **Decision** — Resolve one interface locale on the server. English is the default and fallback. Authenticated web requests prefer the user's saved locale, then a host-only cookie. Stateless public requests use the cookie and default. The locale endpoint validates an explicit switch. Inertia gets route-scoped translation props, and Blade uses Laravel's translations directly.
- **Rationale** — Server ownership keeps validation, copy and mail consistent with request locale without tying locale to tenant identity. Scope-limited props avoid sending all dictionaries to every admin page.
- **Positive Consequences** — Stable public links, guest switching without starting a session on ordinary public GETs, and translated server responses.
- **Negative Consequences** — A guest choice is local to its host. Every localized interface feature needs both dictionaries and parity coverage. Tenant data and some business conventions, such as price formatting in TRY, retain a single representation.
- **Trade-offs** — Bilingual application chrome with stable URLs. Language-specific menus, translated authored content and locale-specific content URLs would need a separate model and publication contract. The repository does not implement those capabilities.
- **Implementation Evidence** — [i18n configuration](../../config/i18n.php), [Locale resolution](../../app/Modules/I18n/Locales.php), [Translation scope](../../app/Modules/I18n/TranslationScope.php), [Locale switch](../../app/Http/Controllers/LocaleController.php), [Translation parity test](../../tests/Feature/Locale/TranslationParityTest.php), [Internationalization reference](../internationalization.md).
- **Reconsideration Criteria** — Restaurant demand for independently edited translations, language-specific discovery or recovery from dictionary payload costs.
