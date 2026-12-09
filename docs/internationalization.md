# Menuvilla Internationalization (i18n) — Phase 01

Interface locales: **English (`en`, default) and Turkish (`tr`)**. This document
describes exactly what exists in the codebase — no plans, no placeholders.

## 1. Architecture

Locale is **server-owned**. The backend resolves one locale per HTTP request
(`app()->getLocale()`), renders Blade in that locale, and shares a
route-scoped dictionary with React via Inertia. There is no client-side
routing by language, no URL prefix (`/tr/...`), and no subdomain per
language. Tenant resolution never reads the locale, and locale resolution
never reads tenant input.

```
Request
  → TrustProxies (only when TRUSTED_PROXIES is configured)
  → ResolveTenantHost (global, first: resolves tenant + sets cookie-locale
    fallback via Locales::fromRawCookie so even unknown-host 404s are localized)
  → web stack … EnsureNoTenantSessionOnRoot … SetLocale … HandleInertiaRequests
  → Blade (__('namespace.key')) or Inertia (locale + translations props)
```

## 2. Selected libraries + rationale

**Native-only, zero new dependencies.** No language was added to
`composer.json` or `package.json` for i18n.

| Need | Choice | Why |
|---|---|---|
| Backend copy | Laravel `__()` + `lang/{en,tr}/*.php` | Framework-native, fallback to key (never 500) |
| Per-request locale | `app()->setLocale()` in `SetLocale` middleware | Single choke point, runs before Inertia shares |
| React copy | Hand-written `lib/i18n/translator.ts` (~200 lines) | Laravel-style `:placeholders`, `one\|other` plurals, safe fallback |
| Display dates/numbers/prices | `Intl.DateTimeFormat/NumberFormat` in `lib/i18n/format.ts` | Browser-native, no bundle cost |
| Mail locale | `->locale($locale)` on the notification + `User::preferredLocale()` | Per-recipient, no leakage between recipients |

Rejected (deliberately not used): full i18n frameworks (`i18next`,
`vue-i18n`-style libs, `laravel-localization` URL-prefix packages). With
exactly two locales, server-owned resolution, and no localized routes, a
framework would add bundle size and a second source of truth for no
behavioral gain.

## 3. Directory structure

```
config/i18n.php                        supported_locales, default, fallback,
                                       cookie name/TTL, og_locales map
app/Modules/I18n/Locales.php           resolve/normalize/cookie/ogLocale
app/Modules/I18n/TranslationScope.php   route → namespace allow-list + loader
app/Http/Middleware/SetLocale.php      web-stack middleware
app/Http/Controllers/LocaleController.php  POST|PUT /locale (locale.update)
lang/en/*.php, lang/tr/*.php           16 namespaces (see §8)
resources/js/lib/i18n/translator.ts    t()/tChoice(), interpolate(), pickPluralForm()
resources/js/lib/i18n/use-translation.ts  Inertia-backed React hook
resources/js/lib/i18n/format.ts        formatDate/formatNumber/formatPrice (display-only, Intl)
resources/js/types/i18n.ts             AppLocale, TranslationMap, LocaleSwitchPayload
resources/js/components/language-switcher.tsx  TR/EN toggle (Inertia POST /locale)
resources/views/partials/locale-switcher.blade.php  Blade switcher (landing + menu chrome)
database/migrations/2026_12_09_000001_add_locale_to_users_table.php
tests/Feature/Locale/                LocaleSwitch/Sharing/Isolation/Mail/
                                       BladeCopy/LocaleErrorViews/TranslationParity
```

## 4. Locale resolution lifecycle

Order in `Locales::resolve()` (first hit wins, anything invalid → `'en'`):

1. **Authenticated `users.locale`** (nullable `varchar`, normalized via
   `Locales::normalize()`; garbage/NULL ignored).
2. **Host-only `menuvilla_locale` cookie** (Laravel-encrypted).
3. **`config('i18n.default')` = `'en'`**.

Notes:

- The **only** writer is `POST|PUT /locale` (`locale.update`, host-agnostic:
  the same route serves the base domain and every tenant host). Validation is
  `in:en,tr`; invalid input is a normal validation redirect, never a 500,
  and the session is untouched (no logout/rotate).
- `SetLocale` deliberately never reads query/body params, so no other
  endpoint can change the locale.
- `safeBack()` redirects to the previous page **only when its host equals
  the request host**, else `/` — a switch can never bounce across tenants.
- `ResolveTenantHost` (global, runs before `EncryptCookies`) applies
  `Locales::fromRawCookie()` with the framework's own decrypt-mirror, so
  unknown-host 404 pages already render in the cookie locale. It never reads
  `tenant_id` from the request and never writes anything but the locale.

## 5. Persistence strategy

Two stores, different jobs:

- **`users.locale`** — durable preference for signed-in owners. Written only
  by `LocaleController` after auth; read first on every request. Survives
  cookie clears and device changes (per account, not per browser).
- **Host-only cookie `menuvilla_locale`** — guest persistence. `domain:
  null` (host-only: never sent to parent domain or sibling subdomains),
  `SameSite=Lax`, `HttpOnly`, `Secure` in production, 1-year TTL. Host-only
  (not `.base-domain`) is what keeps tenant A's guest choice from leaking
  to tenant B or to the platform root — and it survives
  `EnsureNoTenantSessionOnRoot` session invalidation by design (it is not
  session state).

Why both: cookies cover guests and pre-login pages; the user row covers
signed-in owners whose cookie may be stale (stored locale wins over cookie,
see `LocaleSharingTest::test_translations_follow_users_locale_over_cookie`).

## 6. Backend usage

```php
// Blade / controllers / notifications — standard Laravel:
__('menu.product_count', ['count' => 5]);   // uses lang/{locale}/menu.php
trans_choice('menu.product_count', 5);      // pipe form "one|other" (en+tr rule)

// Scoped Inertia dictionary for the current route (never the whole dictionary):
TranslationScope::forRoute('tenant.menu.index', app()->getLocale());
// → ['menu' => [...], 'subscription' => [...], 'common' => [...],
//    'errors' => [...], 'ui' => [...], 'notifications' => [...]]

// Locale-aware money display (exact decimal strings, no floats):
PriceInput::format('1250.50', 'tr'); // "1.250,50 ₺"
PriceInput::format('1250.50', 'en'); // "1,250.50 ₺"
// Parsing/validation is locale-independent and unchanged:
PriceInput::normalize('1250.50');    // "1250.50"
```

Validation messages resolve through `lang/{locale}/validation.php`
(including the `validation.business.*` custom lines); quota/feature
exceptions keep stable machine codes and payloads while translating only
the human message (`QUOTA_EXCEEDED`, `FEATURE_NOT_AVAILABLE` + `payload()`).

Mail: `User::sendPasswordResetNotification()` picks
stored-locale → cookie → `'en'`, then
`(new TenantResetPasswordNotification($token))->locale($locale)`, so each
recipient's mail renders in their own language. `preferredLocale()` is the
fallback for notifications sent without an explicit locale.

## 7. React usage

```tsx
import { useTranslation } from '@/lib/i18n/use-translation';
import { formatPrice } from '@/lib/i18n/format';

function Row({ count, amountTl }: { count: number; amountTl: number }) {
    const { t, tChoice, locale } = useTranslation('menu'); // namespace-bound
    const { t: tUi } = useTranslation('ui');

    return (
        <p>
            {tChoice('product_count', count)} — {formatPrice(locale, amountTl)}
            <button>{tUi('save', { defaultValue: 'Save' })}</button>
        </p>
    );
}
```

Rules:

- `t('menu.title')` (explicit) or namespace-bound `t('title')` after
  `useTranslation('menu')`.
- Placeholders are Laravel-style (`:name`, `:Name`, `:NAME`) and filled
  from the `params` object; `count` is auto-injected by `tChoice`.
- Plurals: dictionary value `"one|other"` pipe form, or `_one`/`_other`
  suffixed keys. `pickPluralForm` is `count === 1 ? 'one' : 'other'` for
  both `en` and `tr`.
- Missing key: dev `console.warn` + English-last-resort rendering
  (`defaultValue`, else the key's last segment) — never a blank crash, and
  production stays silent. The hook never invents translations.
- `LanguageSwitcher` (mounted in `admin-layout`, `guest-layout`,
  `management-layout`) POSTs `{ locale }` to `/locale` via Inertia with
  `preserveState`/`preserveScroll` and stays on the same host. Blade pages
  use `partials.locale-switcher` instead (landing + public menu chrome).

## 8. Blade usage

```blade
<html lang="{{ app()->getLocale() }}">
<title>{{ __('landing.meta.title') }}</title>
@include('partials.locale-switcher', ['variant' => 'landing'])
```

Covered server-rendered surfaces: platform landing, public menu chrome
(`themes/layout.blade.php`), demo preview copy, error views
(`errors/404.blade.php`, new `errors/429.blade.php`,
`errors/500.blade.php`), and `public/unavailable.blade.php` (inactive-tenant
503 keeps its contract in both locales).

Tenant content (business names, category/product names, page blocks, media
alts written by owners) is **never translated** — only interface chrome is.
`ProductAllergens::labels()` stays Turkish for real stored data; the
`labelsFor(..., 'en')` variant exists for the localized demo preview only.

## 9. Tenant isolation

- `users.locale` is a per-user column; owner A on host A never affects owner
  B on host B (covered by `LocaleIsolationTest`).
- The cookie is host-only, so presenting `tr` on `acme.*` leaves `bcafe.*`
  on `en`.
- `TranslationScope` output is per-request/per-route; notifications carry an
  explicit per-recipient locale.
- QR routes and public menu behavior are unchanged apart from the dynamic
  `<html lang>` attribute.

## 10. Cache strategy

There is **no translation cache layer** — and that is intentional:

- PHP lang files are plain `return [...]` arrays: one `require` per
  namespace per request, served from OPcache in production.
- `TranslationScope` loads **only the route's namespaces** (typically 4–6
  small files), so Inertia payloads stay small; there is nothing worth a
  cache key, and nothing to invalidate on deploy (file change = new code).
- `grep Cache:: app/Modules/I18n/` returns no hits. If a third locale
  triples dictionary size, revisit — not before.

## 11. SEO localization

On the platform landing (`resources/views/platform/landing.blade.php`):

- `<html lang="en|tr">` follows the resolved locale.
- `<title>` / `meta description` / OG tags resolve via `landing.meta.*`
  keys per locale.
- `og:locale` uses `Locales::ogLocale()` (`en_US`/`tr_TR`) with
  `og:locale:alternate` pointing at the other locale.
- Single canonical (`route('home')`) + `hreflang="x-default"`. There are no
  per-locale URLs, so no per-locale canonical set is needed.

## 12. Adding a new language

1. Add the code to `config/i18n.php` (`supported_locales`, `og_locales`;
   keep `default`/`fallback` as-is unless the default language changes).
2. Copy `lang/en/*.php` → `lang/{new}/*.php` for **all 16 namespaces**
   (`auth`, `passwords`, `validation`, `common`, `errors`,
   `notifications`, `landing`, `themes`, `dashboard`, `business`, `menu`,
   `pages`, `qr`, `admin`, `ui`, `subscription`) and translate every value.
3. Extend `AppLocale` in `resources/js/types/i18n.ts` and the `LOCALE_TAG`
   map + `isLocale` guards in `lib/i18n/*` and `language-switcher.tsx`.
4. Add the `in:en,tr,{new}` rule in `LocaleController`, the switcher
   labels, and the Blade `partials.locale-switcher` options.
5. Run `php artisan test --filter=Locale` — `TranslationParityTest` fails
   on any missing key or `:placeholder` mismatch.
6. Check `landing-demos.ts` (§14.1): its hardcoded strings need a manual
   pass per language.

## 13. Completeness checks

- `tests/Feature/Locale/TranslationParityTest.php` asserts, for all 16
  namespaces: files exist in both locales; identical sorted leaf-key sets;
  identical `:placeholder` name sets per key; all leaves are non-empty
  strings. `require`-ing each file also proves PHP syntax validity.
- `php artisan test --filter=Locale` runs switch/share/isolation/mail/
  Blade-copy/error-view/parity suites together (40 tests green at time of
  writing).

## 14. Testing strategy

| File | What it proves |
|---|---|
| `LocaleSwitchTest` | Default `en` + dynamic `lang`; guest `tr` persists; switch back; PUT works; invalid input is a safe validation failure; same-host redirect; auth persists `users.locale` + keeps session |
| `LocaleSharingTest` | Inertia `locale`/`availableLocales`/scoped `translations`; user locale beats cookie; missing key falls back to key; landing scope |
| `LocaleIsolationTest` | Tenant A locale never affects B; cookie is host-scoped; QR/public keep working; unknown host 404s |
| `LocaleMailTest` | Stored locale → cookie → `en`; per-recipient subject in own language |
| `BladeCopyTest` | Landing/menu/demo-preview copy per locale; `PriceInput` display vs parse split; allergen demo variant; quota exception code+payload stability; scope map |
| `LocaleErrorViewsTest` | 404/429/500 + unavailable views localized, no raw keys, 503 contract kept |
| `TranslationParityTest` | 16-namespace key/placeholder/type parity |

## 15. Known limitations (verified, not fixed in Phase 01)

1. **`resources/js/landing-demos.ts` was localized after verification.**
   The interactive landing demo previously hardcoded Turkish strings and
   `Intl.NumberFormat('tr-TR')`; it now reads `document.documentElement.lang`
   (backend sets `<html lang>` dynamically) and uses the shared `formatNumber`
   helper. `tr` output is byte-identical; `en` follows the Blade convention.
2. **Frontend fallbacks now agree with the backend (`en`).** Code review
   caught `DEFAULT_LOCALE = 'tr'` in `use-translation.ts` disagreeing with
   the backend default `en`; all frontend fallbacks (`use-translation.ts`,
   `HtmlLangSync`, `language-switcher.tsx`, `landing-demos.ts`) were aligned
   to `en`. Harmless in practice (the backend always shares `locale`).
3. **Double-missing keys fall back to Turkish `defaultValue` text (accepted).**
   Every `t()` call site carries an interim Turkish `defaultValue` that only
   renders if a key is absent in BOTH `en` and `tr` dictionaries —
   server-side fallback merging plus `TranslationParityTest` (CI) make that a
   developer error, not a runtime path. Kept deliberately: rewriting 250+
   fallbacks to English would churn the diff with zero runtime effect; the
   parity test is the guard. `validation`/`passwords` namespaces stay
   server-side-only (no `tsx` calls them) by design.
4. **`formatPrice` (web, `lib/i18n/format.ts`) renders differently from the
   backend.** For `en` it uses `en-GB` Intl currency style (e.g. `TRY`
   prefixed), while `PriceInput::format(..., 'en')` renders `1,250.50 ₺`.
   Display-only; tests pin the backend form, not the web one.
5. **Pre-middleware exceptions use cookie locale only.** Unknown-host 404s
   get `Locales::fromRawCookie()` (applied in `ResolveTenantHost`) with
   fallback to `i18n.default`, but never `users.locale` (no auth that
   early). Verified by test, documented as designed.
6. **`APP_LOCALE=tr` in `.env.example` is a trap.** `config/app.php`
   defaults to `env('APP_LOCALE', 'en')`, but the shipped example sets `tr`.
   HTTP requests are unaffected (middleware always resolves via
   `config/i18n.php`, default `en`), but console/queue/tinker contexts that
   read `app.locale` directly will default to Turkish for anyone who copies
   `.env.example` verbatim. Consider changing the example to `en` or
   removing the line.
7. **No browser visual QA was performed in this lane.** All evidence is
   PHPUnit + static inspection; RTL is a non-issue (both locales are LTR),
   but responsive behavior of the switcher in the three layouts was not
   eyeballed in a real browser.
