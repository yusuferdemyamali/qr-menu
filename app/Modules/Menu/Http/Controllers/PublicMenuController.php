<?php

namespace App\Modules\Menu\Http\Controllers;

use App\Modules\Subscriptions\Services\PublicSubscriptionGate;
use App\Modules\Themes\MenuThemeRenderer;
use Illuminate\Contracts\View\View;

/**
 * Public tenant menu root (Phase 04; themed in Phase 05).
 *
 * Server-rendered Blade with the normalized $menu array from the shared
 * reader plus the resolved $theme payload. Unknown hosts 404 and known
 * inactive tenants 503 (neutral unavailable screen) in ResolveTenantHost
 * before this runs. No caching by deliberate choice
 * (revisited in Phase 09).
 */
class PublicMenuController
{
    public function show(PublicSubscriptionGate $gate): View
    {
        $gate->ensureAvailable();

        // Public path: demo content never reaches visitors — the untouched
        // reader array with an explicit non-demo flag.
        return MenuThemeRenderer::render(null, false, null, false);
    }
}
