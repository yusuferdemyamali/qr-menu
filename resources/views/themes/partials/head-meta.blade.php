{{-- Shared document head (canonical shell only). Consumes pre-resolved
     vars from themes.layout: $headTitle, $headDescription, $headVariant,
     $headPrimary, $headScheme, $isPreview. No maps, no app.css branch.
     Guest gets exactly the common CSS plus the selected variant. --}}
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $headTitle }}</title>
<meta name="description" content="{{ $headDescription }}">
@if(!empty($isPreview))
<meta name="robots" content="noindex, nofollow">
@endif
@vite(['resources/css/themes/menu.css', 'resources/css/themes/' . $headVariant . '.css'])
<style>
:root { --theme-primary: {{ $headPrimary }}; }
html { color-scheme: {{ $headScheme }}; }
</style>
