<!DOCTYPE html>
<html lang="tr">
<head>
@include('themes.partials.head-meta', ['menu' => $menu, 'theme' => $theme])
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
@if(!empty($menu['business']['cover_url']))
<img src="{{ $menu['business']['cover_url'] }}" alt="" fetchpriority="high" class="h-44 w-full object-cover sm:h-60">
@endif
<div class="flex min-w-0 items-center gap-4 px-5 py-5 sm:px-7">
@if(!empty($menu['business']['logo_url']))
<img src="{{ $menu['business']['logo_url'] }}" alt="{{ ($menu['business']['name'] ?? 'İşletme') }} logosu" class="h-[4.5rem] w-[4.5rem] -mt-12 shrink-0 rounded-2xl border-4 border-white object-cover shadow-md">
@endif
<div class="min-w-0 py-1">
<h1 class="text-2xl font-bold tracking-tight break-words sm:text-3xl">{{ $menu['business']['name'] ?? 'Menü' }}</h1>
@if(!empty($menu['business']['description']))
<p class="mt-1 max-w-[60ch] text-base leading-relaxed break-words text-stone-600">{{ $menu['business']['description'] }}</p>
@endif
</div>
</div>
@include('themes.partials.category-nav', ['menu' => $menu, 'navClass' => 'theme-nav border-t border-orange-100', 'listClass' => 'flex gap-2 overflow-x-auto px-5 py-3 sm:px-7', 'linkClass' => 'theme-focus inline-flex max-h-[44px] min-h-[44px] shrink-0 items-center truncate rounded-full bg-orange-100/70 px-4 text-sm font-medium whitespace-nowrap text-stone-800 hover:bg-[var(--theme-primary-soft)]'])
@include('themes.partials.page-nav', ['navigation' => $navigation ?? [], 'navClass' => 'theme-nav border-t border-orange-100', 'listClass' => 'flex gap-2 overflow-x-auto px-5 py-3 sm:px-7', 'linkClass' => 'theme-focus inline-flex max-h-[44px] min-h-[44px] shrink-0 items-center truncate rounded-full bg-orange-100/70 px-4 text-sm font-medium whitespace-nowrap text-stone-800 hover:bg-[var(--theme-primary-soft)]', 'showHome' => false, 'currentSlug' => null])
</div>
</header>
<main id="icerik" tabindex="-1" class="mx-auto w-full max-w-3xl px-4 py-8">
@if(($menu['is_empty'] ?? true) || empty($menu['categories']))
<section aria-labelledby="bos-menu" class="rounded-3xl border border-orange-200/70 bg-white px-6 py-12 text-center shadow-sm">
<h2 id="bos-menu" class="text-xl font-bold">Menü henüz hazır değil</h2>
<p class="mx-auto mt-2 max-w-[60ch] text-base leading-relaxed text-stone-600">Bu işletme menüsünü yakında yayınlayacak. Lütfen daha sonra tekrar bakın.</p>
</section>
@else
@foreach($menu['categories'] as $category)
<section id="kategori-{{ $category['id'] }}" aria-labelledby="kategori-baslik-{{ $category['id'] }}" class="theme-faint mt-8 rounded-3xl border border-orange-200/60 px-4 py-6 first:mt-0 sm:px-6">
<div class="flex flex-wrap items-center gap-2">
<h2 id="kategori-baslik-{{ $category['id'] }}" class="min-w-0 flex-1 text-xl font-bold tracking-tight break-words sm:text-2xl">{{ $category['name'] }}</h2>
<span class="theme-soft inline-flex min-h-[28px] items-center rounded-full px-3 text-xs font-semibold whitespace-nowrap" style="color: var(--theme-primary);">{{ count($category['products']) }} ürün</span>
</div>
<ul class="mt-5 flex flex-col gap-5">
@foreach($category['products'] as $product)
<li>
<article class="theme-card overflow-hidden rounded-2xl border border-orange-200/70 bg-white shadow-sm">
<div class="relative">
@if(!empty($product['image_url']))
<img src="{{ $product['image_url'] }}" alt="" loading="lazy" decoding="async" class="h-48 w-full object-cover sm:h-56">
@else
<div aria-hidden="true" class="theme-soft flex h-32 w-full items-center justify-center text-sm font-medium" style="color: var(--theme-primary);">Görsel yok</div>
@endif
@if(!($product['is_available'] ?? true))
<p class="absolute top-3 left-3"><span class="inline-flex items-center gap-1.5 rounded-full bg-stone-900/85 px-3 py-1.5 text-xs font-semibold tracking-wide text-white uppercase"><span aria-hidden="true">●</span> Tükendi</span></p>
@endif
</div>
<div class="min-w-0 p-5">
<div class="flex flex-wrap items-center gap-2">
<h3 class="min-w-0 flex-1 text-lg font-bold break-words">{{ $product['name'] }}</h3>
<p class="inline-flex min-h-[36px] items-center rounded-full px-4 text-base font-bold whitespace-nowrap text-white" style="background-color: var(--theme-primary);">{{ $product['price_formatted'] }}</p>
</div>
@if(!empty($product['description']))
<p class="mt-2 text-base leading-relaxed break-words text-stone-600">{{ $product['description'] }}</p>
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
<footer class="px-4 pb-6">
<p class="mx-auto w-full max-w-3xl rounded-3xl border border-orange-200/60 bg-white px-6 py-5 text-center text-sm break-words text-stone-600">{{ ($menu['business']['name'] ?? '') }}</p>
</footer>
</body>
</html>
