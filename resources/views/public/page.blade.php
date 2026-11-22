{{-- Public page dispatcher (Phase 06): $pageView is a trusted
     backend-allowlisted Blade path (themes.{minimal,premium,cafe}.page).
     $page keeps the verified shape ([{id,title,slug,blocks:[{id,type,data,
     sort_order,image_urls}]}]); $business is the shared profile array;
     $navigation is the ordered published page list ([{title,slug,url}]).
     No queries or filtering happen here. --}}
@include($pageView, ['page' => $page, 'business' => $business, 'navigation' => $navigation ?? [], 'theme' => $theme])
