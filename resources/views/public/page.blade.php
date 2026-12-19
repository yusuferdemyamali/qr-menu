{{-- Public page dispatcher: $pageView is the trusted
     backend-allowlisted canonical path 'themes.page'. $page keeps the
     verified shape ([{id,title,slug,blocks:[{id,type,data,sort_order,
     image_urls}]}]); $business is the shared profile array;
     $navigation is the ordered published page list ([{title,slug,url}]).
     No queries or filtering happen here. --}}
@include($pageView, ['page' => $page, 'business' => $business, 'navigation' => $navigation ?? [], 'theme' => $theme, 'is_demo_preview' => ($is_demo_preview ?? false), 'show_branding' => ($show_branding ?? true)])
