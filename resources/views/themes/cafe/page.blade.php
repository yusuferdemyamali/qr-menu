<!DOCTYPE html>
<html lang="tr">
<head>
@include('themes.partials.head-meta', ['page' => $page, 'business' => $business, 'theme' => $theme])
<style>
:root {
  --theme-primary: {{ $theme['primary_color'] }};
  --theme-primary-soft: color-mix(in oklab, {{ $theme['primary_color'] }} 10%, white);
  --theme-primary-faint: color-mix(in oklab, {{ $theme['primary_color'] }} 7%, #fff7ed);
}
html { color-scheme: light; }
body[data-font="sans"] { font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
body[data-font="serif"] { font-family: Georgia, "Times New Roman", serif; }
body[data-font="rounded"] { font-family: ui-rounded, "SF Pro Rounded", "Segoe UI Rounded", system-ui, sans-serif; }
.theme-soft { background-color: var(--theme-primary-soft); }
.theme-faint { background-color: var(--theme-primary-faint); }
.theme-focus:focus-visible { outline: 3px solid var(--theme-primary); outline-offset: 2px; }
@media (forced-colors: active) {
  .theme-card, .theme-nav a { border: 1px solid CanvasText; }
}
</style>
</head>
<body data-theme="cafe" data-layout="editorial" data-font="{{ $theme['font_key'] }}" class="bg-orange-50 font-sans text-stone-900 antialiased">
<a href="#icerik" class="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-50 focus:rounded-md focus:bg-white focus:px-4 focus:py-2 focus:text-sm focus:font-medium">İçeriğe atla</a>
<header class="px-4 pt-4">
<div class="mx-auto w-full max-w-3xl overflow-hidden rounded-3xl border border-orange-200/70 bg-white shadow-sm">
@if(!empty($business['cover_url']))
<img src="{{ $business['cover_url'] }}" alt="" class="h-44 w-full object-cover sm:h-60">
@endif
<div class="flex min-w-0 items-center gap-4 px-5 py-5 sm:px-7">
@if(!empty($business['logo_url']))
<img src="{{ $business['logo_url'] }}" alt="{{ ($business['name'] ?? 'İşletme') }} logosu" class="h-[4.5rem] w-[4.5rem] -mt-12 shrink-0 rounded-2xl border-4 border-white object-cover shadow-md">
@endif
<div class="min-w-0 py-1">
<p class="text-xs font-semibold tracking-widest uppercase" style="color: var(--theme-primary);">Sayfa</p>
<h1 class="text-2xl font-bold tracking-tight break-words sm:text-3xl">{{ $page['title'] }}</h1>
@if(!empty($business['description']))
<p class="mt-1 max-w-[60ch] text-base leading-relaxed break-words text-stone-600">{{ $business['description'] }}</p>
@endif
</div>
</div>
@include('themes.partials.page-nav', ['navigation' => $navigation ?? [], 'navClass' => 'theme-nav border-t border-orange-100', 'listClass' => 'flex gap-2 overflow-x-auto px-5 py-3 sm:px-7', 'linkClass' => 'theme-focus inline-flex max-h-[44px] min-h-[44px] shrink-0 items-center truncate rounded-full bg-orange-100/70 px-4 text-sm font-medium whitespace-nowrap text-stone-800 hover:bg-[var(--theme-primary-soft)]', 'showHome' => true, 'currentSlug' => $page['slug'] ?? null])
</div>
</header>
<main id="icerik" tabindex="-1" class="mx-auto w-full max-w-3xl px-4 py-8">
<article class="theme-card rounded-3xl border border-orange-200/60 bg-white px-6 py-8 shadow-sm sm:px-8">
@include('themes.partials.page-blocks', ['blocks' => $page['blocks'] ?? []])
</article>
</main>
<footer class="px-4 pb-6">
<p class="mx-auto w-full max-w-3xl rounded-3xl border border-orange-200/60 bg-white px-6 py-5 text-center text-sm break-words text-stone-600">{{ ($business['name'] ?? '') }}</p>
</footer>
</body>
</html>
