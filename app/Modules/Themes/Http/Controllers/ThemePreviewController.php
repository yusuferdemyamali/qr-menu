<?php

namespace App\Modules\Themes\Http\Controllers;

use App\Modules\Themes\MenuThemeRenderer;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Read-only live preview (Phase 05) for the owner panel iframe.
 *
 * Same renderer entry, same normalized reader and same top-level Blade
 * view as the public menu — only the $theme payload carries the
 * per-field query override. Never persists, never redirects, never flashes
 * hostile input back; invalid fields fall back silently per field.
 */
class ThemePreviewController
{
    public function show(Request $request): Response
    {
        // The View itself is the response content: Laravel renders it but
        // keeps it as the original, so tests can assert the shared renderer
        // entry (view + data) directly.
        return response(
            MenuThemeRenderer::preview(
                $request->query('theme_key'),
                $request->query('primary_color'),
                $request->query('font_key')
            ),
            200,
            [
                'Content-Type' => 'text/html; charset=UTF-8',
                'Cache-Control' => 'private, no-store',
                'X-Robots-Tag' => 'noindex',
                'X-Frame-Options' => 'SAMEORIGIN',
            ]
        );
    }
}
