{{-- Responsive product image (slot map lives ONLY here). Trusted $theme
     payload; canonical $src preserved with backend w-density appended
     (?v kept, & or ? separator). Tight list themes get a 128/256 density
     pair; large photo themes a single w=768. width/height mirror the
     CSS-allocated slot ratio; variant CSS stays authoritative for visible
     size. Params: $src, $alt, $eager. --}}
@php
  $t = is_array($theme ?? null) ? $theme : [];
  $iv = $t['variant'] ?? 'canvas';
  $slots = [
      'canvas' => [64, 64, 128],
      'botanica' => [88, 88, 128],
      'street' => [80, 80, 128],
      'sakura' => [56, 42, 128],
      'bistro' => [64, 64, 128],
      'riviera' => [96, 128, 128],
      'espresso' => [768, 432, 768],
      'noir' => [768, 432, 768],
      'patisserie' => [768, 480, 768],
      'azure' => [768, 432, 768],
  ];
  $slot = $slots[$iv] ?? $slots['canvas'];
  $sep = str_contains($src, '?') ? '&' : '?';
  $srcOne = $src . $sep . 'w=' . $slot[2];
@endphp
<img src="{{ $srcOne }}"@if($slot[2] === 128) srcset="{{ $srcOne }} 1x, {{ $src . $sep }}w=256 2x"@endif alt="{{ $alt ?? '' }}" width="{{ $slot[0] }}" height="{{ $slot[1] }}"@if(!empty($eager)) loading="eager" fetchpriority="high"@else loading="lazy"@endif decoding="async">
