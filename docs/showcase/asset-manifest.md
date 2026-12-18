# Showcase asset manifest

Source of truth for hashes/bytes: `docs/assets/ASSET_LOG.json` (generated
2026-12-13, 54 files) by `scripts/showcase/build-assets.py`. This table is the
human-readable index; it omits bytes/sha256 so the two cannot silently disagree.

Commit: every row is **TBD-this-branch** (assets uncommitted at write time).

Current facts:

- Final stills are **EN**, live Playwright captures at 1440×900 desktop and
  390×844@2x (780×1688) mobile, except the explicit TR visitor alternative.
  Locale provenance: `docs/assets/raw-en/shots.json`.
- `docs/assets/raw/` mirrors `raw-en` under legacy filenames; `docs/assets/raw-tr/`
  preserves the earlier TR set as alternatives and is not used in finals.
- `docs/assets/demo/demo.mp4` is a **real 66.0 s screen recording** (H.264,
  1920×1080, 30 fps) edited from live context recordings; `demo.webp` is the
  EN stills loop fallback.
- `docs/showcase/preview.html` is the local `file://` review page.
- Overlay text uses **DejaVu Sans Bold** (system fallback; Manrope/Inter ship
  only as WOFF2, which PIL/ffmpeg cannot load). Disclosed in `ASSET_LOG.json`.
- Theme set is regenerated from the current 6-category/24-product
  `ThemeDemoMenu`; theme stills carry TR menu copy.

## Files

| Filename | Path | Dimensions | Format | Purpose | Method | Source | Locale | Licenses | Commit |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| landing-desktop.png | `docs/assets/raw/landing-desktop.png` | 1440×900 | PNG | Public menu hero (EN) | Live Playwright capture; mirror of `raw-en` | `docs/assets/raw-en/landing-desktop.png` | en | Project-owned capture | TBD-this-branch |
| registration-desktop.png | `docs/assets/raw/registration-desktop.png` | 1440×900 | PNG | Registration, desktop | Live Playwright capture; mirror of `raw-en` | `docs/assets/raw-en/registration-desktop.png` | en | Project-owned capture | TBD-this-branch |
| registration-mobile.png | `docs/assets/raw/registration-mobile.png` | 780×1688 | PNG | Registration, mobile | Live Playwright capture; mirror of `raw-en` | `docs/assets/raw-en/registration-mobile.png` | en | Project-owned capture | TBD-this-branch |
| dashboard-desktop.png | `docs/assets/raw/dashboard-desktop.png` | 1440×900 | PNG | Owner dashboard, desktop | Live Playwright capture; mirror of `raw-en` | `docs/assets/raw-en/dashboard-desktop.png` | en | Project-owned capture | TBD-this-branch |
| dashboard-mobile.png | `docs/assets/raw/dashboard-mobile.png` | 780×1688 | PNG | Owner dashboard, mobile | Live Playwright capture; mirror of `raw-en` | `docs/assets/raw-en/dashboard-mobile.png` | en | Project-owned capture | TBD-this-branch |
| menu-desktop.png | `docs/assets/raw/menu-desktop.png` | 1440×900 | PNG | Menu management, desktop | Live Playwright capture; mirror of `raw-en` | `docs/assets/raw-en/menu-desktop.png` | en | Project-owned capture | TBD-this-branch |
| menu-mobile.png | `docs/assets/raw/menu-mobile.png` | 780×1688 | PNG | Menu management, mobile | Live Playwright capture; mirror of `raw-en` | `docs/assets/raw-en/menu-mobile.png` | en | Project-owned capture | TBD-this-branch |
| appearance-desktop.png | `docs/assets/raw/appearance-desktop.png` | 1440×900 | PNG | Theme/appearance, desktop | Live Playwright capture; mirror of `raw-en` | `docs/assets/raw-en/appearance-desktop.png` | en | Project-owned capture | TBD-this-branch |
| appearance-mobile.png | `docs/assets/raw/appearance-mobile.png` | 780×1688 | PNG | Theme/appearance, mobile | Live Playwright capture; mirror of `raw-en` | `docs/assets/raw-en/appearance-mobile.png` | en | Project-owned capture | TBD-this-branch |
| qr-desktop.png | `docs/assets/raw/qr-desktop.png` | 1440×900 | PNG | QR download, desktop | Live Playwright capture; mirror of `raw-en` | `docs/assets/raw-en/qr-desktop.png` | en | Project-owned capture | TBD-this-branch |
| qr-mobile.png | `docs/assets/raw/qr-mobile.png` | 780×1688 | PNG | QR download, mobile | Live Playwright capture; mirror of `raw-en` | `docs/assets/raw-en/qr-mobile.png` | en | Project-owned capture | TBD-this-branch |
| visitor-mobile-en.png | `docs/assets/raw/visitor-mobile-en.png` | 780×1688 | PNG | Guest menu, mobile EN | Live Playwright capture; mirror of `raw-en` | `docs/assets/raw-en/visitor-mobile-en.png` | en | Project-owned capture | TBD-this-branch |
| visitor-mobile-tr.png | `docs/assets/raw/visitor-mobile-tr.png` | 780×1688 | PNG | Guest menu, mobile TR | Live Playwright capture; mirror of `raw-en` | `docs/assets/raw-en/visitor-mobile-tr.png` | tr | Project-owned capture | TBD-this-branch |
| appearance-desktop.png | `docs/assets/raw-en/appearance-desktop.png` | 1440×900 | PNG | Theme/appearance, desktop | Live Playwright capture (original) | Real app (`raw-en/shots.json`) | en | Project-owned capture | TBD-this-branch |
| appearance-mobile.png | `docs/assets/raw-en/appearance-mobile.png` | 780×1688 | PNG | Theme/appearance, mobile | Live Playwright capture (original) | Real app (`raw-en/shots.json`) | en | Project-owned capture | TBD-this-branch |
| dashboard-desktop.png | `docs/assets/raw-en/dashboard-desktop.png` | 1440×900 | PNG | Owner dashboard, desktop | Live Playwright capture (original) | Real app (`raw-en/shots.json`) | en | Project-owned capture | TBD-this-branch |
| dashboard-mobile.png | `docs/assets/raw-en/dashboard-mobile.png` | 780×1688 | PNG | Owner dashboard, mobile | Live Playwright capture (original) | Real app (`raw-en/shots.json`) | en | Project-owned capture | TBD-this-branch |
| menu-desktop.png | `docs/assets/raw-en/menu-desktop.png` | 1440×900 | PNG | Menu management, desktop | Live Playwright capture (original) | Real app (`raw-en/shots.json`) | en | Project-owned capture | TBD-this-branch |
| menu-mobile.png | `docs/assets/raw-en/menu-mobile.png` | 780×1688 | PNG | Menu management, mobile | Live Playwright capture (original) | Real app (`raw-en/shots.json`) | en | Project-owned capture | TBD-this-branch |
| qr-desktop.png | `docs/assets/raw-en/qr-desktop.png` | 1440×900 | PNG | QR download, desktop | Live Playwright capture (original) | Real app (`raw-en/shots.json`) | en | Project-owned capture | TBD-this-branch |
| qr-mobile.png | `docs/assets/raw-en/qr-mobile.png` | 780×1688 | PNG | QR download, mobile | Live Playwright capture (original) | Real app (`raw-en/shots.json`) | en | Project-owned capture | TBD-this-branch |
| registration-desktop.png | `docs/assets/raw-en/registration-desktop.png` | 1440×900 | PNG | Registration, desktop | Live Playwright capture (original) | Real app (`raw-en/shots.json`) | en | Project-owned capture | TBD-this-branch |
| registration-mobile.png | `docs/assets/raw-en/registration-mobile.png` | 780×1688 | PNG | Registration, mobile | Live Playwright capture (original) | Real app (`raw-en/shots.json`) | en | Project-owned capture | TBD-this-branch |
| visitor-desktop-en.png | `docs/assets/raw-en/visitor-desktop-en.png` | 1440×900 | PNG | Guest menu, desktop EN | Live Playwright capture (original) | Real app (`raw-en/shots.json`) | en | Project-owned capture | TBD-this-branch |
| visitor-mobile-en.png | `docs/assets/raw-en/visitor-mobile-en.png` | 780×1688 | PNG | Guest menu, mobile EN | Live Playwright capture (original) | Real app (`raw-en/shots.json`) | en | Project-owned capture | TBD-this-branch |
| visitor-mobile-tr.png | `docs/assets/raw-en/visitor-mobile-tr.png` | 780×1688 | PNG | Guest menu, mobile TR | Live Playwright capture (original) | Real app (`raw-en/shots.json`) | tr | Project-owned capture | TBD-this-branch |
| appearance-desktop.png | `docs/assets/raw-tr/appearance-desktop.png` | 1440×1000 | PNG | Theme/appearance, desktop | Preserved earlier TR byte-copy | Previous TR captures (`docs/product-screenshots/`) | tr (legacy) | Project-owned capture | TBD-this-branch |
| appearance-mobile.png | `docs/assets/raw-tr/appearance-mobile.png` | 390×844 | PNG | Theme/appearance, mobile | Preserved earlier TR byte-copy | Previous TR captures (`docs/product-screenshots/`) | tr (legacy) | Project-owned capture | TBD-this-branch |
| dashboard-desktop.png | `docs/assets/raw-tr/dashboard-desktop.png` | 1440×1000 | PNG | Owner dashboard, desktop | Preserved earlier TR byte-copy | Previous TR captures (`docs/product-screenshots/`) | tr (legacy) | Project-owned capture | TBD-this-branch |
| dashboard-mobile.png | `docs/assets/raw-tr/dashboard-mobile.png` | 390×844 | PNG | Owner dashboard, mobile | Preserved earlier TR byte-copy | Previous TR captures (`docs/product-screenshots/`) | tr (legacy) | Project-owned capture | TBD-this-branch |
| landing-desktop.png | `docs/assets/raw-tr/landing-desktop.png` | 1440×1000 | PNG | Public menu hero (TR legacy) | Preserved earlier TR byte-copy | Previous TR captures (`docs/product-screenshots/`) | tr (legacy) | Project-owned capture | TBD-this-branch |
| menu-desktop.png | `docs/assets/raw-tr/menu-desktop.png` | 1440×1000 | PNG | Menu management, desktop | Preserved earlier TR byte-copy | Previous TR captures (`docs/product-screenshots/`) | tr (legacy) | Project-owned capture | TBD-this-branch |
| menu-mobile.png | `docs/assets/raw-tr/menu-mobile.png` | 390×844 | PNG | Menu management, mobile | Preserved earlier TR byte-copy | Previous TR captures (`docs/product-screenshots/`) | tr (legacy) | Project-owned capture | TBD-this-branch |
| qr-desktop.png | `docs/assets/raw-tr/qr-desktop.png` | 1440×1000 | PNG | QR download, desktop | Preserved earlier TR byte-copy | Previous TR captures (`docs/product-screenshots/`) | tr (legacy) | Project-owned capture | TBD-this-branch |
| qr-mobile.png | `docs/assets/raw-tr/qr-mobile.png` | 390×844 | PNG | QR download, mobile | Preserved earlier TR byte-copy | Previous TR captures (`docs/product-screenshots/`) | tr (legacy) | Project-owned capture | TBD-this-branch |
| registration-desktop.png | `docs/assets/raw-tr/registration-desktop.png` | 1440×1000 | PNG | Registration, desktop | Preserved earlier TR byte-copy | Previous TR captures (`docs/product-screenshots/`) | tr (legacy) | Project-owned capture | TBD-this-branch |
| canvas.webp | `docs/assets/themes/canvas.webp` | 780×1280 | WEBP | Theme: canvas | Byte-copy, no re-encode | `public/landing/themes/canvas.webp` | tr (menu copy) | Project render; fonts SIL OFL | TBD-this-branch |
| espresso.webp | `docs/assets/themes/espresso.webp` | 780×1280 | WEBP | Theme: espresso | Byte-copy, no re-encode | `public/landing/themes/espresso.webp` | tr (menu copy) | Project render; fonts SIL OFL | TBD-this-branch |
| noir.webp | `docs/assets/themes/noir.webp` | 780×1280 | WEBP | Theme: noir | Byte-copy, no re-encode | `public/landing/themes/noir.webp` | tr (menu copy) | Project render; fonts SIL OFL | TBD-this-branch |
| riviera.webp | `docs/assets/themes/riviera.webp` | 780×1280 | WEBP | Theme: riviera | Byte-copy, no re-encode | `public/landing/themes/riviera.webp` | tr (menu copy) | Project render; fonts SIL OFL | TBD-this-branch |
| botanica.webp | `docs/assets/themes/botanica.webp` | 780×1280 | WEBP | Theme: botanica | Byte-copy, no re-encode | `public/landing/themes/botanica.webp` | tr (menu copy) | Project render; fonts SIL OFL | TBD-this-branch |
| street.webp | `docs/assets/themes/street.webp` | 780×1280 | WEBP | Theme: street | Byte-copy, no re-encode | `public/landing/themes/street.webp` | tr (menu copy) | Project render; fonts SIL OFL | TBD-this-branch |
| sakura.webp | `docs/assets/themes/sakura.webp` | 780×1280 | WEBP | Theme: sakura | Byte-copy, no re-encode | `public/landing/themes/sakura.webp` | tr (menu copy) | Project render; fonts SIL OFL | TBD-this-branch |
| patisserie.webp | `docs/assets/themes/patisserie.webp` | 780×1280 | WEBP | Theme: patisserie | Byte-copy, no re-encode | `public/landing/themes/patisserie.webp` | tr (menu copy) | Project render; fonts SIL OFL | TBD-this-branch |
| azure.webp | `docs/assets/themes/azure.webp` | 780×1280 | WEBP | Theme: azure | Byte-copy, no re-encode | `public/landing/themes/azure.webp` | tr (menu copy) | Project render; fonts SIL OFL | TBD-this-branch |
| bistro.webp | `docs/assets/themes/bistro.webp` | 780×1280 | WEBP | Theme: bistro | Byte-copy, no re-encode | `public/landing/themes/bistro.webp` | tr (menu copy) | Project render; fonts SIL OFL | TBD-this-branch |
| theme-showcase.webp | `docs/assets/themes/theme-showcase.webp` | 1624×1176 | WEBP | Theme collection grid | PIL 5×2 grid | `public/landing/themes/{variant}.webp` grid | tr (menu copy) | Project render; fonts SIL OFL | TBD-this-branch |
| banner.png | `docs/assets/branding/banner.png` | 1600×600 | PNG | Banner 1600×600 | PIL composite: logo-wordmark.png + tagline text + real EN dashboard desktop/mobile captures | `raw-en/*` + `public/logo/logo-wordmark.png` | en | Project-owned; logo/OFL fonts | TBD-this-branch |
| social-preview.png | `docs/assets/branding/social-preview.png` | 1280×640 | PNG | Social preview 1280×640 | PIL composite: logo-wordmark.png + tagline + single real EN visitor-menu capture | `raw-en/*` + `public/logo/logo-wordmark.png` | en | Project-owned; logo/OFL fonts | TBD-this-branch |
| overview.png | `docs/assets/branding/overview.png` | 1600×900 | PNG | Overview panel 1600×900 | PIL composite of real EN captures: dashboard desktop + dashboard mobile phone + visitor menu thumb | `raw-en/*` + `public/logo/logo-wordmark.png` | en | Project-owned; logo/OFL fonts | TBD-this-branch |
| menu-management.png | `docs/assets/branding/menu-management.png` | 1600×900 | PNG | Menu-management panel 1600×900 | PIL composite of real EN captures: menu desktop + menu mobile phone + appearance thumb | `raw-en/*` + `public/logo/logo-wordmark.png` | en | Project-owned; logo/OFL fonts | TBD-this-branch |
| mobile-preview.png | `docs/assets/branding/mobile-preview.png` | 1200×900 | PNG | Mobile preview 1200×900 | PIL composite of real EN mobile captures: owner dashboard + guest menu + menu management phones | `raw-en/*` + `public/logo/logo-wordmark.png` | en | Project-owned; logo/OFL fonts | TBD-this-branch |
| demo.webp | `docs/assets/demo/demo.webp` | 960×666 | WEBP | Animated WebP loop (EN stills) | PIL animated WebP, 8 frames | `docs/assets/raw/*.png` | en | Project-owned recording | TBD-this-branch |
| demo.mp4 | `docs/assets/demo/demo.mp4` | 1920×1080 | MP4/H.264 | Real walkthrough video | FFmpeg edit of live context recordings | `raw-en/*` + live recordings (`walkthrough.json`) | en | Project-owned recording | TBD-this-branch |

## Licensing and provenance

| Source | Provenance file | License / constraint |
| --- | --- | --- |
| `public/landing/approved/*.webp` | Matching `*.webp.json` documents generated art, project captures, or studio-render crops | See [third-party notices](../../THIRD_PARTY_NOTICES.md#photos-illustrations-screenshots-and-video) for publication status |
| `public/landing/masa-fotograf.webp` | `masa-fotograf.webp.json` (Fajar Imani Firdaus, Unsplash origin + license URL) | Unsplash License; attribution recorded; no resale of unmodified copies |
| `public/demo-assets/*.webp` | `public/demo-assets/provenance.json` | Inherits the AI/Unsplash chain |
| `public/landing/themes/*.webp` | `public/landing/themes/provenance.json` | Real theme renders of synthetic `ThemeDemoMenu`; fonts SIL OFL |
| `public/landing/real/*.webp` | Matching `*.json` sidecars | Same chain; synthetic demo content |
| `resources/fonts/theme-collection/*-OFL.txt` | 10 OFL files beside the WOFF2s | SIL Open Font License 1.1 |
| `public/landing/fonts/*-OFL.txt` | `inter-OFL.txt`, `manrope-OFL.txt` | SIL OFL 1.1 |
| `public/logo/*` | Brand asset pack (`public/logo/README.md`) | Project-owned wordmark/icon |
| GD placeholders (`MenuvillaDemoSeeder.php:294-340`) | Seeder comment `:33-34` | Free by construction; no external asset |
| `docs/assets/*` | `ASSET_LOG.json` (sha256, method, blockers) | Project-owned captures/composites; fonts remain OFL |

Rules:

1. Synthetic tenants only; no real customer photos or emails.
2. New third-party media needs a sidecar JSON (author, origin, license URL,
   date) before inclusion.
3. Keep OFL notices with fonts.
4. QR images must encode the configured showcase host, never production.
5. Do not edit `docs/assets/` binaries by hand; regenerate via the scripts.
