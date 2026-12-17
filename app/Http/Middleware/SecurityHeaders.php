<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * SEC-001: layered browser security headers for every web response.
 *
 * One policy, three surfaces (all same-origin, nothing external is loaded
 * by the application — assets are Vite-built/self-hosted):
 *
 * - Management/auth surfaces (tenant /yonetim*, root /kayit, /giris,
 *   /admin*): frame-ancestors 'none' + X-Frame-Options DENY so the panel
 *   can never be framed by another site. The one exception is the owner
 *   theme-preview document (/yonetim/gorunum/onizleme), which the panel
 *   itself embeds in an iframe: it keeps 'self'/SAMEORIGIN (its controller
 *   already sends SAMEORIGIN; an existing header is never overwritten).
 * - Public surfaces (tenant menu/page, /demo, landing, media): 'self'
 *   framing only. Read-only, but still not embeddable cross-origin.
 *
 * CSP is built from what the app actually loads: same-origin Vite assets,
 * self-hosted fonts, data:/blob: images. Public Blade pages load no
 * inline script, so their script-src has no 'unsafe-inline'; the Inertia
 * shell (app.blade.php) contains one small inline appearance script whose
 * content varies with the cookie-derived appearance value, so hashing is
 * not stable there and the management surface keeps 'unsafe-inline' for
 * scripts. Inline <style> blocks/attributes exist in the shared theme
 * shell (dynamic primary color), so style-src keeps 'unsafe-inline' on
 * public pages. No external origin is allowlisted in production; in
 * debug (local Vite dev server) the loopback Vite origin + ws:// HMR are
 * added so `npm run dev` keeps working — never in production.
 *
 * HSTS is sent only on production HTTPS responses (request actually
 * secure), max-age one year, WITHOUT preload and WITHOUT
 * includeSubDomains: operators opt into broader transport commitments
 * deliberately, per deployment. Headers already set by a controller
 * (QR download CSP, preview X-Frame-Options, media cache policy) are
 * respected and never replaced.
 */
class SecurityHeaders
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $this->apply($request, $response);

        return $response;
    }

    private function apply(Request $request, Response $response): void
    {
        $isPreview = $request->is('yonetim/gorunum/onizleme');
        $isManagement = $this->isManagement($request);

        if (! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', $this->contentSecurityPolicy($request, $isManagement));
        }

        if ($isPreview) {
            // The owner panel frames this document same-origin by design.
            $this->setIfAbsent($response, 'X-Frame-Options', 'SAMEORIGIN');
        } elseif ($isManagement) {
            $this->setIfAbsent($response, 'X-Frame-Options', 'DENY');
        } else {
            $this->setIfAbsent($response, 'X-Frame-Options', 'SAMEORIGIN');
        }

        $this->setIfAbsent($response, 'X-Content-Type-Options', 'nosniff');
        $this->setIfAbsent($response, 'Referrer-Policy', 'strict-origin-when-cross-origin');
        $this->setIfAbsent($response, 'Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');

        if (app()->environment('production') && $request->isSecure()) {
            $this->setIfAbsent(
                $response,
                'Strict-Transport-Security',
                'max-age=31536000'
            );
        }
    }

    private function isManagement(Request $request): bool
    {
        return $request->is('yonetim', 'yonetim/*', 'admin', 'admin/*', 'kayit', 'giris');
    }

    private function contentSecurityPolicy(Request $request, bool $isManagement): string
    {
        $frameAncestors = $request->is('yonetim/gorunum/onizleme')
            ? "'self'"
            : ($isManagement ? "'none'" : "'self'");

        $scriptSrc = ["'self'"];
        $styleSrc = ["'self'", "'unsafe-inline'"];
        $connectSrc = ["'self'"];
        $imgSrc = ["'self'", 'data:', 'blob:'];
        $fontSrc = ["'self'", 'data:'];

        // Inertia shell (app.blade.php) ships one small inline appearance
        // script; public Blade pages ship none.
        if ($isManagement) {
            $scriptSrc[] = "'unsafe-inline'";
        }

        // Local Vite dev server only (never production): scripts/styles/
        // fonts/images come from the loopback dev origin and HMR needs a
        // websocket. Loopback-only by design — a phone/LAN-IP or `--https`
        // dev origin is not covered (dev cosmetics/HMR only, documented).
        if (app()->environment('local')) {
            $devOrigins = ['http://127.0.0.1:5173', 'http://localhost:5173'];
            $scriptSrc = [...$scriptSrc, ...$devOrigins, "'unsafe-eval'"];
            $styleSrc = [...$styleSrc, ...$devOrigins];
            $imgSrc = [...$imgSrc, ...$devOrigins];
            $fontSrc = [...$fontSrc, ...$devOrigins];
            $connectSrc = [...$connectSrc, ...$devOrigins, 'ws://127.0.0.1:5173', 'ws://localhost:5173'];
        }

        $directives = [
            "default-src 'self'",
            'script-src '.implode(' ', $scriptSrc),
            'style-src '.implode(' ', $styleSrc),
            'img-src '.implode(' ', $imgSrc),
            'font-src '.implode(' ', $fontSrc),
            "media-src 'self' data: blob:",
            'connect-src '.implode(' ', $connectSrc),
            // The panel embeds the same-origin theme preview in an iframe;
            // public pages embed nothing.
            "frame-src 'self'",
            "worker-src 'self' blob:",
            "manifest-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            'frame-ancestors '.$frameAncestors,
        ];

        if ($request->isSecure()) {
            $directives[] = 'upgrade-insecure-requests';
        }

        return implode('; ', $directives);
    }

    private function setIfAbsent(Response $response, string $name, string $value): void
    {
        if (! $response->headers->has($name)) {
            $response->headers->set($name, $value);
        }
    }
}
