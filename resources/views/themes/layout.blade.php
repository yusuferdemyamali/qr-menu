{{-- Shared canonical theme shell. Single place that consumes the trusted
     backend $theme payload (key/variant/font_key/primary_color/
     is_custom_color/is_preview): body data attributes, head, business
     header and footer live here. data-layout mapping is defined ONLY here.
     Children (themes.menu / themes.page) provide shell-nav + shell-main. --}}
@php
  $t = is_array($theme ?? null) ? $theme : [];
  $themeKey = $t['key'] ?? 'minimal';
  $layoutMap = ['canvas'=>'swiss-list','espresso'=>'roast-card','noir'=>'vitrine','riviera'=>'magazine','botanica'=>'grove-grid','street'=>'poster','sakura'=>'index','patisserie'=>'soft-grid','azure'=>'coast-wide','bistro'=>'ledger'];
  $rawVariant = $t['variant'] ?? 'canvas';
  $variant = isset($layoutMap[$rawVariant]) ? $rawVariant : 'canvas';
  $layout = $layoutMap[$variant];
  $fontKey = $t['font_key'] ?? 'theme';
  $primary = $t['primary_color'] ?? '#4E5948';
  $isCustom = !empty($t['is_custom_color']);
  $isPreview = !empty($t['is_preview']);
  $scheme = $variant === 'noir' ? 'dark' : 'light';
  $pageData = $page ?? null;
  $isPageView = is_array($pageData);
  $menuData = $menu ?? null;
  $shellBusiness = $business ?? (is_array($menuData) ? ($menuData['business'] ?? []) : []);
  $shellName = is_array($shellBusiness) ? ($shellBusiness['name'] ?? __('themes.menu_kicker')) : __('themes.menu_kicker');
  $shellCover = is_array($shellBusiness) ? ($shellBusiness['cover_url'] ?? null) : null;
  $shellLogo = is_array($shellBusiness) ? ($shellBusiness['logo_url'] ?? null) : null;
  $shellDesc = is_array($shellBusiness) ? ($shellBusiness['description'] ?? null) : null;
  if ($isPageView) {
      $shellPageTitle = $pageData['title'] ?? __('themes.default_page_title');
      $shellTitle = $shellPageTitle . ' | ' . $shellName;
      $shellDescription = $shellDesc ?? $shellName;
  } else {
      $shellTitle = $shellName.' - '.__('themes.menu_kicker');
      $shellDescription = (is_array($menuData) && isset($menuData['business']['description'])) ? $menuData['business']['description'] : $shellName;
  }
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
@include('themes.partials.head-meta', ['headTitle' => $shellTitle, 'headDescription' => $shellDescription, 'headVariant' => $variant, 'headPrimary' => $primary, 'headScheme' => $scheme, 'isPreview' => $isPreview])
@if (isset($projectSite['home']))
<link rel="icon" href="{{ asset('logo/favicon.svg') }}" type="image/svg+xml">
@endif
</head>
<body class="mv-menu" data-theme="{{ $themeKey }}" data-variant="{{ $variant }}" data-font="{{ $fontKey }}" data-layout="{{ $layout }}"@if($isCustom) data-custom-color="true"@endif>
<a href="#icerik" class="mv-skip">{{ __('common.skip_to_content') }}</a>
@if(($is_demo_preview ?? false))
<div style="display:flex;justify-content:center;padding:12px 16px 0;">
<span style="display:inline-flex;align-items:center;min-height:32px;padding:4px 14px;border:1px solid #d8dcd3;border-radius:999px;background:#f2f3ee;color:#4c554a;font:500 13px/1.5 system-ui,-apple-system,sans-serif;">{{ __('themes.preview_banner') }}</span>
</div>
@endif
<header class="mv-header">
<div class="mv-wrap">
@if(is_string($shellCover) && $shellCover !== '')
<figure class="mv-cover"><img src="{{ $shellCover }}{{ str_contains($shellCover, '?') ? '&' : '?' }}w=1536" alt="" fetchpriority="high" class="mv-cover-img"></figure>
@endif
<div class="mv-identity">
@if(is_string($shellLogo) && $shellLogo !== '')
<img src="{{ $shellLogo }}{{ str_contains($shellLogo, '?') ? '&' : '?' }}w=96" srcset="{{ $shellLogo }}{{ str_contains($shellLogo, '?') ? '&' : '?' }}w=96 1x, {{ $shellLogo }}{{ str_contains($shellLogo, '?') ? '&' : '?' }}w=192 2x" alt="{{ __('themes.logo_alt', ['name' => $shellName]) }}" width="96" height="96" class="mv-logo">
@endif
<div class="mv-titles">
@if($isPageView)
<p class="mv-kicker">{{ __('themes.page_kicker') }}</p>
<p class="mv-name">{{ $shellName }}</p>
@else
<p class="mv-kicker">{{ __('themes.menu_kicker') }}</p>
<h1 class="mv-name">{{ $shellName }}</h1>
@if(is_string($shellDesc) && $shellDesc !== '')
<p class="mv-desc">{{ $shellDesc }}</p>
@endif
@endif
</div>
</div>
</div>
@include('partials.locale-switcher', ['variant' => 'menu'])
@if (isset($projectSite['home']))
<div class="mv-wrap"><a href="{{ $projectSite['home'] }}">{{ __('project-site.back_home') }}</a></div>
@endif
@yield('shell-nav')
</header>
<main id="icerik" tabindex="-1" class="mv-main">
<div class="mv-wrap">
@yield('shell-main')
</div>
</main>
<footer class="mv-footer">
<div class="mv-wrap"><p class="mv-footer-name">{{ $shellName }}</p>
{{-- Faz 10.2 Menuvilla mark: small, theme-compatible (brand tokens only,
     no new CSS), shown unless the tenant is both entitled to remove
     branding AND opted out ($show_branding from the renderers, CMS pages
     included via the same shared shell; defaults to visible). --}}
@if($show_branding ?? true)
<p class="mv-footer-brand" style="margin:8px 0 0;font-size:12px;line-height:1.5;color:var(--menu-muted, inherit);opacity:.85;">{{ __('themes.branding_mark') }}</p>
@endif
</div>
</footer>
</body>
</html>
