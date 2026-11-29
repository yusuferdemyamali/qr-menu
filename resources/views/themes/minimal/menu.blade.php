<!DOCTYPE html>
<html lang="tr">
<head>
@include('themes.partials.head-meta', ['menu' => $menu, 'theme' => $theme])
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
@if(!empty($menu['business']['cover_url']))
<img src="{{ $menu['business']['cover_url'] }}" alt="" fetchpriority="high" class="h-36 w-full object-cover sm:h-48">
@endif
<div class="mx-auto flex w-full max-w-2xl items-center gap-4 px-4 py-6">
@if(!empty($menu['business']['logo_url']))
<img src="{{ $menu['business']['logo_url'] }}" alt="{{ ($menu['business']['name'] ?? 'İşletme') }} logosu" class="h-16 w-16 shrink-0 rounded-xl border border-stone-200 object-cover">
@endif
<div class="min-w-0">
<h1 class="text-2xl font-semibold tracking-tight break-words">{{ $menu['business']['name'] ?? 'Menü' }}</h1>
@if(!empty($menu['business']['description']))
<p class="mt-1 max-w-[65ch] text-base leading-relaxed break-words text-stone-600">{{ $menu['business']['description'] }}</p>
@endif
</div>
</div>
@include('themes.partials.category-nav', ['menu' => $menu, 'navClass' => 'theme-nav border-t border-stone-200 bg-white', 'listClass' => 'mx-auto flex w-full max-w-2xl gap-2 overflow-x-auto px-4 py-3', 'linkClass' => 'theme-focus inline-flex max-h-[44px] min-h-[44px] shrink-0 items-center truncate rounded-full border border-stone-300 px-4 text-sm whitespace-nowrap hover:border-[var(--theme-primary)]'])
@include('themes.partials.page-nav', ['navigation' => $navigation ?? [], 'navClass' => 'theme-nav border-t border-stone-200 bg-white', 'listClass' => 'mx-auto flex w-full max-w-2xl gap-2 overflow-x-auto px-4 py-3', 'linkClass' => 'theme-focus inline-flex max-h-[44px] min-h-[44px] shrink-0 items-center truncate rounded-full border border-stone-300 px-4 text-sm whitespace-nowrap hover:border-[var(--theme-primary)]', 'showHome' => false, 'currentSlug' => null])
</header>
<main id="icerik" tabindex="-1" class="mx-auto w-full max-w-2xl px-4 py-8">
@if(($menu['is_empty'] ?? true) || empty($menu['categories']))
<section aria-labelledby="bos-menu" class="rounded-xl border border-stone-200 bg-white px-6 py-12 text-center">
<h2 id="bos-menu" class="text-lg font-semibold">Menü henüz hazır değil</h2>
<p class="mx-auto mt-2 max-w-[60ch] text-base leading-relaxed text-stone-600">Bu işletme menüsünü yakında yayınlayacak. Lütfen daha sonra tekrar bakın.</p>
</section>
@else
@foreach($menu['categories'] as $category)
<section id="kategori-{{ $category['id'] }}" aria-labelledby="kategori-baslik-{{ $category['id'] }}" class="mt-10 first:mt-0">
<h2 id="kategori-baslik-{{ $category['id'] }}" class="text-sm font-semibold tracking-widest break-words text-stone-600 uppercase">{{ $category['name'] }}</h2>
<ul class="mt-3 flex flex-col divide-y divide-stone-200 border-y border-stone-200 bg-white">
@foreach($category['products'] as $product)
<li class="theme-card flex gap-3 px-1 py-4">
@if(!empty($product['image_url']))
<img src="{{ $product['image_url'] }}" alt="" loading="lazy" decoding="async" class="h-16 w-16 shrink-0 rounded-lg border border-stone-200 object-cover">
@else
<div aria-hidden="true" class="flex h-16 w-16 shrink-0 items-center justify-center rounded-lg bg-stone-100 px-1 text-center text-xs text-stone-600">Görsel yok</div>
@endif
<div class="min-w-0 flex-1">
<div class="flex flex-wrap items-baseline gap-x-2 gap-y-1">
<h3 class="min-w-0 flex-1 text-base font-medium break-words">{{ $product['name'] }}</h3>
<p class="theme-price text-base font-semibold whitespace-nowrap">{{ $product['price_formatted'] }}</p>
</div>
@if(!empty($product['description']))
<p class="mt-1 text-sm leading-relaxed break-words text-stone-600">{{ $product['description'] }}</p>
@endif
@if(!($product['is_available'] ?? true))
<p class="mt-1.5"><span class="inline-flex items-center gap-1.5 rounded-full border border-stone-400 px-2.5 py-0.5 text-xs font-medium text-stone-700"><span aria-hidden="true">●</span> Tükendi</span></p>
@endif
</div>
</li>
@endforeach
</ul>
</section>
@endforeach
@endif
</main>
<footer class="border-t border-stone-200 bg-white">
<p class="mx-auto w-full max-w-2xl px-4 py-6 text-sm break-words text-stone-600">{{ ($menu['business']['name'] ?? '') }}</p>
</footer>
</body>
</html>
