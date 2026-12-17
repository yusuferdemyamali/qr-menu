# Interactive admin demo — options analysis

Status: **analysis and recommendation. The read-only `/demo` is implemented on
this branch (uncommitted); no writable demo, sandbox tenant or open admin write
path is implemented.** `GET /demo` lives in `routes/web.php:30` via
`DemoController`, renders the synthetic `ThemeDemoMenu` through the real
`public.menu` Blade, and is covered by `tests/Feature/Showcase/DemoRouteTest.php`.
Owner admin remains auth-only under `/yonetim`, with read-only previews such as
`routes/tenant.php:87`.

## Question

Should the public showcase let visitors try the owner panel interactively, and
if so, which access model is safe enough for a QR-menu SaaS whose entire data
boundary is tenant-scoped?

## Options

| Dimension | (a) Shared public credentials | (b) Read-only showcase (screenshots/video + static read-only page) | (c) Per-visitor sandbox tenant | (d) Ephemeral auto-cleanup sessions |
| --- | --- | --- | --- | --- |
| **Security** | **Unacceptable.** One published password on a real owner account. Anyone can edit/delete demo menu, upload files, probe routes, keep a live authenticated session, brute-force friends, or use it as free storage. Tenant isolation is irrelevant once the credential is public. Revocation breaks every visitor at once. | **Lowest risk.** Static images/video are inert. A read-only server-rendered page (no writes, no auth, synthetic payload) exposes only what is already public. No session, no upload, no CSRF surface. | **Good if correct, catastrophic if not.** Requires a new tenant per visitor and airtight server-side scoping; a single join or cache-key mistake leaks another visitor's session. | **Good, but operationally fragile.** TTL + destroy job must be idempotent under concurrency; failure leaves writable orphans or deletes a live sandbox. |
| **Cost** | Trivial (one tenant). | Trivial (repo bytes, no runtime). | High: one tenant row set + storage quota per visitor, plus DB/cache churn and abuse-driven growth. | Medium-high: same as (c) plus scheduler/worker and cleanup verification. |
| **Ops** | Low effort, high incident load: content vandalism, storage abuse, credential rotation, support "why is the demo broken". | Lowest. Regenerate on UI change; no runtime. | High: provisioning, quotas, monitoring, cleanup, capacity caps, abuse kill switch. | High: TTL job, orphan reconciliation, race handling, alerting. |
| **UX** | Feels "real" but visitors see other people's edits; trust damage when it is defaced; cannot show a curated story. | Good but non-interactive. Best when paired with the 66 s live recording that shows real interactions. Can be upgraded with a static "try it" page later. | Best: real panel, real behaviours. | Close to (c) but slow first load and possible "session expired". |
| **Legal/privacy** | Public credentials + real mailer/storage = abuse vector; no consent story. | No personal data. | Must collect no email; abandoned sandboxes are personal-data-free only if truly synthetic. | Same as (c). |

## Recommendation

**Do not expose open admin write access.** Ship option (b):

1. **Curated stills** from the real `/yonetim` screens (desktop 1440×900, mobile
   390×844) plus the 66 s live recording (storyboard target 75 s) — see
   `storyboard.md` and `asset-manifest.md`.
2. **Read-only `/demo`** on the base domain: real Blade renderer,
   `ThemeDemoMenu`-style synthetic payload, fixed demo business header, **GET
   only, no auth, no session persistence, no uploads, no writes**. Implemented
   stateless on this branch (uncommitted); `?theme=` is allowlisted to registry
   keys. This is the same renderer used by
   `resources/views/public/menu.blade.php`; it is not a second React replica of
   the public theme.
3. If a true interactive sandbox is ever funded, choose (d) over (c): TTL is
   easier to bound than per-visitor permanent tenants, and it can reuse the
   existing tenant model.

Reasons: the demo's purpose is to show capability, not to lend a writable
tenant to the internet. A public write login contradicts the isolation
guarantees the product sells (AC-04/AC-16), creates unbounded storage/abuse
cost, and cannot be made safe by "just hiding the password".

## Mandatory guards if an interactive sandbox is implemented later

These are preconditions, not suggestions. Each needs its own tests before
launch.

1. **Tenant isolation:** tenant resolved server-side from host or an
   unguessable sandbox token; never from request body/query/`tenant_id`.
   Route-model binding and every query scoped; cache keys include tenant.
2. **No platform admin:** `/admin` is unreachable on tenant/sandbox hosts; the
   sandbox principal has no platform role and no impersonation path.
3. **Per-visitor isolation:** unique sandbox per session, cryptographic token,
   no shared credentials, no cross-sandbox IDs, session fixation protection.
4. **No email/password collection:** no registration, no password reset, no
   mailer invocation in demo; synthetic owner identity only. Disable outbound
   mail transport for the demo host.
5. **Upload constraints:** uploads disabled, or hard MIME/extension/size/pixel
   limits, server-generated names, private disk, quota per sandbox, no SVG.
6. **Rate limiting:** sandbox creation and writes per IP/session, global cap,
   login/CSRF protections preserved, abuse kill switch.
7. **Idempotent cleanup:** TTL + scheduled destroy; safe re-runs; DB rows and
   storage objects deleted together; unique sandbox prefix; advisory lock;
   orphan reconciliation; never touches non-sandbox tenants.
8. **Data hygiene:** synthetic dataset only, no real customer photos, no
   harvested emails, noindex + CSP, audit log of creation/destruction.
9. **Failure behavior:** if provisioning fails, fail closed (no partial writable
   tenant); surface a neutral error, not an empty owner panel.

## AC mapping

**Important repo fact:** `docs/main_spec.md` defines **AC-01…AC-20 only**; a
repo-wide grep finds no `AC-31`…`AC-35`. Those IDs are therefore treated here
as **showcase-scope control criteria supplied outside the repository** (the
parent brief), and this mapping states the criterion as used. Reconcile the
wording with the parent spec before claiming compliance; do not cite these IDs
as existing product acceptance criteria.

| ID (showcase scope, provisional) | Criterion as used | Status for this phase | Evidence / justification |
| --- | --- | --- | --- |
| AC-31 | No public write access to owner/platform administration | **COVERED by design** | Recommendation rejects (a); (b) has no write surface; `/demo` is GET-only, stateless and write-free (`routes/web.php:30`, `DemoRouteTest`). |
| AC-32 | Showcase data is synthetic; no real customer data | **COVERED** | `database/seeders/MenuvillaDemoSeeder.php:33-34` (GD placeholders, no external assets), `app/Modules/Themes/ThemeDemoMenu.php:9-20` (never persisted, never mixed with tenant rows; public only through `/demo`), `public/demo-assets/provenance.json` ("hayali menü, gerçek müşteri verisi yok"). |
| AC-33 | Media used in the showcase has traceable provenance/licensing | **COVERED (documentation)** | `public/demo-assets/provenance.json`, `public/landing/approved/*.json`, `public/landing/masa-fotograf.webp.json`, `resources/fonts/theme-collection/*-OFL.txt`; catalogued in `asset-manifest.md`. |
| AC-34 | Showcase assets are reproducible from documented instructions | **PARTIAL** | `scripts/showcase/capture.mjs` and `scripts/showcase/build-assets.py` are present on this branch (uncommitted), and the recipe is documented; CI still has no browser/capture job, so regeneration is local and manual. |
| AC-35 | Interactive demo (if any) is isolated, rate-limited and cleaned up | **NOT APPLICABLE now** | No interactive/writable demo exists; `/demo` is a stateless GET page. Guards 1-9 above are the acceptance conditions that must be met before any writable sandbox implementation. |

Related product criteria (for traceability, not re-scored here):

- **AC-05** (profile/media editable and visible) is the content source for the
  settings screenshots; evidence lives in `docs/phase-execution-report.md`
  (Phase 03, MERGED).
- **AC-16** (tenant isolation at media level) is the boundary any sandbox must
  not weaken.
- **AC-17** (mobile/desktop flows, error states) justifies capturing both
  viewports and a validation-error state.
- **AC-13** (QR opens the correct permanent HTTPS menu) is **not verified by a
  showcase video**; local HTTP captures cannot prove it. Phase 07 remains
  `NOT_VERIFIED` for real-phone scanning per the execution report.
- **AC-18** (Docker/Dokploy HTTPS) is **not applicable** to this local capture
  lane.
