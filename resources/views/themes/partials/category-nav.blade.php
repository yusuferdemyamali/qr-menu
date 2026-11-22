{{-- Shared in-page category navigation (Phase 05). Structure lives here
     once; each theme passes its own visual classes. Links are the real
     category anchors of the current menu — no future-page placeholders.
     Params: $navClass (nav), $listClass (scroll row), $linkClass (anchor). --}}
@if(!empty($menu['categories']))
<nav aria-label="Kategoriler" class="{{ $navClass }}">
<div class="{{ $listClass }}">
@foreach($menu['categories'] as $navCategory)
<a href="#kategori-{{ $navCategory['id'] }}" class="{{ $linkClass }}">{{ $navCategory['name'] }}</a>
@endforeach
</div>
</nav>
@endif
