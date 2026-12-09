{{-- Canonical public menu (10 variants). Shell, data attributes, head,
     header and footer come from themes.layout (trusted $theme payload).
     $menu is the BusinessMenuReader array; $navigation the ordered
     published pages. No queries here. Harness anchors kept:
     .menu-section, .menu-product, .menu-price, .menu-product-image,
     .menu-category-nav, #icerik, #kategori-{id}.
     Product details: every card opens in a shared native dialog
     (themes.partials.product-details). The <details>/<summary> wrapper is
     the no-JS fallback (expands extra info inline) and the dialog trigger
     when JS runs. Card markup inside <summary> is unchanged so all ten
     variant layouts keep working. Extra hooks: details.mv-details
     [data-product-details][data-product-id], summary.mv-trigger
     [data-product-trigger], [data-product-full]. --}}
@extends('themes.layout')
@section('shell-nav')
@include('themes.partials.category-nav', ['menu' => $menu, 'navClass' => 'menu-category-nav mv-cats', 'listClass' => 'mv-wrap mv-cats-row', 'linkClass' => 'mv-cat-link'])
@include('themes.partials.page-nav', ['navigation' => $navigation ?? [], 'navClass' => 'mv-pages', 'listClass' => 'mv-wrap mv-pages-row', 'linkClass' => 'mv-page-link', 'showHome' => false, 'currentSlug' => null])
@endsection
@section('shell-main')
@php
  $menuData = is_array($menu ?? null) ? $menu : [];
  $categories = isset($menuData['categories']) && is_array($menuData['categories']) ? $menuData['categories'] : [];
  $isEmpty = ($menuData['is_empty'] ?? true) || empty($categories);
  $noCover = empty($menuData['business']['cover_url']);
@endphp
@if($isEmpty)
<section aria-labelledby="bos-menu" class="mv-empty">
<h2 id="bos-menu">{{ __('themes.empty_title') }}</h2>
<p>{{ __('themes.empty_text') }}</p>
</section>
@else
@foreach($categories as $category)
@php
  $catName = is_array($category) ? ($category['name'] ?? '') : '';
  $catProducts = is_array($category) && isset($category['products']) && is_array($category['products']) ? $category['products'] : [];
  $catIndex = str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT);
@endphp
<section id="kategori-{{ $category['id'] ?? $loop->index }}" aria-labelledby="kategori-baslik-{{ $category['id'] ?? $loop->index }}" class="menu-section mv-section">
<div class="mv-section-head">
<span class="mv-index" aria-hidden="true">{{ $catIndex }}</span>
<h2 id="kategori-baslik-{{ $category['id'] ?? $loop->index }}" class="mv-section-title">{{ $catName }}</h2>
<span class="mv-count">{{ __('themes.products_count', ['count' => count($catProducts)]) }}</span>
</div>
<ul class="mv-products">
@foreach($catProducts as $product)
@php
  $productId = is_array($product) ? ($product['id'] ?? $loop->index) : $loop->index;
  $productName = is_array($product) ? ($product['name'] ?? '') : '';
  $productDesc = (is_array($product) && isset($product['description']) && is_string($product['description']) && $product['description'] !== '') ? $product['description'] : null;
  $productImage = (is_array($product) && isset($product['image_url']) && is_string($product['image_url']) && $product['image_url'] !== '') ? $product['image_url'] : null;
  $productPrice = is_array($product) ? ($product['price_formatted'] ?? '') : '';
  $available = !isset($product['is_available']) || (bool) $product['is_available'];
  $productIngredients = (is_array($product) && isset($product['ingredients']) && is_string($product['ingredients']) && trim($product['ingredients']) !== '') ? $product['ingredients'] : null;
  $calRaw = (is_array($product) && isset($product['calories']) && is_string($product['calories']) && trim($product['calories']) !== '') ? trim($product['calories']) : null;
  // Display-only calorie formatting with string ops (no float cast):
  // '110.00' -> '110', '0.00' -> '0', '89.50' -> '89,50'.
  $productCalories = $calRaw;
  if ($calRaw !== null) {
    $unified = str_replace(',', '.', $calRaw);
    if (preg_match('/^(\d+)\.(\d+)$/', $unified, $calMatch) === 1) {
      $calInt = ltrim($calMatch[1], '0');
      if ($calInt === '') $calInt = '0';
      $calFrac = rtrim($calMatch[2], '0');
      $productCalories = $calFrac === '' ? $calInt : $calInt . ',' . $calFrac;
    }
  }
  $productAllergenLabels = (is_array($product) && isset($product['allergens']) && is_array($product['allergens'])) ? array_values(array_filter($product['allergens'], fn ($label) => is_string($label) && $label !== '')) : [];
  $productImageLarge = $productImage !== null ? $productImage . (str_contains($productImage, '?') ? '&' : '?') . 'w=768' : null;
  $hasExtras = $productImageLarge !== null || $productCalories !== null || $productIngredients !== null || $productAllergenLabels !== [] || !$available;
@endphp
<li class="menu-product mv-product">
<details class="mv-details" data-product-details data-product-id="{{ $productId }}">
<summary class="mv-trigger" data-product-trigger aria-label="{{ __('themes.detail_aria', ['name' => $productName]) }}">
<article class="mv-card">
@if($productImage !== null)
<div class="menu-product-image mv-photo">@include('themes.partials.product-image', ['src' => $productImage, 'alt' => '', 'eager' => ($noCover && $loop->parent->first && $loop->first)])</div>
@endif
<div class="mv-info">
<div class="mv-row">
<h3 class="mv-product-name">{{ $productName }}</h3>
<span class="mv-dots" aria-hidden="true"></span>
<p class="menu-price mv-price">{{ $productPrice }}</p>
</div>
@if($productDesc !== null)
<p class="mv-product-desc">{{ $productDesc }}</p>
@endif
@if(!$available)
<p class="mv-soldout"><span>{{ __('themes.soldout') }}</span></p>
@endif
</div>
</article>
</summary>
@if($hasExtras)
<div class="mv-full" data-product-full>
@if($productImageLarge !== null)
<p class="mv-full-photo"><img src="{{ $productImageLarge }}" srcset="{{ $productImageLarge }} 1x, {{ $productImage }} 2x" alt="" width="768" height="432" loading="lazy" decoding="async"></p>
@endif
<dl class="mv-full-list">
@if($productCalories !== null)
<div class="mv-full-row"><dt>{{ __('themes.calories') }}</dt><dd class="mv-cal"><strong>{{ $productCalories }} kcal</strong></dd></div>
@endif
@if($productIngredients !== null)
<div class="mv-full-row"><dt>{{ __('themes.ingredients') }}</dt><dd class="mv-preline">{{ $productIngredients }}</dd></div>
@endif
@if($productAllergenLabels !== [])
<div class="mv-full-row"><dt>{{ __('themes.allergens') }}</dt><dd><ul class="mv-tags">@foreach($productAllergenLabels as $label)<li>{{ $label }}</li>@endforeach</ul></dd></div>
@endif
@if(!$available)
<div class="mv-full-row"><dt>{{ __('themes.status_label') }}</dt><dd>{{ __('themes.soldout') }}</dd></div>
@endif
</dl>
</div>
@endif
</details>
</li>
@endforeach
</ul>
</section>
@endforeach
@include('themes.partials.product-details')
@if(empty($is_demo_preview))
@vite(['resources/js/public/product-details-init.ts'])
@endif
@endif
@endsection
