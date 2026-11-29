<!DOCTYPE html>
<html lang="tr">
<head>
@include('themes.partials.head-meta', ['menu' => $menu, 'theme' => $theme])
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
@if(!empty($menu['business']['cover_url']))
<img src="{{ $menu['business']['cover_url'] }}" alt="" fetchpriority="high" class="absolute inset-0 h-full w-full object-cover opacity-30">
<div aria-hidden="true" class="absolute inset-0 bg-gradient-to-b from-stone-950/40 via-stone-950/70 to-stone-950"></div>
@else
<div aria-hidden="true" class="absolute inset-0 bg-gradient-to-b from-stone-900 to-stone-950"></div>
@endif
<div class="relative mx-auto flex w-full max-w-5xl flex-col items-center px-4 pt-12 pb-8 text-center">
@if(!empty($menu['business']['logo_url']))
<img src="{{ $menu['business']['logo_url'] }}" alt="{{ ($menu['business']['name'] ?? 'İşletme') }} logosu" class="h-20 w-20 rounded-full border-2 border-stone-700 object-cover shadow-lg">
@endif
<p class="theme-ink mt-4 text-xs font-semibold tracking-[0.2em] uppercase">Menü</p>
<h1 class="theme-display mt-2 max-w-[20ch] text-4xl font-semibold tracking-tight break-words text-balance sm:text-5xl">{{ $menu['business']['name'] ?? 'Menü' }}</h1>
@if(!empty($menu['business']['description']))
<p class="mt-3 max-w-[60ch] text-base leading-relaxed text-pretty text-stone-300">{{ $menu['business']['description'] }}</p>
@endif
</div>
@include('themes.partials.category-nav', ['menu' => $menu, 'navClass' => 'theme-nav relative border-t border-stone-800/80', 'listClass' => 'mx-auto flex w-full max-w-5xl justify-start gap-2 overflow-x-auto px-4 py-3 sm:justify-center-safe', 'linkClass' => 'theme-focus inline-flex max-h-[44px] min-h-[44px] shrink-0 items-center truncate rounded-full border border-stone-700 px-4 text-sm whitespace-nowrap text-stone-200 hover:border-[var(--theme-primary-ink)] hover:text-white'])
@include('themes.partials.page-nav', ['navigation' => $navigation ?? [], 'navClass' => 'theme-nav relative border-t border-stone-800/80', 'listClass' => 'mx-auto flex w-full max-w-5xl justify-start gap-2 overflow-x-auto px-4 py-3 sm:justify-center-safe', 'linkClass' => 'theme-focus inline-flex max-h-[44px] min-h-[44px] shrink-0 items-center truncate rounded-full border border-stone-700 px-4 text-sm whitespace-nowrap text-stone-200 hover:border-[var(--theme-primary-ink)] hover:text-white', 'showHome' => false, 'currentSlug' => null])
</header>
<main id="icerik" tabindex="-1" class="mx-auto w-full max-w-5xl px-4 py-10">
@if(($menu['is_empty'] ?? true) || empty($menu['categories']))
<section aria-labelledby="bos-menu" class="rounded-2xl border border-stone-800 bg-stone-900 px-6 py-14 text-center">
<h2 id="bos-menu" class="theme-display text-2xl font-semibold">Menü henüz hazır değil</h2>
<p class="mx-auto mt-2 max-w-[60ch] text-base leading-relaxed text-stone-400">Bu işletme menüsünü yakında yayınlayacak. Lütfen daha sonra tekrar bakın.</p>
</section>
@else
@foreach($menu['categories'] as $category)
<section id="kategori-{{ $category['id'] }}" aria-labelledby="kategori-baslik-{{ $category['id'] }}" class="mt-12 first:mt-0">
<div class="flex items-baseline gap-4">
<h2 id="kategori-baslik-{{ $category['id'] }}" class="theme-display min-w-0 flex-1 text-2xl font-semibold tracking-tight break-words sm:text-3xl">{{ $category['name'] }}</h2>
<span aria-hidden="true" class="h-px w-12 shrink-0 self-center bg-stone-800"></span>
</div>
<ul class="mt-6 grid grid-cols-1 items-start gap-4 sm:grid-cols-2">
@foreach($category['products'] as $product)
<li class="min-w-0">
<article class="theme-card flex h-full min-w-0 flex-col overflow-hidden rounded-2xl border border-stone-800 bg-stone-900">
@if(!empty($product['image_url']))
<img src="{{ $product['image_url'] }}" alt="" loading="lazy" decoding="async" class="h-40 w-full object-cover">
@else
<div aria-hidden="true" class="flex h-24 w-full items-center justify-center bg-stone-800/60 text-sm text-stone-400">Görsel yok</div>
@endif
<div class="flex min-w-0 flex-1 flex-col p-5">
<div class="flex items-end gap-2">
<h3 class="theme-display min-w-0 flex-1 text-lg leading-snug font-semibold break-words">{{ $product['name'] }}</h3>
</div>
<div class="mt-2 flex items-baseline gap-2" aria-label="Fiyat {{ $product['price_formatted'] }}">
<span aria-hidden="true" class="theme-dots min-w-4 flex-1"></span>
<p class="theme-ink text-lg font-semibold whitespace-nowrap">{{ $product['price_formatted'] }}</p>
</div>
@if(!empty($product['description']))
<p class="mt-2 text-sm leading-relaxed break-words text-stone-400">{{ $product['description'] }}</p>
@endif
@if(!($product['is_available'] ?? true))
<p class="mt-3"><span class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-semibold tracking-wide uppercase" style="border-color: var(--theme-primary-ink); color: var(--theme-primary-ink);"><span aria-hidden="true">●</span> Tükendi</span></p>
@endif
</div>
</article>
</li>
@endforeach
</ul>
</section>
@endforeach
@endif
</main>
<footer class="border-t border-stone-800">
<p class="mx-auto w-full max-w-5xl px-4 py-6 text-center text-sm break-words text-stone-400">{{ ($menu['business']['name'] ?? '') }}</p>
</footer>
</body>
</html>
