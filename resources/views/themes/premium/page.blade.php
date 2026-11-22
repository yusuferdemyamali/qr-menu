<!DOCTYPE html>
<html lang="tr">
<head>
@include('themes.partials.head-meta', ['page' => $page, 'business' => $business, 'theme' => $theme])
<style>
:root {
  --theme-primary: {{ $theme['primary_color'] }};
  --theme-primary-ink: color-mix(in oklab, {{ $theme['primary_color'] }} 55%, white);
  --theme-primary-deep: color-mix(in oklab, {{ $theme['primary_color'] }} 72%, black);
}
html { color-scheme: dark; }
body[data-font="sans"] { font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
body[data-font="serif"] { font-family: Georgia, "Times New Roman", serif; }
body[data-font="rounded"] { font-family: ui-rounded, "SF Pro Rounded", "Segoe UI Rounded", system-ui, sans-serif; }
.theme-ink { color: var(--theme-primary-ink); }
.theme-dots { border-bottom: 1px dotted color-mix(in oklab, currentColor 55%, transparent); }
.theme-focus:focus-visible { outline: 3px solid var(--theme-primary-ink); outline-offset: 2px; }
@media (forced-colors: active) {
  .theme-card, .theme-nav a { border: 1px solid CanvasText; }
  .theme-hero img { forced-color-adjust: none; }
}
</style>
</head>
<body data-theme="premium" data-layout="cards" data-font="{{ $theme['font_key'] }}" class="bg-stone-950 font-sans text-stone-100 antialiased">
<a href="#icerik" class="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-50 focus:rounded-md focus:bg-stone-900 focus:px-4 focus:py-2 focus:text-sm focus:font-medium">İçeriğe atla</a>
<header class="theme-hero relative overflow-hidden border-b border-stone-800">
@if(!empty($business['cover_url']))
<img src="{{ $business['cover_url'] }}" alt="" class="absolute inset-0 h-full w-full object-cover opacity-30">
<div aria-hidden="true" class="absolute inset-0 bg-gradient-to-b from-stone-950/40 via-stone-950/70 to-stone-950"></div>
@else
<div aria-hidden="true" class="absolute inset-0 bg-gradient-to-b from-stone-900 to-stone-950"></div>
@endif
<div class="relative mx-auto flex w-full max-w-5xl flex-col items-center px-4 pt-12 pb-8 text-center">
@if(!empty($business['logo_url']))
<img src="{{ $business['logo_url'] }}" alt="{{ ($business['name'] ?? 'İşletme') }} logosu" class="h-20 w-20 rounded-full border-2 border-stone-700 object-cover shadow-lg">
@endif
<p class="theme-ink mt-4 text-xs font-semibold tracking-[0.2em] uppercase">Sayfa</p>
<h1 class="theme-display mt-2 max-w-[20ch] text-4xl font-semibold tracking-tight break-words text-balance sm:text-5xl">{{ $page['title'] }}</h1>
@if(!empty($business['description']))
<p class="mt-3 max-w-[60ch] text-base leading-relaxed text-pretty text-stone-300">{{ $business['description'] }}</p>
@endif
</div>
@include('themes.partials.page-nav', ['navigation' => $navigation ?? [], 'navClass' => 'theme-nav relative border-t border-stone-800/80', 'listClass' => 'mx-auto flex w-full max-w-5xl justify-start gap-2 overflow-x-auto px-4 py-3 sm:justify-center-safe', 'linkClass' => 'theme-focus inline-flex max-h-[44px] min-h-[44px] shrink-0 items-center truncate rounded-full border border-stone-700 px-4 text-sm whitespace-nowrap text-stone-200 hover:border-[var(--theme-primary-ink)] hover:text-white', 'showHome' => true, 'currentSlug' => $page['slug'] ?? null])
</header>
<main id="icerik" tabindex="-1" class="mx-auto w-full max-w-5xl px-4 py-10">
<article class="theme-card rounded-2xl border border-stone-800 bg-stone-900 px-6 py-8 sm:px-10">
@include('themes.partials.page-blocks', ['blocks' => $page['blocks'] ?? []])
</article>
</main>
<footer class="border-t border-stone-800">
<p class="mx-auto w-full max-w-5xl px-4 py-6 text-center text-sm break-words text-stone-400">{{ ($business['name'] ?? '') }}</p>
</footer>
</body>
</html>
