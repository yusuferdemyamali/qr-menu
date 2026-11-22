{{-- Public menu dispatcher (Phase 05): $theme['view'] is a trusted
     backend-allowlisted Blade path (themes.minimal.menu,
     themes.premium.menu or themes.cafe.menu). $menu keeps the shared
     normalized shape; no queries or filtering happen here. --}}
@include($theme['view'], ['menu' => $menu, 'theme' => $theme])
