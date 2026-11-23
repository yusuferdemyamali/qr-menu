# QR Menü

Single-repository QR menu application for restaurants and cafés. One Laravel application, one PostgreSQL shared-schema database, and Redis. Management uses Inertia/React; the basic public menu uses server-rendered Blade.

## Scope and progress

Read `docs/main_spec.md`, the active specification in `docs/phases/`, and `docs/phase-execution-report.md` before making changes. Phases 01–06 are merged, including pages and structured content blocks. Phase 07 QR code is also merged into local `main`, with passing automated/browser/decoder checks and a clean review; its real-phone exit gate remains unverified. Phase 08 root-domain platform administration and business activation controls are merged into local `main` after a clean review-fix-loop and successful merged-code checks. The user explicitly permitted this progression while deferring the phone check. Evidence and outstanding gates are recorded in the execution report; no full-MVP or production-readiness claim is made.

Payments, subscriptions, billing, orders, analytics, staff accounts, custom domains, and per-tenant deployments are not part of this MVP. Production deployment is not delivered by these phases.

## Toolchain

The initial application derives from the official `laravel/react-starter-kit` at commit `360a762f27bee98798557de16e1c1e78eed61116`. Dependency locks are committed; use `composer install` and `npm ci`, not fresh dependency resolution.

| Dependency | Locked version |
| --- | --- |
| Laravel / Inertia Laravel | 13.40.0 / 3.7.0 |
| React / Inertia React | 19.3.1 / 3.11.0 |
| Tailwind / TypeScript | 4.3.5 / 5.9.3 |
| Vite Plus / Predis | 1.4.0 / 3.7.1 |

Initial local validation environment: PHP 8.5.12 with `pdo_pgsql`, Composer 2.11.1, Node 26.12.1, npm 12.2.1, rootless Podman. The PHP Redis extension is unnecessary because the configured client is Predis. PostgreSQL is required; SQLite is not the test substitute.

The locked Symfony dependencies require PHP **8.4.1 or newer**; the original starter's PHP 8.3 minimum is insufficient for this lockfile. Use PHP 8.5 and Node 26 to match the validated local environment and project CI configuration.

## Local setup

1. Start the isolated local services. This script uses Podman, preserves existing project volumes, and creates the test database only when missing:

   ```sh
   bash scripts/dev-services.sh
   ```

2. Install the locked dependencies:

   ```sh
   composer install --no-interaction --prefer-dist
   npm ci --allow-remote=all
   ```

   npm 12 blocks remote optional packages by default; the explicit flag permits the locked frontend dependencies. The starter's `.npmrc` disables install lifecycle scripts.

3. Create local configuration only if it does not exist. Never regenerate the key of an existing installation as a routine setup step:

   ```sh
   if [ ! -f .env ]; then
       cp .env.example .env
       php artisan key:generate --quiet
   fi
   php artisan migrate
   npm run build
   ```

4. Run the app on loopback:

   ```sh
   php artisan serve --host=127.0.0.1 --port=8000
   ```

   Open `http://qrmenu.localhost:8000`. For asset hot reload, run `npm run dev` in another terminal. If your browser does not resolve `*.localhost` to loopback, add the specific development hosts to your local resolver; do not change public DNS. Tenant hosts are introduced only by Phase 02.

`compose.yaml` describes the same development services for a Docker-compatible Compose environment. The current machine uses rootless Podman because no Docker daemon is running. Do not delete named volumes or run `compose down -v` to resolve setup errors. No queue worker, Horizon, or application deployment container is started by the service bootstrap.

## Tenant registration and authentication

1. Open `http://qrmenu.localhost:8000/kayit` and register the business name, immutable address slug, owner name, email and password. Slugs are 3–40 lowercase ASCII letters/digits/hyphens, with no leading/trailing hyphen. The displayed normalized address is final. Owner email is globally unique, case-insensitively; passwords require at least 12 characters.
2. Continue at `http://<slug>.qrmenu.localhost:8000/yonetim/giris`. Registration does not create a shared root-domain login session. Alternatively, `/giris` on the base host asks only for the business slug and redirects to that tenant's login.
3. After login, `/yonetim` shows the current business/account. Use **Menü Yönetimi** to manage categories/products, or logout to end the session. Tenant public `/` serves the basic menu without requiring a visitor account or JavaScript.

Unknown hosts, unknown tenants and deep subdomains return 404. Known inactive tenants return a neutral 503 response before public content, owner authentication, management, previews, QR downloads or media are served. Only the validated request host determines the tenant; client `tenant_id`, role or theme input does not grant access. PostgreSQL checks enforce owner/admin role consistency, one owner per tenant and unique slugs. Existing pre-tenancy user rows block the migration instead of being silently promoted or deleted; any such data requires an explicitly reviewed mapping migration.

Password reset starts at tenant `/yonetim/sifremi-unuttum`, and the native Laravel broker validates reset tokens only for that tenant's owner. Configure a real SMTP transport through `MAIL_*` for delivery; `.env.example` uses the non-delivering `array` mailer to avoid writing reset tokens into local logs. Do not use the `log` mailer with real credentials/reset tokens. Automated reset tests use notification fakes and prove token/tenant isolation; external SMTP delivery is not claimed as verified.

Host-only sessions are enforced in code even if `SESSION_DOMAIN` is misconfigured. Trusted proxies default to none. If a deployment needs proxy trust, supply `TRUSTED_PROXIES` as a real process/container environment variable containing explicit trusted addresses, never `*`; proxy/HTTPS production validation belongs to the later deployment phase.

## Business settings and media

Open tenant `/yonetim/isletme-ayarlari` from **İşletme Ayarları**. Edit the display name/description, upload or remove the logo/optional cover, then save. The subdomain stays read-only. Only the business resolved from the current host can be changed; no client-supplied tenant ID, storage path or theme setting is accepted as authority.

- Names: up to 120 characters; descriptions: up to 1000 characters.
- Images: actual JPEG/PNG/WebP content **and** an allowed filename extension; no SVG or executable uploads. Logo limit 2 MB, cover limit 5 MB, both at most 4096×4096 pixels. The stored extension is normalized from the detected MIME type; server validation is authoritative.
- `BUSINESS_MEDIA_DISK=local` stores files privately under `storage/app/private/tenants/<id>/branding/`. For R2, select `s3` and configure the existing `AWS_*` variables; keep the bucket private. No `storage:link` is needed for these files.
- Public image requests use the current tenant host's `/medya/logo` or `/medya/cover`, not a client-controlled path or bucket URL. Unknown tenants and invalid/foreign stored references return 404; inactive tenants return the neutral 503 response. Public viewing does not grant upload/delete access.
- Replacement writes new files before changing the database reference; old owned files are cleaned only after a successful save. Storage/DB failures must not leave broken current references or remove another tenant's files. Failure to clean an old file may leave a harmless orphan for operations review rather than invalidating the new saved image.

The profile reader supplies shared business data to the basic public menu. Media tests use fake storage, including hostile inputs and failure paths. Live R2 access is not a local test prerequisite and is not claimed as verified.

## Categories, products and public menu

1. Open tenant `/yonetim/menu` and create a category. Category names, visibility and order are editable in the same management area as products.
2. Add a product with its category, name and TRY price. Description and image are optional; visibility controls publication, while availability controls the public **Tükendi** label. Prices use plain digits with at most two decimal places and a dot or comma decimal separator, not thousands separators or currency symbols.
3. Open tenant `/` to see the published menu. Hidden categories and their products, and hidden individual products, are excluded. An empty menu shows an honest empty state, never sample products. Ordering changes persist; a category containing products cannot be deleted until those products are moved or removed.

Product images accept JPEG/PNG/WebP up to 2 MB and 4096×4096 pixels. They use private `tenants/<id>/products/` UUID paths on the same configured media disk. Public `/medya/urun/<product-id>` serves only a visible product in a visible category belonging to the current active host; the owner-only management image endpoint also supports editing hidden products. Client-supplied storage paths and tenant IDs are not accepted. Replacement/deletion follows the existing staged-write and post-commit cleanup policy.

Public HTML is prepared through normalized menu data with eager-loaded categories/products and Turkish TRY formatting. It does not hydrate a React copy. No menu cache is introduced, so edits are visible on the next request without cache invalidation.

## Themes and appearance preview

1. Open tenant `/yonetim/gorunum` from **Görünüm**. The **Yayında** badge identifies the saved theme: `minimal` (light list), `premium` (dark card grid), or `cafe` (warm, large-image layout).
2. Select a theme, one of six predefined accent colors, and a system font (`sans`, `serif`, `rounded`). The iframe uses the real Blade menu renderer at the owner-only `/yonetim/gorunum/onizleme`; it shows the current selection without changing the public menu. The theme-defaults button also changes only the unsaved selection.
3. Select **Görünümü kaydet** to publish. Theme changes update only the current business's appearance fields, never category/product content or media. Leaving with unsaved changes requires confirmation.

Themes and view paths are code-owned in `app/Modules/Themes/ThemeRegistry.php`. Colors must match both six-digit HEX syntax and the catalog; fonts cannot be URLs. Invalid saves are rejected; invalid stored values or preview query fields resolve to safe defaults. Public `/` never accepts query-string appearance overrides. Preview responses are private/no-store, noindex and same-origin framed; guests and foreign tenant sessions cannot use them. No migration or external font dependency is needed.

Focused regression command: `php artisan test tests/Feature/Themes`. Browser checks should cover all themes at 390px, 768px and 1440px with empty menus, long unbroken names and missing images; confirm the actual mobile viewport width, not merely the absence of overflow after viewport inflation.

## Pages and structured content

1. Open tenant `/yonetim/sayfalar` and choose **Yeni sayfa**. Enter a title and a lowercase ASCII address (letters, digits, hyphens; at most 60 characters, no leading/trailing hyphen). Addresses are unique within the business; management, authentication, media and other reserved paths are rejected.
2. Add **Başlık**, **Metin**, **Görsel** or **Galeri** blocks. Use the up/down controls to change block or page order. Text is plain text, not an HTML editor; uploaded images use the existing private media disk.
3. Save **Yayınlansın** to make `/{sayfa-adresi}` public. **Navigasyonda gösterilsin** includes a published page in all three themes' navigation. Draft URLs and their public images return 404, including for a signed-in owner. Tenant `/` always remains the separate menu.

The canonical JSON schemas are enforced by `app/Modules/Pages/PageBlockData.php` on writes and checked again on reads. Unknown request/data keys and client-supplied storage paths are rejected. The block type cannot change after creation; replace the block to choose another type.

| Type | Client `data` | Upload |
| --- | --- | --- |
| `heading` | `{text, level}`; nonempty text ≤200, level 2 or 3 (default 2) | None |
| `text` | `{text}`; nonempty text ≤5000 | None |
| `image` | `{alt, caption}`; alt ≤200, optional/null caption ≤300 | `image` |
| `gallery` | `{items: [{alt, caption}]}`; 1–12 ordered items | Matching `images[]` |

Image uploads accept actual JPEG/PNG/WebP content and matching allowed extensions, up to 2 MB and 4096×4096 per file. Only the server adds persisted `path` fields under `tenants/<id>/pages/`. Editing metadata without new files preserves stored images; new gallery files replace the **entire** gallery and must match its metadata-item count. Changing that count requires uploading the replacement set. Replaced/deleted files are cleaned after a successful database transaction and only if no remaining block references them. Failed cleanup can retain an unreferenced private file; it must not break a saved reference.

Public images use `/medya/sayfa/<block-id>/<slot>` and are publication-gated with `no-store`; owner-only image routes also support drafts. Missing images render safely without broken `<img>` elements. Public pages use normalized `PageViewData` and code-owned Blade themes, not a React public renderer. No page/menu cache is used, so title/address/publication/navigation/order edits take effect on the next request without cache invalidation.

Migration: `2026_11_09_000001_create_pages_tables.php` creates `pages` and `page_blocks`, including tenant/slug uniqueness, same-tenant composite foreign key, cascading block deletion and type/order checks. Apply with the existing `php artisan migrate` procedure; never refresh a development/user database. Focused regressions: `php artisan test tests/Feature/Pages tests/Feature/Themes`.

## QR code preview and downloads

Open tenant `/yonetim/qr-kod` from **QR Kod**. The panel shows the menu address and a PNG preview; **PNG indir** and **SVG indir** download locally generated files. Preview and download endpoints require the current host's tenant owner; the encoded menu itself remains public.

The encoded address is always exactly `https://<immutable-slug>.<BASE_DOMAIN>/`, irrespective of the incoming host/query or `APP_URL` scheme/port. Product, theme and page edits do not require reprinting. Local HTTP development ports are intentionally **not** encoded: opening the scanned address requires working DNS and HTTPS for that base domain. Do not turn this into an arbitrary-URL generator to accommodate local development.

Generation uses the already locked `bacon/bacon-qr-code` 3.1.1, promoted to a direct dependency. PHP needs GD with PNG support and XMLWriter (declared platform requirements); no paid QR service, redirect/tracking URL, uploaded SVG or QR-design editor is involved. Outputs are generated on demand without database tables, migrations or persisted QR files.

Focused automated checks: `PATH=/usr/bin:$PATH php artisan test tests/Feature/QrCode`. For independent decoding with existing local tools, run `zbarimg --quiet --raw <download.png>`; rasterize SVG with `rsvg-convert -w 1200 <download.svg> -o <svg-check.png>`, then decode that PNG. These tools are verification aids, not application dependencies. Final acceptance additionally requires a real phone scan opening the correct HTTPS menu; automated decoding does not substitute for that manual gate.

## Platform administration

Platform administrators use the **base domain** `/admin`; guests are directed to `/admin/giris`. Owner credentials cannot sign in there, and platform administrators cannot enter tenant management or edit its content. The platform UI contains only the business list, business details/public-menu link and activation status control.

Provision an administrator from a trusted application-server shell, not a public registration form:

```sh
php artisan platform:admin:create admin@example.com --name="Platform Yöneticisi"
```

The command asks for the password and confirmation using hidden prompts. Use at least 12 characters. There is no password command-line option, default account or public admin registration. Non-interactive execution and an email already assigned to any account are refused; existing owners are never promoted or overwritten. Keep access to this shell restricted.

On a business detail screen, **Pasif yap** stops public menus/pages and owner access, including existing owner sessions, writes, previews, QR and media requests. The tenant host returns a brand-neutral 503 with `no-store` and `noindex`; unknown tenants still return 404. The root platform panel remains available so an administrator can reactivate the business. Status changes preserve the slug, content, theme and media references/files. No tenant menu/page cache is currently used; keep the fresh host/status gate ahead of any cache introduced later. Content already downloaded by a visitor cannot be remotely revoked.

Focused regressions: `php artisan test tests/Feature/PlatformAdmin tests/Feature/Tenancy/InactiveTenantGateTest.php`. No migration or new package is required by this module. Verification results and the deferred Phase 07 phone check remain in `docs/phase-execution-report.md`; that deferred check is not a completed acceptance test.

## Environment and safety

`.env.example` documents configuration; `.env` and secret variants must remain ignored. Never put real credentials in commands committed to this repository, reports, screenshots, or logs. The example database credentials are local-only values for the loopback development services, not production credentials.

- `APP_URL` includes the local scheme/port; `BASE_DOMAIN` is the host without either. The local base host is `qrmenu.localhost`.
- PostgreSQL uses development database `qrmenu_dev` and dedicated disposable test database `qrmenu_test` on loopback port `55432`.
- Redis uses loopback port `56379`; normal automated tests use array cache and synchronous queues, with an explicit real Redis smoke test.
- Local storage is the default. S3-compatible R2 configuration uses the `AWS_*` variables; remote R2 credentials/infrastructure are not required for local tests.
- Sessions must be host-only. Production requires HTTPS, secure cookies, trusted proxy configuration, and secrets supplied externally; no production readiness claim is made here.

## Code boundaries

Use Laravel conventions and PSR-4 `App\\` namespaces. Add `app/Modules/<ActiveModule>/` only when its phase needs real code; do not generate empty modules, future tables, or screens. Public tenant content belongs in Blade, not a separate React preview implementation.

## Validation commands

These scripts exist in the scaffold. Phase evidence and any failures are recorded in `docs/phase-execution-report.md`.

If `php` resolves to an unconfigured local runtime shim, use `PATH=/usr/bin:$PATH` for the commands below; do not change global PHP settings or local environment files just to run the checks. The adversarial subprocess tests explicitly pin their host and absolute request URL, independently of local development hostname overrides.

```sh
composer check-platform-reqs
php artisan test
composer lint:check
composer types:check
npm run check
npm run types:check
npm run build
```

The test database is disposable and strictly separated from development data. Never run tests or destructive migration commands against an existing user/production database. No deployment, remote push, or production migration is part of these instructions.
