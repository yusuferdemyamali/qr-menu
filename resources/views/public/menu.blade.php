<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ ($menu['business']['name'] ?? 'Menü') }} - Menü</title>
<meta name="description" content="{{ ($menu['business']['description'] ?? ($menu['business']['name'] ?? 'Menü')) }}">
@vite(['resources/css/app.css'])
<style>
html { color-scheme: light dark; background-color: var(--background); }
@media (prefers-color-scheme: dark) {
:root {
--background: oklch(0.2 0.018 55);
--foreground: oklch(0.96 0.012 80);
--card: oklch(0.2 0.018 55);
--card-foreground: oklch(0.96 0.012 80);
--popover: oklch(0.2 0.018 55);
--popover-foreground: oklch(0.96 0.012 80);
--primary: oklch(0.73 0.13 55);
--primary-foreground: oklch(0.25 0.05 45);
--secondary: oklch(0.28 0.02 55);
--secondary-foreground: oklch(0.96 0.012 80);
--muted: oklch(0.27 0.02 55);
--muted-foreground: oklch(0.76 0.02 65);
--accent: oklch(0.29 0.025 55);
--accent-foreground: oklch(0.96 0.012 80);
--destructive: oklch(0.396 0.141 25.723);
--destructive-foreground: oklch(0.96 0.012 80);
--border: oklch(0.33 0.02 55);
--input: oklch(0.33 0.02 55);
--ring: oklch(0.73 0.13 55);
}
}
.public-photo-placeholder {
background-image: repeating-linear-gradient(45deg, var(--muted) 0 8px, transparent 8px 16px);
}
</style>
</head>
<body class="bg-background font-sans text-foreground antialiased">
<header class="border-b border-border">
@if(!empty($menu['business']['cover_url']))
<img src="{{ $menu['business']['cover_url'] }}" alt="" class="h-36 w-full object-cover sm:h-48">
@endif
<div class="mx-auto flex w-full max-w-3xl items-center gap-4 px-4 py-6">
@if(!empty($menu['business']['logo_url']))
<img src="{{ $menu['business']['logo_url'] }}" alt="{{ ($menu['business']['name'] ?? 'İşletme') }} logosu" class="h-16 w-16 shrink-0 rounded-md border border-border object-cover">
@endif
<div class="min-w-0">
<h1 class="text-2xl font-semibold tracking-tight break-words">{{ $menu['business']['name'] ?? 'Menü' }}</h1>
@if(!empty($menu['business']['description']))
<p class="mt-1 max-w-[65ch] text-base leading-relaxed break-words text-muted-foreground">{{ $menu['business']['description'] }}</p>
@endif
</div>
</div>
@if(!empty($menu['categories']))
<nav aria-label="Kategoriler" class="border-t border-border">
<div class="mx-auto flex w-full max-w-3xl gap-2 overflow-x-auto px-4 py-3">
@foreach($menu['categories'] as $navCategory)
<a href="#kategori-{{ $navCategory['id'] }}" class="inline-flex max-w-[70vw] min-h-[44px] shrink-0 items-center truncate rounded-md border border-input px-3 text-sm underline-offset-4 hover:bg-accent hover:text-accent-foreground active:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none">{{ $navCategory['name'] }}</a>
@endforeach
</div>
</nav>
@endif
</header>
<main class="mx-auto w-full max-w-3xl px-4 py-8">
@if(($menu['is_empty'] ?? true) || empty($menu['categories']))
<section aria-labelledby="bos-menu" class="rounded-xl border border-border bg-card px-6 py-12 text-center">
<h2 id="bos-menu" class="text-lg font-semibold">Menü henüz hazır değil</h2>
<p class="mx-auto mt-2 max-w-[60ch] text-base leading-relaxed text-muted-foreground">Bu işletme menüsünü yakında yayınlayacak. Lütfen daha sonra tekrar bakın.</p>
</section>
@else
@foreach($menu['categories'] as $category)
<section id="kategori-{{ $category['id'] }}" aria-labelledby="kategori-baslik-{{ $category['id'] }}" class="mt-10 border-t border-border pt-6 first:mt-0 first:border-t-0 first:pt-0">
<h2 id="kategori-baslik-{{ $category['id'] }}" class="text-xl font-semibold tracking-tight break-words">{{ $category['name'] }}</h2>
<ul class="mt-4 flex flex-col gap-3">
@foreach($category['products'] as $product)
<li>
<article class="flex gap-3 rounded-xl border border-border bg-card p-3">
@if(!empty($product['image_url']))
<img src="{{ $product['image_url'] }}" alt="" loading="lazy" decoding="async" class="h-20 w-20 shrink-0 rounded-md border border-border object-cover">
@else
<div aria-hidden="true" class="public-photo-placeholder flex h-20 w-20 shrink-0 items-center justify-center rounded-md border border-border">
<span class="px-1 text-center text-xs text-muted-foreground">Görsel yok</span>
</div>
@endif
<div class="min-w-0 flex-1">
<div class="flex flex-wrap items-center gap-2">
<h3 class="min-w-0 flex-1 text-base font-medium break-words">{{ $product['name'] }}</h3>
@if(!($product['is_available'] ?? true))
<span class="inline-flex items-center rounded-md border border-transparent bg-destructive px-2 py-0.5 text-xs font-medium text-white">Tükendi</span>
@endif
</div>
@if(!empty($product['description']))
<p class="mt-1 text-sm leading-relaxed break-words text-muted-foreground">{{ $product['description'] }}</p>
@endif
<p class="mt-2 text-base font-semibold">{{ $product['price_formatted'] }}</p>
</div>
</article>
</li>
@endforeach
</ul>
</section>
@endforeach
@endif
</main>
<footer class="border-t border-border">
<p class="mx-auto w-full max-w-3xl px-4 py-6 text-sm break-words text-muted-foreground">{{ ($menu['business']['name'] ?? '') }}</p>
</footer>
</body>
</html>
