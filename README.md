# QR Menü

Single-repository QR menu application for restaurants and cafés. One Laravel application, one PostgreSQL shared-schema database, and Redis. Management uses Inertia/React; public menus will use server-rendered Blade in their authorized phase.

## Scope and progress

Read `docs/main_spec.md`, the active specification in `docs/phases/`, and `docs/phase-execution-report.md` before making changes. The current delivery covers phases 01–03 only, gated sequentially. The execution report records verified completion; this README does not imply that unfinished features are available.

Payments, subscriptions, billing, orders, analytics, staff accounts, custom domains, and per-tenant deployments are not part of this MVP. Production deployment and later menu/theme/page/QR/platform modules are not delivered by Foundation.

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
