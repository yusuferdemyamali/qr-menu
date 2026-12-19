{{-- Shared page navigation (Phase 06). Receives the ordered published
      page list from the backend — never builds URLs or filters here.
      Params: $navigation ([{title,slug,url}]), $navClass, $listClass,
      $linkClass, $showHome (bool, shows root Menü link on pages),
      $currentSlug (string|null, marks the open page). --}}
@if(($showHome ?? false) || !empty($navigation ?? []))
<nav aria-label="{{ __('themes.nav_pages') }}" class="{{ $navClass }}">
<div class="{{ $listClass }}">
@if($showHome ?? false)
<a href="/"@if(($currentSlug ?? null) === null) aria-current="page"@endif class="{{ $linkClass }}">{{ __('themes.nav_home') }}</a>
@endif
@foreach(($navigation ?? []) as $navItem)
<a href="{{ $navItem['url'] }}"@if(($currentSlug ?? null) === ($navItem['slug'] ?? null)) aria-current="page"@endif class="{{ $linkClass }}">{{ $navItem['title'] }}</a>
@endforeach
</div>
</nav>
@endif
