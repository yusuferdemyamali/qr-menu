# Capture guide — reproducing showcase assets

Primary lane: `scripts/showcase/live-capture.mjs` →
`scripts/showcase/assemble-video.mjs` → `scripts/showcase/build-assets.py`.
Legacy/alternate lane: `scripts/showcase/capture.mjs`. Read `README.md` first.

Two rules override everything below:

1. Capture **synthetic tenants only**, on an isolated database. No production,
   no real customer data, no real inbox.
2. Do not hand-edit `docs/assets/` binaries; regenerate and review.

## 1. Prerequisites (verified on this machine)

| Tool | Version / path |
| --- | --- |
| PHP | 8.5.13 via `/usr/bin/php`; bare `php` is the unconfigured `yerd` shim |
| Node | 26.13.1 |
| Chromium | 158.0.8127.107 (system); live capture uses cached `~/.cache/ms-playwright/chromium-1255/chrome-linux64/chrome` |
| playwright-core | preinstalled npx copy referenced by absolute path in `live-capture.mjs` |
| Playwright CLI | 1.64.1 (`~/.local/bin/playwright`), external only |
| FFmpeg / ffprobe | n9.1 |
| Pillow | 13.0.0 |
| cwebp | 1.6.0 |

No app dependency changes: `package.json` has no Playwright entry, and
`.github/workflows/tests.yml` has no browser step. `live-capture.mjs` hardcodes
`PW_CORE`, `CHROME_BIN` and `FONT_BOLD`; adjust those constants for another
machine instead of installing new npm deps.

## 2. Environment variables

| Variable | Consumer | Purpose |
| --- | --- | --- |
| `BASE_URL` | `live-capture.mjs`, `capture.mjs` | Base origin; `--base-url` wins. Default `http://qrmenu.localhost:8000`. |
| `PLAYWRIGHT_MODULE` | `capture.mjs`, `tests/Browser/product-details.mjs` | External Playwright package; absent → system Chromium CDP. |
| `BROWSER_BASE_URL` | `tests/Browser/product-details.mjs` | Separate smoke test only; not used by the showcase scripts. |
| `CHROMIUM_BIN` | `capture.mjs` | Chromium binary override. |
| `CHROME_PROFILE` | `capture.mjs` CDP engine | Profile reuse; the only practical auth path in the legacy script. |
| `COOKIES_FILE` | **mentioned in `capture.mjs --help`, not implemented** | Do not rely on it. |

`live-capture.mjs` does not read `.env` and does not modify it. Keep the
showcase env isolated and leave outbound mail disabled.

## 3. Isolated environment and server

```sh
bash scripts/dev-services.sh
composer install --no-interaction --prefer-dist
npm ci --allow-remote=all
```

Point `.env` at a showcase-only database and storage root, then:

```sh
php artisan key:generate          # only if this checkout has no key
php artisan migrate --no-interaction
npm run build
```

Start the server dual-stack. On this host `qrmenu.localhost` resolves to **`::1`
only**, so `--host=127.0.0.1` is unreachable:

```sh
php artisan serve --host=:: --port=8000
curl -6 -sI http://qrmenu.localhost:8000/ | head -1
curl -4 -sI http://qrmenu.localhost:8000/ | head -1
```

Kill it with `Ctrl-C` (or `kill <pid>`) before restarting; never stack
listeners on port 8000. `*.qrmenu.localhost` must resolve to loopback.

The demo seeder is optional (`php artisan menuvilla:demo`, `demo-bistro`, no
users). The live lane does **not** need it: it registers its own disposable
tenant through `/kayit`.

## 4. Live capture runbook

```sh
node scripts/showcase/live-capture.mjs --dry-run
node scripts/showcase/live-capture.mjs --base-url http://qrmenu.localhost:8000
```

Optional flags: `--out docs/assets/raw-en`, `--raw docs/assets/raw`,
`--video-dir /tmp/opencode/qrmenu-showcase-video`,
`--video-out docs/assets/demo/demo.mp4`, `--skip-video`.

Sequence performed by the script:

1. Generate a random `harbor-xxxx` slug/email and 16-char password.
2. Register the tenant through the real `/kayit` UI; log in on the tenant host.
3. Create 2 categories and 3 products through real dialogs; edit one price;
   toggle one product sold-out; upload `public/demo-assets/tabak.webp`.
4. Change theme/color/font in `/yonetim/gorunum`; verify the preview iframe.
5. Open `/yonetim/qr-kod`; download PNG and SVG; assert both are non-empty.
6. Capture 13 stills (12 EN + 1 TR visitor): desktop 1440×900, mobile 390×844@2x.
7. Write `docs/assets/raw-en/shots.json` (locale provenance) and
   `walkthrough.json` (milestone offsets, video paths).
8. Mirror `raw-en` → `raw` and call `assemble-video.mjs`.

The tenant is **not deleted** by the script. Refresh the isolated database after
a run, or keep it intentionally for review. Never run this against a DB you
care about.

### EN locale precondition

Locale comes from the `menuvilla_locale` cookie (`Locales::resolve()`); `?locale=`
URL parameters are ignored. The script's `ensureEN()`:

1. checks `<html lang>`;
2. clicks the landing `form[action$="/locale"] button[value="en"]`, or the
   Inertia `EN` switcher;
3. re-checks and fails after 3 attempts if still not `en`.

To prepare manually, `POST /locale` with `locale=en` through the real UI (or set
the cookie for the host). The run must fail loudly if `lang` is not `en` — do not
ship a mislabelled EN set.

TR alternative: switch the visitor menu explicitly and capture
`visitor-mobile-tr.png`; provenance records `lang=tr`.

## 5. Readiness and verification

`live-capture.mjs` waits for `domcontentloaded`, `document.fonts.ready`, network
idle (20 s cap), then polls until document complete and **zero visible
skeletons** (`[data-loading="true"]`, `[aria-busy="true"]`, `.skeleton`,
`.animate-pulse`, `[data-testid="loading"]`), with a 30 s deadline per step.

Check before accepting a run:

- `raw-en/shots.json`: every EN shot has `"lang": "en"`; the TR shot has `tr`.
- QR downloads exist and are non-empty (`walkthrough.json` → `downloads`).
- Video is H.264 1920×1080 30 fps, 60-90 s, with title cards; ffprobe values are
  copied into `ASSET_LOG.json`.
- No real email, owner name, customer photo or storage URL in any frame.
- Admin frames show no platform-admin navigation.

## 6. Viewports and DSF

| Bucket | Script value | Pixel file |
| --- | --- | --- |
| Desktop | 1440×900, DSF 1 | 1440×900 |
| Mobile | 390×844, DSF 2, `isMobile` | 780×1688 |

`docs/assets/raw-tr/` still holds 1440×1000 / 390×844 legacy captures; keep them
out of EN finals. 1920×1080 is the video canvas only.

## 7. Build derived assets

```sh
python3 scripts/showcase/build-assets.py
python3 scripts/showcase/build-assets.py --check-only
python3 scripts/showcase/build-assets.py --skip-demo
```

It reads `raw-en/*`, `raw-tr/*`, `public/landing/themes/*.webp` and
`public/logo/logo-wordmark.png`. It writes `raw/`, `raw-en/` records, `raw-tr/`,
`themes/`, `branding/` (banner, social, overview, menu-management,
mobile-preview), `demo/` (animated WebP; adopts the live MP4 only after
codec/size/fps/duration validation) and rewrites `ASSET_LOG.json`.

## 8. Legacy scenario capture

```sh
node scripts/showcase/capture.mjs --help
node scripts/showcase/capture.mjs --list
node scripts/showcase/capture.mjs --dry-run
```

Use only if you need a specific scenario without the full walkthrough. Its
Playwright path has no login injection, and `COOKIES_FILE` is unimplemented; use
a logged-in `CHROME_PROFILE` with the CDP engine or extend the script. Its
`/?locale=` requests do not switch locale by themselves.

## 9. Pre-commit checklist

- [ ] `shots.json` locale checks pass for every file.
- [ ] No skeletons, spinners, stray toasts, carets or focus rings.
- [ ] Synthetic email/tenant only; QR encodes the disposable host.
- [ ] `demo.mp4` is the live 66 s recording, not a rebuilt slideshow; if it was
      rebuilt, `ASSET_LOG.json` states the blocker.
- [ ] Overlay font recorded as DejaVu Sans Bold.
- [ ] `ASSET_LOG.json` regenerated; sha256 matches committed bytes.
- [ ] `preview.html` renders all links from `file://`.

## 10. Known limitations

- Real-phone QR scan and HTTPS menu opening remain `NOT_VERIFIED` (Phase 07);
  local HTTP capture cannot prove AC-13.
- The capture lane is local/manual; CI has no browser step.
- `live-capture.mjs` requires a running app and hardcoded local tool paths.
- `?locale=` query switching is unsupported by the app; locale must come from
  the cookie/UI.
