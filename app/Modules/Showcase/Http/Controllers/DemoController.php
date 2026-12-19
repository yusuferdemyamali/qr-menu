<?php

namespace App\Modules\Showcase\Http\Controllers;

use App\Modules\Showcase\DemoShowcase;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Base-domain live demo: GET /demo (optional ?theme= registry key).
 *
 * Stateless and read-only: renders the synthetic Avlu menu through the
 * real public.menu Blade. No auth, no database writes, no session
 * mutation — safe to link from the platform landing gallery.
 */
final class DemoController
{
    public function __invoke(Request $request): View
    {
        return DemoShowcase::view($request->query('theme'));
    }
}
