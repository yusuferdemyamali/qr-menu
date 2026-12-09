{{-- Shared in-page category navigation. Structure lives here once;
     each variant passes its own visual classes plus harness anchor
     .menu-category-nav on the nav. Links are real category anchors —
     no future-page placeholders. Params: $navClass, $listClass,
     $linkClass. data-num supports Riviera's numbered index. --}}
@if(!empty($menu['categories']))
<nav aria-label="{{ __('themes.nav_categories') }}" class="{{ $navClass }}">
<div class="{{ $listClass }}">
@foreach($menu['categories'] as $navCategory)
<a href="#kategori-{{ $navCategory['id'] }}" data-num="{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}" class="{{ $linkClass }}">{{ $navCategory['name'] }}</a>
@endforeach
</div>
</nav>
@endif
