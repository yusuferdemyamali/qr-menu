{{-- Canonical public menu (10 variants). Shell, data attributes, head,
     header and footer come from themes.layout (trusted $theme payload).
     $menu is the BusinessMenuReader array; $navigation the ordered
     published pages. No queries here. Harness anchors kept:
     .menu-section, .menu-product, .menu-price, .menu-product-image,
     .menu-category-nav, #icerik, #kategori-{id}. --}}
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
<h2 id="bos-menu">Menü henüz hazır değil</h2>
<p>Bu işletme menüsünü yakında yayınlayacak. Lütfen daha sonra tekrar bakın.</p>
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
<span class="mv-count">{{ count($catProducts) }} ürün</span>
</div>
<ul class="mv-products">
@foreach($catProducts as $product)
@php
  $productName = is_array($product) ? ($product['name'] ?? '') : '';
  $productDesc = is_array($product) ? ($product['description'] ?? null) : null;
  $productImage = is_array($product) ? ($product['image_url'] ?? null) : null;
  $productPrice = is_array($product) ? ($product['price_formatted'] ?? '') : '';
  $available = !isset($product['is_available']) || (bool) $product['is_available'];
@endphp
<li class="menu-product mv-product">
<article class="mv-card">
@if(is_string($productImage) && $productImage !== '')
<div class="menu-product-image mv-photo">@include('themes.partials.product-image', ['src' => $productImage, 'alt' => '', 'eager' => ($noCover && $loop->parent->first && $loop->first)])</div>
@endif
<div class="mv-info">
<div class="mv-row">
<h3 class="mv-product-name">{{ $productName }}</h3>
<span class="mv-dots" aria-hidden="true"></span>
<p class="menu-price mv-price">{{ $productPrice }}</p>
</div>
@if(is_string($productDesc) && $productDesc !== '')
<p class="mv-product-desc">{{ $productDesc }}</p>
@endif
@if(!$available)
<p class="mv-soldout"><span>Tükendi</span></p>
@endif
</div>
</article>
</li>
@endforeach
</ul>
</section>
@endforeach
@endif
@endsection
