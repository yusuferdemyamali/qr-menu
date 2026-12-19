# Testing

The backend uses PHPUnit 12.5 with Laravel's HTTP and database test helpers. The [Composer lockfile](../../composer.lock) pins PHPUnit to 12.5.43. Pint checks PHP style, Larastan/PHPStan performs static analysis, and Vite Plus and TypeScript check the frontend. [Composer scripts](../../composer.json), [npm scripts](../../package.json), [PHPUnit suites](../../phpunit.xml).

## Test layout and coverage

| Area | Locations | What to start with |
| --- | --- | --- |
| Unit | [tests/Unit](../../tests/Unit) | Framework-independent tests. The current directory contains the basic example test. |
| HTTP feature and integration | [tests/Feature](../../tests/Feature) | Exercise Laravel routes, middleware, rendering, and PostgreSQL constraints. |
| Tenant and authorization | [TenantIsolationTest](../../tests/Feature/Tenancy/TenantIsolationTest.php), [MenuIsolationTest](../../tests/Feature/Menu/MenuIsolationTest.php), [PageIsolationTest](../../tests/Feature/Pages/PageIsolationTest.php), [AdminIsolationTest](../../tests/Feature/PlatformAdmin/AdminIsolationTest.php), [SubscriptionIsolationTest](../../tests/Feature/Subscriptions/SubscriptionIsolationTest.php) | Foreign-host sessions, record IDs, associations, and role boundaries. |
| Public menu and pages | [PublicMenuTest](../../tests/Feature/Menu/PublicMenuTest.php), [PublicPageTest](../../tests/Feature/Pages/PublicPageTest.php), [PublicMediaDeliveryTest](../../tests/Feature/Media/PublicMediaDeliveryTest.php) | Blade data/rendering, visibility, escaping, and gated image responses. |
| Theme engine | [ThemeRegistryTest](../../tests/Feature/Themes/ThemeRegistryTest.php), [ThemeRenderTest](../../tests/Feature/Themes/ThemeRenderTest.php), [ThemePreviewTest](../../tests/Feature/Themes/ThemePreviewTest.php), [ThemePreviewDemoTest](../../tests/Feature/Themes/ThemePreviewDemoTest.php) | Theme keys, markup, owner previews, and empty-menu preview behavior. |
| Infrastructure behavior | [Hardening tests](../../tests/Feature/Hardening), [reliability tests](../../tests/Feature/Reliability), [RedisSmokeTest](../../tests/Feature/RedisSmokeTest.php) | Cache behavior, security headers, outage behavior, and a real Redis connectivity check. |
| Browser smoke test | [product-details.mjs](../../tests/Browser/product-details.mjs) | Separate Playwright/Chromium script for local owner flows and public product details across themes, including mobile and JavaScript-disabled views. |

## PostgreSQL fixtures and isolation

Start the documented local services before running the suite. `phpunit.xml` forces PostgreSQL, `qrmenu_test`, testing mode, and an empty database URL. Most tests use array sessions, cache, and mail, with a synchronous queue. Feature helpers typically use `RefreshDatabase`. The base test class checks raw and resolved database configuration before a refresh can happen. Keep the endpoint on your disposable local services. [Test guard](../../tests/TestCase.php), [guard regressions](../../tests/Feature/TestEnvironmentGuardTest.php), [development services](../../scripts/dev-services.sh).

Use [factories](../../database/factories) for tenants, users, categories, and products. The [tenant request helper](../../tests/Feature/Tenancy/MakesTenantRequests.php) creates business/owner pairs and generates valid hosts from test config. Use [subscription helpers](../../tests/Support/ActivatesSubscriptions.php) where fixtures need a plan. The [default seeder](../../database/seeders/DatabaseSeeder.php) creates no accounts. The [demo seeder](../../database/seeders/MenuvillaDemoSeeder.php) is opt-in, and the [plan seeder](../../database/seeders/SubscriptionPlansSeeder.php) synchronizes the code-owned plan catalog.

## Run locally and in CI

With locked dependencies installed and local services ready, run focused tests first.

```sh
bash scripts/dev-services.sh
php artisan test --filter=TenantIsolationTest
php artisan test --filter=ThemePreviewTest
npm run build
composer ci:check
```

`composer ci:check` runs `npm run check`, `npm run types:check`, and `composer test`. The backend script clears cached config, checks formatting, runs PHPStan with a 1 GB limit, and runs `php artisan test`. The [CI workflow](../../.github/workflows/tests.yml) starts PostgreSQL 18 and Redis 7, installs locked dependencies, generates a test key, migrates the test database, builds production assets, and runs the same checks. CI does not publish a coverage percentage.

The browser script targets a disposable **HTTP** app on a `.localhost` hostname. It selects Turkish through the UI, creates synthetic businesses, and activates a simulated Premium plan before testing theme controls. The CI job provisions a separate `qrmenu_browser` database and runs the browser suite with the Chromium build matched to the locked Playwright version.

For local use, prepare an empty disposable PostgreSQL database and a separate checkout. Set the checkout's `DB_DATABASE` to that database, `APP_URL` to the loopback server's base-domain URL including its port, and `SUBSCRIPTION_ACTIVATION_MODE=simulated`. Generate a local app key and build assets using the [local development guide](../README.md#local-development). Then run these commands and leave the server running.

```sh
php artisan migrate
php artisan db:seed --class=SubscriptionPlansSeeder
php artisan serve --no-reload --host=127.0.0.1 --port=8000
```

Run the browser test from a second terminal.

```sh
npm exec -- playwright install --only-shell chromium
BROWSER_BASE_URL=http://qrmenu.localhost:8000 npm run test:browser
```

On Linux, use Playwright's `--with-deps` option if browser system libraries are missing. The script leaves its synthetic businesses in the disposable database. Live SMTP, object storage, wildcard TLS, and real-phone QR scanning have separate verification steps.

## Add a regression test

Place it with the relevant feature tests. Use the real route and generated host, set up the minimum records with factories, and assert both HTTP behavior and persisted state after writes. For isolation, create two tenants, authorize on only the intended host, and assert the foreign request cannot read or alter any records. Use fake storage or mail when testing application behavior without an external service. To test host routing, exercise the app's actual HTTP middleware. For CSRF assertions, follow the dedicated regression setup because Laravel bypasses some token checks in ordinary test mode. [Suggested examples](../../tests/Feature/Menu/MenuIsolationTest.php), [CSRF regression](../../tests/Feature/Hardening/CsrfTest.php).
