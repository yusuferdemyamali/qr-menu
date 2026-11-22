{{-- Shared document head for all public menu themes (Phase 05).
     Identical SEO/meta/bootstrap lines; per-theme <style> stays in each
     theme file. Receives $menu + $theme from the caller. Actual content
     only — no placeholder slots. --}}
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ ($menu['business']['name'] ?? 'Menü') }} - Menü</title>
<meta name="description" content="{{ ($menu['business']['description'] ?? ($menu['business']['name'] ?? 'Menü')) }}">
@if(($theme['is_preview'] ?? false))
<meta name="robots" content="noindex, nofollow">
@endif
@vite(['resources/css/app.css'])
