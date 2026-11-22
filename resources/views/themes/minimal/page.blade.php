<!DOCTYPE html>
<html lang="tr">
<head>
@include('themes.partials.head-meta', ['page' => $page, 'business' => $business, 'theme' => $theme])
<style>
:root {
  --theme-primary: {{ $theme['primary_color'] }};
  --theme-primary-soft: color-mix(in oklab, {{ $theme['primary_color'] }} 9%, white);
}
html { color-scheme: light; }
body[data-font="sans"] { font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
body[data-font="serif"] { font-family: Georgia, "Times New Roman", serif; }
body[data-font="rounded"] { font-family: ui-rounded, "SF Pro Rounded", "Segoe UI Rounded", system-ui, sans-serif; }
.theme-price { color: var(--theme-primary); }
.theme-soft { background-color: var(--theme-primary-soft); }
.theme-focus:focus-visible { outline: 3px solid var(--theme-primary); outline-offset: 2px; }
@media (forced-colors: active) {
  .theme-card, .theme-nav a { border: 1px solid CanvasText; }
}
</style>
</head>
<body data-theme="minimal" data-layout="list" data-font="{{ $theme['font_key'] }}" class="bg-stone-50 font-sans text-stone-900 antialiased">
<a href="#icerik" class="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-50 focus:rounded-md focus:bg-white focus:px-4 focus:py-2 focus:text-sm focus:font-medium">İçeriğe atla</a>
<header class="border-b border-stone-200 bg-white">
@if(!empty($business['cover_url']))
<img src="{{ $business['cover_url'] }}" alt="" class="h-36 w-full object-cover sm:h-48">
@endif
<div class="mx-auto flex w-full max-w-2xl items-center gap-4 px-4 py-6">
@if(!empty($business['logo_url']))
<img src="{{ $business['logo_url'] }}" alt="{{ ($business['name'] ?? 'İşletme') }} logosu" class="h-16 w-16 shrink-0 rounded-xl border border-stone-200 object-cover">
@endif
<div class="min-w-0">
<p class="text-2xl font-semibold tracking-tight break-words">{{ $business['name'] ?? 'Menü' }}</p>
@if(!empty($business['description']))
<p class="mt-1 max-w-[65ch] text-base leading-relaxed break-words text-stone-600">{{ $business['description'] }}</p>
@endif
</div>
</div>
@include('themes.partials.page-nav', ['navigation' => $navigation ?? [], 'navClass' => 'theme-nav border-t border-stone-200 bg-white', 'listClass' => 'mx-auto flex w-full max-w-2xl gap-2 overflow-x-auto px-4 py-3', 'linkClass' => 'theme-focus inline-flex max-h-[44px] min-h-[44px] shrink-0 items-center truncate rounded-full border border-stone-300 px-4 text-sm whitespace-nowrap hover:border-[var(--theme-primary)]', 'showHome' => true, 'currentSlug' => $page['slug'] ?? null])
</header>
<main id="icerik" tabindex="-1" class="mx-auto w-full max-w-2xl px-4 py-8">
<article class="rounded-xl border border-stone-200 bg-white px-6 py-8">
<h1 class="text-2xl font-semibold tracking-tight break-words">{{ $page['title'] }}</h1>
@include('themes.partials.page-blocks', ['blocks' => $page['blocks'] ?? []])
</article>
</main>
<footer class="border-t border-stone-200 bg-white">
<p class="mx-auto w-full max-w-2xl px-4 py-6 text-sm break-words text-stone-600">{{ ($business['name'] ?? '') }}</p>
</footer>
</body>
</html>
