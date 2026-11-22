{{-- Shared document head for all public themes (Phase 05 menu, Phase 06 pages).
     Identical SEO/meta/bootstrap lines; per-theme <style> stays in each
     theme file. Receives $theme plus either $menu (menu root, output
     unchanged) or $page + $business (page view). Actual content
     only — no placeholder slots. --}}
@php
  $headMenu = $menu ?? null;
  $headPage = $page ?? null;
  $headBusiness = $business ?? (is_array($headMenu) ? ($headMenu['business'] ?? null) : null);
  $headBusinessName = is_array($headBusiness) ? ($headBusiness['name'] ?? 'Menü') : 'Menü';
  $headBusinessDescription = is_array($headBusiness) ? ($headBusiness['description'] ?? null) : null;
  if (is_array($headPage)) {
      $headTitle = ($headPage['title'] ?? 'Sayfa') . ' | ' . $headBusinessName;
      $headDescription = $headBusinessDescription ?? $headBusinessName;
  } else {
      $headTitle = $headBusinessName . ' - Menü';
      $headDescription = is_array($headMenu) ? (($headMenu['business']['description'] ?? null) ?? $headBusinessName) : $headBusinessName;
  }
@endphp
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $headTitle }}</title>
<meta name="description" content="{{ $headDescription }}">
@if(($theme['is_preview'] ?? false))
<meta name="robots" content="noindex, nofollow">
@endif
@vite(['resources/css/app.css'])
