{{-- Shared document head (canonical shell only). Consumes pre-resolved
     vars from themes.layout: $headTitle, $headDescription, $headVariant,
     $headPrimary, $headScheme, $isPreview. $theme['font_css'] (nullable,
     e.g. 'theme-fonts/noto-serif.css') loads the explicitly chosen cross-
     theme font in addition to the variant CSS; it is skipped when the
     variant already imports it. Guest gets exactly the common CSS plus
     the selected variant (plus the chosen font when distinct). --}}
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta property="og:locale" content="{{ \App\Modules\I18n\Locales::ogLocale() }}">
<meta property="og:locale:alternate" content="{{ app()->getLocale() === 'tr' ? 'en_US' : 'tr_TR' }}">
<title>{{ $headTitle }}</title>
<meta name="description" content="{{ $headDescription }}">
@if(!empty($isPreview))
<meta name="robots" content="noindex, nofollow">
@endif
@php
  $headStyles = ['resources/css/themes/menu.css', 'resources/css/themes/' . $headVariant . '.css'];
  $headFontCss = is_array($theme ?? null) ? ($theme['font_css'] ?? null) : null;
  $variantFontImports = [
      'canvas' => ['theme-fonts/manrope.css', 'theme-fonts/inter.css'],
      'espresso' => ['theme-fonts/fraunces.css', 'theme-fonts/dm-sans.css'],
      'noir' => ['theme-fonts/playfair-display.css', 'theme-fonts/inter.css'],
      'riviera' => ['theme-fonts/lora.css', 'theme-fonts/dm-sans.css'],
      'botanica' => ['theme-fonts/manrope.css', 'theme-fonts/dm-sans.css'],
      'street' => ['theme-fonts/barlow-condensed.css', 'theme-fonts/inter.css'],
      'sakura' => ['theme-fonts/noto-serif.css', 'theme-fonts/noto-sans.css'],
      'patisserie' => ['theme-fonts/cormorant-garamond.css', 'theme-fonts/dm-sans.css'],
      'azure' => ['theme-fonts/outfit.css', 'theme-fonts/dm-sans.css'],
      'bistro' => ['theme-fonts/bodoni-moda.css', 'theme-fonts/inter.css'],
  ];
  if (is_string($headFontCss) && preg_match('#^theme-fonts/[a-z0-9-]+\.css$#', $headFontCss) === 1 && ! in_array($headFontCss, $variantFontImports[$headVariant] ?? [], true)) {
      $headStyles[] = 'resources/css/' . $headFontCss;
  }
@endphp
@vite($headStyles)
<style>
:root { --theme-primary: {{ $headPrimary }}; }
html { color-scheme: {{ $headScheme }}; }
</style>
