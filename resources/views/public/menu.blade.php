{{-- Public menu dispatcher: $theme['view'] is the backend-allowlisted
     canonical path 'themes.menu'. $menu keeps the shared normalized
     shape; $navigation is the ordered published page list
     ([{title,slug,url}]) or [] when the backend omits it. No queries or
     filtering happen here. --}}
@include($theme['view'], ['menu' => $menu, 'theme' => $theme, 'navigation' => $navigation ?? [], 'is_demo_preview' => ($is_demo_preview ?? false), 'show_branding' => ($show_branding ?? true)])
