# QR Menü SaaS — Coding Agent Instructions

## Project overview

Build a single-repository, modular-monolith QR menu SaaS for restaurants and cafés. The planned stack is Laravel + Inertia/React/TypeScript for tenant administration, Laravel Blade + Tailwind for public menus, PostgreSQL (single database/shared schema), Redis, and Docker/Dokploy. Each business uses `{slug}.{BASE_DOMAIN}`; the base domain hosts registration and platform administration.

**This repository is specification-first.** The supplied materials contain the product specification and phase plans, not verified application source code. Treat framework versions, package manager commands, and file locations as unverified until you inspect the actual repository.

## Sources of truth and task selection

1. Read `docs/main_spec.md` first. It is the authoritative source for MVP scope, behavior, data contracts, security, and acceptance criteria (AC-01–AC-20).
2. Read the supplied specifications in `docs/phases/` for dependencies, then `docs/phase-execution-report.md` for the recorded state. No `qrmenu_phase_plans/` directory was supplied.
3. Implement **only the explicitly requested phase(s)** in `docs/phases/phase-XX-*.md`, sequentially. If no phase is specified, select the earliest pending phase whose prerequisites are complete; initially this is Phase 01. If status and code disagree, inspect and report the discrepancy before proceeding.
4. Phase plans describe implementation, **not additional product requirements**. If a plan contradicts `main_spec.md`, follow `main_spec.md` and report the conflict.
5. Do not start a later phase before the current phase's exit gate is verified, except under the explicit progression exceptions below. Do not pre-create future modules, screens, tables, routes, or placeholders. Parallel work is limited to independent tasks within the active phase.
6. When a phase's acceptance tests and exit gate actually pass, update `docs/phase-execution-report.md` with `COMPLETED` and the test evidence; otherwise record `BLOCKED`/`IN_PROGRESS` and remaining work. Record `MERGED` only after successful local merge verification. Never mark a phase complete from code inspection alone.

Phase sequence: 01 Foundation → 02 Tenancy/Auth → 03 Business/Media → 04 Menu/Products → 05 Themes → 06 Pages/CMS → 07 QR Code → 08 Platform Admin → 09 Hardening/Deploy. Specifications for Phases 01–09 are now supplied. Their presence does not authorize implementation of later phases.

**Authorized Phase 07 → 08 exception (2026-11-22):** The user explicitly permits Phase 08 implementation while Phase 07's real-phone PNG/SVG scanning and correct HTTPS-menu-opening check is deferred until a phone-reachable HTTPS environment exists. Keep that check `NOT_VERIFIED` and Phase 07's manual exit gate `BLOCKED`; the exception permits progression, not a completion claim. Verify Phase 08's actual prerequisites and all Phase 08 tests normally. This exception does not authorize Phase 09, a commit/merge, remote push or deployment. Record actual phone results before claiming Phase 07 or the full MVP complete.

**Authorized Phase 09 progression exception (2026-11-23):** The subsequent user request permits Phase 09 hardening, local verification and deployment configuration/documentation despite the same deferred Phase 07 phone check. Preserve `NOT_VERIFIED` for that check and for real wildcard edge/origin HTTPS until actual evidence exists. Verify all other Phase 09 requirements normally; consult `docs/phase-execution-report.md` for the full AC matrix and remaining gates. This authorization does not include a commit/merge, remote push or live deployment.

## Explicit MVP boundaries

- **Do not implement** payments, subscriptions, plans, quotas, billing, invoices, paid activation, checkout, cart/orders, POS, table-level QR, analytics, staff/multi-branch roles, custom business domains, multilingual content, drag-and-drop editors, or microservices.
- A business becomes active immediately after successful registration; **never** require payment, plan selection, or subscription status.
- Preserve existing working behavior. Avoid unrelated refactoring and speculative dependencies. Prefer the smallest safe change that satisfies the active phase and `main_spec.md`.
- Do not silently change fixed contracts: tenant slug stays immutable; public menu is at tenant `/`; owner dashboard is at tenant `/yonetim`; platform admin is at base-domain `/admin`.

## Before editing or running commands

- Inspect the real repository structure, `README.md`, `composer.json`/lockfile, `package.json`/lockfile, route files, tests, CI, and any existing `AGENTS.md` in affected directories.
- Identify the actual dependency installer, scripts, PHP/Node versions, test environment, and database configuration. Never assume a command or package is installed merely because it appears in a specification.
- Do not reinitialize an existing app or replace established tooling. If the repository is empty, use the active Foundation phase to establish scripts and document the resulting real commands in `README.md`.
- Use the existing formatter and conventions. Do not claim a lint, typecheck, test, or build command ran if it did not.

## Build, test, and verification

The only explicit test command in the supplied phase plans is:

```sh
php artisan test
```

Source: `docs/phases/phase-01-foundation.md`. Run it **only after** the Laravel application and its test environment are actually present. Inspect `package.json` and CI for the frontend build, lint, and typecheck commands; **none is verified by the supplied source files**, so do not invent them here.

**Default completion verification:** run the actual repository test command(s), the verified frontend production build command, and all phase-specific checks listed in the active phase. If any command is unavailable, fails, or depends on a missing service, report `NOT_VERIFIED`/`BLOCKED` with the reason; do not declare the phase `DONE`.

- Add focused feature/integration tests for changed behavior and regressions; use the repository's existing test layout.
- For tenant-related work, test at least two businesses and attempt cross-tenant read/write, route binding, session, and ID-based access.
- For public UI work, verify responsive mobile/desktop and relevant theme states. Do not label an unrun manual or browser check as passed.
- In Phase 09, report every AC-01–AC-20 as `PASS`, `FAIL`, or `NOT_VERIFIED` with actual evidence.

## Architecture and code boundaries

- Maintain **one Laravel app, one deployment, one PostgreSQL shared-schema database**. Tenant-owned records carry server-assigned `tenant_id`; do not create per-tenant databases, apps, or containers.
- Resolve the tenant from a validated/trusted request host against `BASE_DOMAIN`, not from request body, query parameters, or client-provided `tenant_id`. Unknown hosts/tenants are rejected.
- Apply tenant authorization/scoping to reads, writes, relationships, route-model binding, media, cache keys, and queued work (if used). The multitenancy package alone is **not** a data-isolation guarantee.
- Keep platform-admin authorization separate from tenant-owner authorization. No cross-tenant impersonation.
- Render public menus/pages server-side through **Blade**; use **Inertia + React** for management UI. Do not create a separate React replica of the public theme for previews.
- Themes: keep one code-owned ten-theme registry and shared normalized view data. Preserve stored keys `minimal`, `premium`, `cafe`; see [theme collection](docs/theme-collection.md) for mapping and verification.
- Use structured page blocks (`heading`, `text`, `image`, `gallery`), not arbitrary executable HTML/CSS/JS.
- Keep the owner navigation compact, as specified in `main_spec.md`; do not add features or new menu sections for future phases.

## Security and destructive-operation rules

- Enforce authorization and validation on the server, not only in React. Reject cross-tenant category/page/media associations and untrusted theme settings.
- Preserve CSRF, safe session cookies, rate limits, escaping, upload MIME/size/path checks, and proper database constraints.
- Do not read, print, commit, or expose local `.env` files, private keys, tokens, database dumps, or credentials. `.env.example` may document variable names without secrets.
- Do not execute destructive database operations, delete user data, force-reset Git history, push to remote, or deploy without an explicit task requiring it and a reviewed safe procedure.
- Never store sensitive information in logs, screenshots, test fixtures, or phase reports.

## Required end-of-phase report

Report: active phase and status; implemented scope; changed files/migrations; exact commands executed and their results; manual checks; applicable AC references; tenant/security regression checks; remaining issues; and whether the phase exit gate is satisfied. Update `docs/phase-execution-report.md` only to reflect verified reality. The current request authorizes Phase 09 implementation/local verification and deployment preparation under the progression exception above. Obtain separate authorization for commit/merge, remote push or live deployment; consult the report for verified prior-phase status.

## Verified Foundation tooling

- PHP requirement: `^8.4.1` (locked Symfony dependencies); locally verified PHP 8.5.12, Composer 2.11.1, Node 26.12.1, npm 12.2.1. CI targets PHP 8.5 / Node 26.
- Install locked dependencies with `composer install --no-interaction --prefer-dist` and `npm ci --allow-remote=all`. See README for safe first-time environment/key setup.
- Start isolated PostgreSQL 18 / Redis 7 local services with `bash scripts/dev-services.sh` (rootless Podman); no production or user databases are managed by this script.
- Backend checks: `composer validate --strict`, `composer check-platform-reqs`, `composer test` (configuration clear, Pint check, PHPStan with 1 GB limit, then `php artisan test`).
- Frontend checks: `npm run check` (format/lint), `npm run types:check`, `npm run build` (Vite Plus production build). Only run `npm run check:fix -- <specific paths>` for intentional formatting changes.
- Tests use PostgreSQL `qrmenu_test`, forced testing configuration and a pre-refresh database safety guard. Never substitute SQLite or aim test refreshes at development/production data. Redis connectivity has a dedicated smoke test.
- `docs/phase-execution-report.md` owns phase status, review evidence and local Git merge references; do not create a competing legacy tracker.
