# Showcase documentation

Status: **live capture delivered on this branch (uncommitted).**
`scripts/showcase/live-capture.mjs` drives
the real app through a synthetic EN walkthrough (registration → menu → theme →
QR → guest menu), writes 13 stills (12 EN + 1 TR visitor) and assembles a **real
66.0 s screen recording** (H.264, 1920×1080, 30 fps). The animated WebP remains
an EN stills fallback. Reviewed locally via `docs/showcase/preview.html`.

Run the capture lane only against an isolated, synthetic dataset. Never against
development or production data.

## 1. What lives where

| Path | Contents | Status |
| --- | --- | --- |
| `docs/showcase/` | This README, `storyboard.md`, `capture-guide.md`, `asset-manifest.md`, `tool-decision.md`, `admin-demo-analysis.md`, `preview.html` | Docs |
| `docs/assets/raw-en/` | 13 live captures (12 EN + 1 TR visitor) + `shots.json` (locale provenance) + `walkthrough.json` (milestones, video paths) | Originals |
| `docs/assets/raw-tr/` | 10 earlier TR captures, preserved as alternatives | Not used in finals |
| `docs/assets/raw/` | 13 PNGs mirroring `raw-en` under legacy filenames | Finals staging |
| `docs/assets/themes/` | 10 theme WebPs + `theme-showcase.webp` (5×2 grid) | Regenerated from the 6×24 demo menu |
| `docs/assets/branding/` | `banner.png` (1600×600), `social-preview.png` (1280×640), `overview.png` (1600×900), `menu-management.png` (1600×900), `mobile-preview.png` (1200×900) | PIL composites of EN captures |
| `docs/assets/demo/` | `demo.mp4` (1920×1080, 66.0 s live recording), `demo.webp` (EN stills loop) | Real motion capture |
| `docs/assets/ASSET_LOG.json` | 54 files: dimensions, bytes, sha256, method, locale, blockers | Generated |
| `scripts/showcase/live-capture.mjs` | Full live walkthrough + video trigger | Present |
| `scripts/showcase/assemble-video.mjs` | Milestone-anchored edit → 1920×1080 MP4 | Present |
| `scripts/showcase/capture.mjs` | Scenario screenshots (fallback/legacy) | Present |
| `scripts/showcase/build-assets.py` | Rebuilds theme/branding/demo assets + log | Present |
| `scripts/capture-landing-themes.sh` | Landing theme lane | Present |

## 2. Demo datasets (all synthetic)

No real customer data, no customer photos, no production tenant.

| Source | Shape | Persistence | Notes |
| --- | --- | --- | --- |
| `ThemeDemoMenu` (`app/Modules/Themes/ThemeDemoMenu.php`) | **6 categories / 24 products** | **None** — in-memory array | Used by `/demo` and the owner live preview; never written to DB; localized EN/TR copy; some unavailable items for realistic states. |
| `menuvilla:demo` (`database/seeders/MenuvillaDemoSeeder.php`) | 3 categories / 6 products + 2 pages | One tenant, `demo-bistro` | Opt-in and idempotent; no users/passwords; GD placeholders; no external assets. |
| `GET /demo` (`app/Modules/Showcase/DemoShowcase.php`) | Same 6×24 `ThemeDemoMenu` | Stateless GET | Renders the real `public.menu` Blade. No auth, no DB writes, no session mutation. |

`/demo` configuration:

- URL: `http://qrmenu.localhost:8000/demo` on the base domain (`routes/web.php:30`).
- `?theme=<key>` accepts registry keys only (10 themes: `minimal`/Canvas,
  `premium`/Noir, `cafe`/Espresso plus 7 more). Anything else falls back to the
  default; never 500, never touches tenant settings.
- Locale: EN default, TR via the `menuvilla_locale` cookie. **`?locale=` query
  parameters are ignored** (`Locales::resolve()` reads cookie/user only).
- Fixed business header: "Avlu Mutfak", cover `/landing/approved/coffee.webp`.
- Contract test: `tests/Feature/Showcase/DemoRouteTest.php`. Not re-run here.

## 3. Isolated environment

```sh
bash scripts/dev-services.sh
composer install --no-interaction --prefer-dist
npm ci --allow-remote=all
```

Use a **dedicated database** (e.g. `qrmenu_showcase`) and storage root. Do not
reuse `qrmenu_dev`, do not touch production, leave outbound mail disabled. The
capture scripts never edit `.env`; set it up once, manually.

```sh
php artisan migrate --no-interaction
npm run build
```

**Serving on this host:** `qrmenu.localhost` resolves to **`::1` only**
(`getent hosts qrmenu.localhost`). A server bound to `127.0.0.1` is therefore
unreachable from the browser. Serve dual-stack, e.g.
`php artisan serve --host=:: --port=8000` (Linux accepts IPv4-mapped connections
on the IPv6 wildcard), or add explicit `127.0.0.1`/`::1` hosts entries. Verify
both families before capturing:

```sh
curl -6 -sI http://qrmenu.localhost:8000/ | head -1
curl -4 -sI http://qrmenu.localhost:8000/ | head -1
```

Stop the server (`Ctrl-C` or kill the PID) before regenerating; do not stack
multiple listeners on port 8000.

## 4. Capture commands

### 4.1 Live walkthrough (current lane, produces the finals)

```sh
node scripts/showcase/live-capture.mjs --dry-run   # checks Chromium + playwright-core
node scripts/showcase/live-capture.mjs --base-url http://qrmenu.localhost:8000
```

What it does:

- registers **1 synthetic EN tenant** through the real `/kayit` UI with a random
  `harbor-xxxx` slug/email and 16-char password (fictional data only);
- creates 2 categories + 3 products via real dialogs, edits one price, toggles
  one item sold-out, uploads `public/demo-assets/tabak.webp`;
- switches theme + color/font in `/yonetim/gorunum`, verifies the preview iframe;
- downloads QR PNG/SVG and asserts non-empty (files stay in `/tmp`, not shipped);
- captures 13 stills (12 EN across panel/registration/QR + visitor mobile EN and
  TR) at desktop + mobile;
- records context video, writes `raw-en/shots.json` + `walkthrough.json`, then
  calls `assemble-video.mjs` to write `docs/assets/demo/demo.mp4`.

Flags: `--out docs/assets/raw-en`, `--raw docs/assets/raw`,
`--video-dir /tmp/opencode/qrmenu-showcase-video`,
`--video-out docs/assets/demo/demo.mp4`, `--skip-video`.

Hardcoded machine paths at the top of the script (`PW_CORE`, `CHROME_BIN`,
`FONT_BOLD`); update them for another machine rather than installing new npm
deps. It does **not** delete the synthetic tenant afterwards — refresh the
isolated database when done.

EN precondition: `ensureEN()` flips `/locale` through the real UI and asserts
`<html lang="en">`; TR is captured by switching the visitor menu explicitly.
See `capture-guide.md` §7.

### 4.2 Scenario stills (legacy / alternate)

```sh
node scripts/showcase/capture.mjs --help
node scripts/showcase/capture.mjs --list
node scripts/showcase/capture.mjs --dry-run
```

### 4.3 Rebuild derived assets

```sh
python3 scripts/showcase/build-assets.py
python3 scripts/showcase/build-assets.py --check-only
python3 scripts/showcase/build-assets.py --skip-demo   # keep existing demo bytes
bash scripts/capture-landing-themes.sh                 # only if theme visuals changed
```

`build-assets.py` re-verifies `raw-en`/`raw-tr`, copies themes, builds branding
panels, regenerates `demo.webp`, adopts/validates the live MP4, and rewrites
`ASSET_LOG.json`.

## 5. Viewports and device scale

| Bucket | Capture | File size | DSF |
| --- | --- | --- | --- |
| Desktop | 1440×900 | 1440×900 | 1 |
| Mobile | 390×844 | 780×1688 | 2 |

The old 1440×1000 legacy captures survive only in `docs/assets/raw-tr/`. Do not
mix them into EN finals. 1920×1080 is only the video canvas.

## 6. Video

`assemble-video.mjs` cuts milestone-anchored windows from two live context
recordings (desktop 1440×900 + mobile 390×844@2x), inserts three EN title cards
(Forest `#18251C`, Lime `#C5F36B`, DejaVu Sans Bold) and encodes:

- H.264, **1920×1080**, **30 fps**, yuv420p, faststart, CRF 20 per clip;
- **66.0 s** (ffprobe), silent, no audio;
- milestones in `raw-en/walkthrough.json`: registration, menu edits, theme save,
  QR, guest EN/TR.

The MP4 is adopted only after `build-assets.py` re-probes codec/size/fps and
duration (60-90 s); otherwise it rebuilds an honest EN stills slideshow and
records a blocker. Current run: live MP4 adopted.

## 7. Local review

Open `docs/showcase/preview.html` directly (`file://`) — relative links only, no
app routes. Shows banner/social, overview panels, mobile preview, theme grid,
video, and raw EN captures with file captions.

## 8. Regeneration workflow

1. Refresh the isolated DB / stop stale tenants.
2. Start the dual-stack server; verify `curl -6` and `curl -4`.
3. Run `node scripts/showcase/live-capture.mjs`.
4. Run `python3 scripts/showcase/build-assets.py` (adopts + validates video).
5. Run `bash scripts/capture-landing-themes.sh` only if themes changed.
6. Review `docs/showcase/preview.html`; update `asset-manifest.md` if the file
   set changed.
7. Commit raw + derived + `ASSET_LOG.json` together; never hand-edit binaries.

## 9. Brand tokens

Canonical source: `docs/brand-guidelines.md`.

| Token | Value | Use |
| --- | --- | --- |
| Forest | `#18251C` | Text, dark surfaces, video cards |
| Lime | `#C5F36B` | Accent/CTA only, never body text |
| Ivory | `#F7F8F2` | Default background |
| Sage | `#68736C` | Secondary text |
| White | `#FFFFFF` | Cards |

Typography: Manrope (display) + Inter (body/UI). Asset overlays actually use
**DejaVu Sans Bold** because Manrope/Inter are not installed as system TTFs
(`ASSET_LOG.json` → `overlay_font.actual`). Logo is the lowercase `menuvilla`
wordmark; keep aspect ratio and clear space.

## 10. Licenses

| Asset | Provenance | License |
| --- | --- | --- |
| `public/landing/approved/*.webp` | Matching `*.webp.json` documents generated art, project captures, or studio-render crops | See [third-party notices](../../THIRD_PARTY_NOTICES.md#photos-illustrations-screenshots-and-video) for publication status |
| `public/landing/masa-fotograf.webp` | `masa-fotograf.webp.json` (Fajar Imani Firdaus, Unsplash origin + license URL) | Unsplash License; attribution recorded |
| `public/demo-assets/*.webp` | `public/demo-assets/provenance.json` | Inherits AI/Unsplash chain |
| `public/landing/themes/*.webp` | `public/landing/themes/provenance.json` | Real theme renders; fonts SIL OFL |
| `resources/fonts/theme-collection/*-OFL.txt` | 10 families | SIL OFL 1.1 |
| `public/landing/fonts/*-OFL.txt` | Inter, Manrope | SIL OFL 1.1 |
| GD demo images | `MenuvillaDemoSeeder.php:294-340` | Free by construction |
| `docs/assets/*` | `ASSET_LOG.json` | Project-owned; fonts remain OFL |

No stock photography beyond the recorded Unsplash photo; no real customer
photos; new third-party media needs a sidecar JSON first.

## 11. Admin demo limitations

`/demo` is a **public menu renderer**, not an owner-panel demo. No interactive
admin demo, no shared credentials, no sandbox tenant. Admin evidence is
screenshots/live video from a synthetic tenant. The guards in
`admin-demo-analysis.md` are preconditions for any future interactive sandbox.

## 12. Security notes

- `/demo` is GET-only, stateless, `?theme=` allowlisted, no tenant lookup, no
  writes; covered by `DemoRouteTest`.
- Live capture registers a disposable `harbor-*` tenant; its QR encodes that
  disposable `.localhost` host, never production. QR downloads remain in `/tmp`.
- No real email/owner/customer data in captures; random synthetic email only.
- CI runs the product-details browser regression. Showcase regeneration runs
  manually on loopback and requires visual review. [CI workflow](../../.github/workflows/tests.yml).
- Never publish `.env` values, cookies or storage URLs in a capture or in
  `ASSET_LOG.json`.
