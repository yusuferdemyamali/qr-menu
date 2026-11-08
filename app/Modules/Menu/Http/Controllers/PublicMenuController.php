<?php

namespace App\Modules\Menu\Http\Controllers;

use App\Modules\Menu\BusinessMenuReader;
use Illuminate\Contracts\View\View;

/**
 * Public tenant menu root (Phase 04).
 *
 * Server-rendered Blade with the normalized $menu array from the shared
 * reader (business, visible categories/products, is_empty). Unknown or
 * inactive hosts 404 in ResolveTenantHost before this runs. No caching by
 * deliberate choice (revisited in Phase 09).
 */
class PublicMenuController
{
    public function show(): View
    {
        return view('public.menu', [
            'menu' => BusinessMenuReader::forCurrent()->toArray(),
        ]);
    }
}
