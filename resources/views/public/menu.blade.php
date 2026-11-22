{{-- Public menu dispatcher (Phase 05 menu, Phase 06 navigation seam):
     $theme['view'] is a backend-allowlisted Blade path (themes.minimal.menu,
     themes.premium.menu or themes.cafe.menu). $menu keeps the shared
     normalized shape; $navigation is the ordered published page list
     ([{title,slug,url}]) or [] when the backend omits it. No queries or
     filtering happen here. --}}
@include($theme['view'], ['menu' => $menu, 'theme' => $theme, 'navigation' => $navigation ?? []])
