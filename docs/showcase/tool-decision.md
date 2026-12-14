# Showcase tool decision

Status: **decision recorded, nothing installed, no application change.**
Scope: still images and a screen recording of the real Laravel/Inertia app
(~66 s as delivered; storyboard target was 75 s), captured locally, stored under
`docs/showcase/`.

Verified environment (2026-12-13, this machine):

| Tool | Version | Evidence |
| --- | --- | --- |
| PHP | 8.5.13 (via `/usr/bin/php`; the bare `php` shim is `yerd`) | `PATH=/usr/bin:$PATH php --version` |
| Node | 26.13.1 | `node --version` |
| Chromium (system) | 158.0.8127.107 | `chromium --version` |
| Playwright CLI (external, global) | 1.64.1 | `playwright --version`; `~/.local/bin/playwright` |
| Playwright browsers | `chromium-1255` in `~/.cache/ms-playwright` | cache listing |
| FFmpeg | n9.1, GPL build (`--enable-gpl --enable-version3`, libx264/libvpx/libwebp) | `ffmpeg -version` |
| cwebp | 1.6.0 (libsharpyuv 0.4.2) | `cwebp -version` |
| ImageMagick | 7.1.2-36 Q16-HDRI | `magick -version` |
| Pillow | 13.0.0 | `python3 -c "import PIL"` |

Existing repo patterns this decision builds on:

- `scripts/capture-landing-themes.sh` already drives **Chromium over CDP with
  Node built-ins only** (`fetch` + `WebSocket`), renders Blade through a
  disposable PHP process, pins the CSS viewport, verifies fonts/images in the
  DOM, then encodes with `cwebp` (script header, lines 1-16; Puppeteer-free).
- `tests/Browser/product-details.mjs` imports Playwright **externally** via
  `PLAYWRIGHT_MODULE` and `pathToFileURL` (lines 7-17) and already uses
  `viewport: { width: 1440, height: 900 }`, a 390×844 mobile context, and
  optional screenshots. It is not an app dependency (`package.json` has no
  Playwright entry).
- `README.md:186-191` documents that Playwright is supplied externally and
  smoke-tested only against a disposable loopback app.
- `.github/workflows/tests.yml` has **no browser install, no Playwright step,
  no capture job** (PHP 8.5/Node 26, PostgreSQL 18, Redis 7, build + tests
  only). Capture must therefore be a local, manually invoked lane; it cannot
  claim CI reproducibility.

## Options compared

| Option | Output quality | Automation | Reproducibility | Env fit | Deps / license | Verdict |
| --- | --- | --- | --- | --- | --- | --- |
| **Playwright MCP** | Good PNG/JPEG, but framing is per-call and chat-driven | Low for 20+ assets; every asset is an agent turn | Poor: no committed recipe, waits vary per run | Needs an MCP server process + config; not present here | `@playwright/mcp`, Apache-2.0; extra moving part | **Reject for artifacts.** Keep only as an ad-hoc inspection aid. Not a pipeline. |
| **Playwright CLI** (`playwright screenshot`) | Good, one URL per invocation | Low: cannot log in, click a dialog, pick a theme, wait for fonts/images | Medium at best; flags must be hand-maintained | Works today (1.64.1) | Apache-2.0, already global; no app dep | **Reject as primary.** Cannot reach `/yonetim` states or product dialog. |
| **Playwright library (Chromium), external module** | Full: device scale factor, `isMobile`, `hasTouch`, `reducedMotion`, dialog and auth flows, clip/region shots | High: one script captures every asset and verifies DOM state | High: same module, same viewport, same waits, same seed data | Verified pattern in `tests/Browser/product-details.mjs`; system Chromium or bundled `chromium-1255` | Apache-2.0; **zero new app deps** if imported via `PLAYWRIGHT_MODULE` | **Recommended capture engine.** |
| **Playwright `recordVideo`** | WebM (VP8), acceptable motion; no overlays/typography | High inside the same script | High; context-level `recordVideo` is deterministic enough for screen capture | Needs ffmpeg bundled with Playwright (present at `ffmpeg-1013`) or system ffmpeg for re-encode | Apache-2.0 | **Recommended recorder**, then transcode. |
| **FFmpeg** | Excellent control: scale, pad, overlay text, concat, H.264/WebM, poster frame | High (CLI, idempotent flags) | High with fixed fps/CRF/filter graph | n9.1 present | GPL build (see note) | **Recommended post-stage.** |
| **Remotion** | Excellent motion graphics, but that is not what a screen recording needs | Medium: React composition + render CLI | Medium: extra render step, font/OS variance | Requires `remotion` + React packages, ~100 MB+ node_modules, FFmpeg under the hood | **Remotion License is not OSI**: free for individuals and companies ≤3 employees, paid above that; adds deps and a second build system | **Reject.** Only justified if branded kinetic typography/transitions are a requirement. They are not; FFmpeg `drawtext`/`overlay` covers the lower-third captions. |
| **PIL / cwebp** | Lossless PNG → tuned WebP; pixel assertions | High | High | Pillow 13 + cwebp 1.6 already used by the existing capture script | cwebp BSD; Pillow HPND | **Recommended encoder/QA helper.** Keep `cwebp`, use Pillow only for dimensions/QA. |
| ImageMagick | Ad-hoc conversion/cropping | Medium | Medium | 7.1.2 present | ImageMagick license | Optional; not in the primary path. |

Licensing notes that matter when publishing outputs:

- Playwright, its Chromium build and Chromium itself are permissively licensed;
  the **captured screenshots/video are our content**, not Playwright's.
- The local FFmpeg is a **GPL build**. Running it locally imposes nothing on the
  produced MP4/WebM; redistributing the FFmpeg binary itself would. Do not ship
  the binary.
- Remotion would introduce a paid license obligation for larger teams; avoiding
  it also avoids a dependency the project has deliberately kept out of
  `package.json`.

## Decision

1. **Capture engine:** Playwright library imported externally
   (`PLAYWRIGHT_MODULE`, same contract as the browser smoke test), driving
   Chromium. No `package.json` / `composer.json` change. Prefer the system
   Chromium (`CHROMIUM_BIN`) or Playwright's `chromium-1255`; record which one
   in the provenance file.
2. **Stills:** PNG at device scale factor 2, then `cwebp -q 82 -m 6 -sharp_yuv`
   for desktop and `-q 80` for mobile; keep the PNG out of the repo unless a
   lossless archive is explicitly wanted.
3. **Video:** Playwright context recordings (WebM) of the desktop 1440×900 and
   mobile 390×844@2x walkthroughs, then milestone-anchored FFmpeg assembly to
   H.264 MP4 at 1920×1080 (`yuv420p`, CRF 20, faststart) plus an optional WebM VP9
   sibling and one poster frame. Overlay captions with a single FFmpeg pass, not a
   second compositor.
4. **Verification:** assert `innerWidth/innerHeight/devicePixelRatio`, fonts
   `loaded`, zero broken images, and no console errors before each shot; write
   a `provenance.json` (tool versions, commit, URL set, seed hash, file hashes).
5. **No CI job.** `.github/workflows/tests.yml` must not be extended for this;
   captures are a local lane with manual visual review.
6. **No demo write access.** Screenshots and video come from a disposable local
   tenant; see `admin-demo-analysis.md`.

Why not Remotion, stated plainly: the deliverable is a recording of the real
product, not a motion-design piece. Remotion adds a licensed React video stack,
a second rendering toolchain and non-trivial bundle weight for captions and
cross-fades that FFmpeg performs on the existing recording. Revisit only if a
branded, animation-first launch film is requested.

Why not MCP: reproducibility is the hard requirement (the same asset must be
regenerable after a UI change). A chat-driven browser cannot guarantee the same
viewport, waits, auth path and click sequence. The committed Playwright script
can.
