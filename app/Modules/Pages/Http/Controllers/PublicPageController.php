<?php

namespace App\Modules\Pages\Http\Controllers;

use App\Modules\Pages\PageReader;
use App\Modules\Subscriptions\Services\PublicSubscriptionGate;
use App\Modules\Themes\PageThemeRenderer;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Public tenant page (Phase 06).
 *
 * Server-rendered Blade through the shared reader plus the resolved theme
 * payload — same contract as the public menu. Draft pages resolve to null
 * and answer 404 even for the signed-in owner: publication state is the
 * only gate, never the session. Unknown hosts 404 and known inactive
 * tenants 503 (neutral unavailable screen) in ResolveTenantHost before
 * this runs. No caching by deliberate choice
 * (revisited in Phase 09).
 */
class PublicPageController
{
    // NOTE: {pageSlug} is read from the route explicitly because the
    // {slug} domain placeholder occupies the first route parameter.
    public function show(Request $request, PublicSubscriptionGate $gate): View
    {
        $gate->ensureAvailable();

        $slug = $request->route('pageSlug');

        if (! is_string($slug)) {
            abort(404);
        }

        $page = PageReader::publicBySlug($slug);

        if ($page === null) {
            abort(404);
        }

        return PageThemeRenderer::render($page);
    }
}
