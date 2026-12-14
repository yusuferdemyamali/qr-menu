# Showcase storyboard — 75 seconds, 7 scenes

> **As delivered (2026-12-13):** the current MP4 is a **66.0 s live screen
> recording at 1920×1080** (milestone-anchored, 3 EN title cards), not this
> 7-scene staged cut. This storyboard remains the target for a future 75 s edit;
> do not attribute its timings or table-top shots to the delivered
> `docs/assets/demo/demo.mp4`.

Format: 1440×900 (16:10) master, 30 fps, captions burned in by FFmpeg. EN is the
default overlay language; TR variants reuse the same timings and differ only in
the `drawtext` strings. All footage comes from a disposable local tenant; no
real customer data, no open admin writes.

Timing budget: 00:00 → 01:15 exactly, no gaps, hard cuts with 150 ms cross-fades.

| # | Time | Visual | On-screen action | EN overlay (title / sub) | Asset |
| --- | --- | --- | --- | --- | --- |
| 1 | 00:00–00:08 | Phone on a café table, public menu already open; shallow depth of field, warm light | Slow push-in; the guest scrolls two categories | **One scan. The whole menu.** / *No app. No waiting.* | `public-menu-mobile-hero` |
| 2 | 00:08–00:20 | Base domain `/kayit` (registration) at 1440×900 | Type business name + slug; the slug field demonstrates the immutable normalized address | **Start free in under a minute.** / *No card. No plan selection.* | `register-desktop` |
| 3 | 00:20–00:31 | Tenant `/yonetim` dashboard | Sidebar settles; overview cards and recent activity are visible | **One calm place for the whole business.** / *Menu, look, QR — all in the panel.* | `dashboard-desktop` |
| 4 | 00:31–00:44 | `/yonetim/menu` then the product dialog | Edit a price inline; open a product; toggle "stokta yok" | **Change a price in seconds.** / *Guests see it immediately.* | `menu-editor-desktop`, `product-dialog-desktop` |
| 5 | 00:44–00:56 | `/yonetim/gorunum` theme gallery | Hover three themes; one becomes selected; live preview reflects it | **Ten themes. Your identity.** / *Switch without losing a single item.* | `themes-desktop` |
| 6 | 00:56–01:06 | `/yonetim/qr-kod` | QR card, download PNG/SVG buttons, printed table tent hinted | **Print once. Update forever.** / *The QR never changes — the menu does.* | `qr-desktop` |
| 7 | 01:06–01:15 | Public menu on a 390×844 phone, same tenant | Menu at the guest's table; smooth scroll; end card with wordmark | **Your menu, always current.** / *menuvilla.com* | `public-menu-mobile-end` |

## Scene notes

1. **Hook.** No UI chrome until 00:04; the menu itself is the product. Overlay
   must not cover the first category rows. Source: `http://<demo-host>/` with
   the `minimal` theme.
2. **Registration.** Real form only; do not show a fabricated plan/pricing row
   (MVP has none — AC-19). Blur or avoid the email field content if typed.
3. **Dashboard.** Capture the post-registration state with the synthetic menu
   already seeded, so the panel is not empty. No platform-admin navigation may
   appear.
4. **Menu editor.** The dialog open/close is the motion beat. Do not show a
   destructive delete confirmation; keep the story "edit", not "delete".
5. **Themes.** Exactly ten themes exist (`docs/theme-collection.md`), including
   stored keys `minimal`, `premium`, `cafe`. Show real theme names (Canvas,
   Espresso, Noir, Riviera, Botanica, Street, Sakura, Patisserie, Azure,
   Bistro); do not invent a theme.
6. **QR.** The screen shows download affordances; the video must **not** claim
   a real phone scan (AC-13 is `NOT_VERIFIED` locally). Keep the overlay
   generic ("Print once").
7. **Public menu.** Mobile-only scene, device frame optional. End card uses the
   wordmark `menuvilla` (lowercase) per `docs/brand-guidelines.md`; no slogan
   rewrite.

## Caption spec

- Font: Manrope 700 for titles, Inter 500 for subtitles (already shipped in
  `public/landing/fonts/`), or a system sans if FFmpeg lacks fontconfig access.
- Safe area: 64 px left/right, 48 px bottom; title 44 px, subtitle 24 px at
  1440×900.
- Colors: text `#F7F8F2` on a `#18251C` at 72% opacity band; Lime `#C5F36B`
  reserved for one accent word maximum — never body text (contrast).
- No captions over the top 120 px (browser chrome) or over the QR itself.
- Every scene keeps at least 2 s of clean UI before the next cut.

## Audio

None. The deliverable is a silent loop for web autoplay; no music licensing
burden, no voice-over, captions carry the message.
