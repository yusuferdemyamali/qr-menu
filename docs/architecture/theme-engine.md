# Theme engine

Menuvilla renders the same published content through every theme. The content reader returns a normalized business header, ordered categories and visible products. A separate appearance payload tells Blade which layout, colors and fonts to use. Changing a theme updates the tenant's appearance fields. It leaves categories, products, pages and blocks in their respective tables. [BusinessMenuReader](../../app/Modules/Menu/BusinessMenuReader.php), [BusinessMenuViewData](../../app/Modules/Menu/BusinessMenuViewData.php), [ThemeSettingsController](../../app/Modules/Themes/Http/Controllers/ThemeSettingsController.php).

## Registry and compatibility

`ThemeRegistry` is the source of truth for the ten keys, their display names, design variants, default accents and font metadata. Older tenants retain their keys. The current variants for those keys require no aliases or migration. [ThemeRegistry](../../app/Modules/Themes/ThemeRegistry.php), [Theme collection](../theme-collection.md).

| Stored key | Display name | Variant | Default display font |
| --- | --- | --- | --- |
| `minimal` | Canvas | `canvas` | Manrope |
| `cafe` | Espresso | `espresso` | Fraunces |
| `premium` | Noir | `noir` | Playfair Display |
| `riviera` | Riviera | `riviera` | Lora |
| `botanica` | Botanica | `botanica` | Manrope |
| `street` | Street | `street` | Barlow Condensed |
| `sakura` | Sakura | `sakura` | Noto Serif |
| `patisserie` | Patisserie | `patisserie` | Cormorant Garamond |
| `azure` | Azure | `azure` | Outfit |
| `bistro` | Bistro | `bistro` | Bodoni Moda |

Every theme defaults to the `theme` font option, which lets the variant apply its designed typography. Four generic options, `theme`, `sans`, `serif` and `rounded`, need no additional family asset. The twelve family keys are `manrope`, `inter`, `fraunces`, `dm-sans`, `playfair-display`, `lora`, `barlow-condensed`, `noto-serif`, `noto-sans`, `cormorant-garamond`, `outfit` and `bodoni-moda`. Fonts use bundled assets. The primary color comes from a 16-color allowlist and is normalized to uppercase hex. [Registry](../../app/Modules/Themes/ThemeRegistry.php), [Theme font assets](../../resources/css/theme-fonts).

## Settings and entitlement checks

Owners open `/yonetim/gorunum` and submit a PATCH to the same path. The controller validates catalog membership and the color format. It rejects server-owned attributes, URL overrides and executable content fields. It checks entitlements for the selected theme, family font and branding preference. When accepted, only `tenants.theme_key` and the `theme_settings` JSONB fields `primary_color`, `font_key` and optional `hide_branding` are written in a transaction.

Public rendering resolves settings against current entitlements. An unknown or unentitled theme falls back to Canvas (`minimal`). Invalid color and font values fall back to the resolved theme defaults, and an unentitled family font renders with the theme default. The Menuvilla mark is visible unless the tenant is entitled to remove it and opted out. Saved preferences survive entitlement changes. Advanced color fields and customer-provided templates are absent from this pipeline. [ThemeSettingsController](../../app/Modules/Themes/Http/Controllers/ThemeSettingsController.php), [ThemeSettings](../../app/Modules/Themes/ThemeSettings.php), [EntitlementService](../../app/Modules/Subscriptions/Services/EntitlementService.php).

## Rendering and preview

- **Menu.** `MenuThemeRenderer` passes `menu`, `theme`, `navigation`, `is_demo_preview` and `show_branding` to `public.menu`. The menu data holds the business name, description, slug and media URLs, plus category and product fields and an empty flag. `themes.menu` applies trusted variant presentation. [Menu entry view](../../resources/views/public/menu.blade.php), [Renderer](../../app/Modules/Themes/MenuThemeRenderer.php).
- **Pages.** `PageThemeRenderer` supplies published page data, a business profile, shared navigation and appearance to `public.page`. The trusted `themes.page` uses the shared layout and block partials. [Page renderer](../../app/Modules/Themes/PageThemeRenderer.php), [Theme layout](../../resources/views/themes/layout.blade.php), [Page block partial](../../resources/views/themes/partials/page-blocks.blade.php).
- **Assets.** The shell sets `data-theme`, `data-variant`, `data-layout` and `data-font`. The head loads shared and selected variant CSS, plus any explicitly selected font CSS absent from the variant. Variant layout rules and component styles live under `resources/css/themes`. The renderer selects view and CSS identifiers from code-owned maps. Blade escapes tenant text. [Head partial](../../resources/views/themes/partials/head-meta.blade.php), [Theme CSS](../../resources/css/themes).
- **Preview.** The React appearance form updates a debounced, same-origin iframe URL at `/yonetim/gorunum/onizleme`. The frame is sandboxed with `allow-same-origin`, so the parent can initialize product-detail interactions while scripts inside the frame stay disabled. The owner-only GET calls the same menu renderer. It can preview locked themes without changing storage. Invalid query overrides fall back per field to saved settings, or to defaults when previewing a different selected theme. The preview response uses `private, no-store`, `noindex` and `SAMEORIGIN`. [Owner appearance page](../../resources/js/pages/themes/index.tsx), [Preview route](../../routes/tenant.php), [Preview controller](../../app/Modules/Themes/Http/Controllers/ThemePreviewController.php).
- **Empty menu.** The owner preview keeps the actual business header and substitutes fixture categories and products with a preview notice. The public tenant menu receives the real empty data and a public empty state. The base-domain showcase is a separate sample menu route. [ThemeDemoMenu](../../app/Modules/Themes/ThemeDemoMenu.php), [PublicMenuController](../../app/Modules/Menu/Http/Controllers/PublicMenuController.php), [Demo controller](../../app/Modules/Showcase/Http/Controllers/DemoController.php).

## Adding a theme

1. Pick a stable storage key and a unique variant. Register the label, default color, default font and variant in `ThemeRegistry`. Keep existing keys resolvable.
2. Add the variant to the layout and head maps and register its CSS in Vite. Reuse the shared Blade shell and normalized content. If adding a font, register the bundled file and list it in the variant's font imports. [Layout](../../resources/views/themes/layout.blade.php), [Head partial](../../resources/views/themes/partials/head-meta.blade.php), [Vite configuration](../../vite.config.ts).
3. Add the card's preview asset, interface translation keys and any intended plan catalog membership. Check every catalog reference against the registry. [Theme previews](../../public/theme-previews), [English theme strings](../../lang/en/themes.php), [Turkish theme strings](../../lang/tr/themes.php), [Subscription plan catalog](../../app/Modules/Subscriptions/Services/PlanCatalog.php).
4. Update tests that pin the theme catalog and valid layouts. Exercise published and empty menus, pages, owner-only previews, denied settings, font choices and entitlement downgrades. Verify mobile and desktop output for the new variant. [Theme tests](../../tests/Feature/Themes), [Theme collection](../theme-collection.md).
