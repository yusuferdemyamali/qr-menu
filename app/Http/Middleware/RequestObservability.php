<?php

namespace App\Http\Middleware;

use App\Modules\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Correlation ID + bounded slow-request visibility (WS-E / REL-001).
 *
 * Runs globally on every request (including health probes) but stays
 * cheap: one id validation/generation, one response header, and at most
 * one warning log line when a non-health request exceeds the configured
 * threshold. It never logs query strings, bodies, headers or raw paths
 * (route patterns only — a password-reset URL carries its token in the
 * path), and it never touches tenant resolution or session state.
 */
class RequestObservability
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $startedAt = microtime(true);
        $requestId = $this->requestId($request);

        $request->attributes->set('request_id', $requestId);
        Log::shareContext(['request_id' => $requestId]);

        $response = $next($request);

        $response->headers->set('X-Request-Id', $requestId);

        $this->logSlowRequest($request, $response, (int) round((microtime(true) - $startedAt) * 1000));

        return $response;
    }

    private function requestId(Request $request): string
    {
        $incoming = $request->headers->get('X-Request-Id');

        // Accept a bounded, header-safe inbound id for correlation across
        // proxies; anything else (absent, oversized, control chars) is
        // replaced with a fresh UUID rather than trusted verbatim.
        if (is_string($incoming) && preg_match('/^[A-Za-z0-9][A-Za-z0-9\-_]{7,63}$/', $incoming) === 1) {
            return $incoming;
        }

        return (string) Str::uuid();
    }

    private function logSlowRequest(Request $request, Response $response, int $durationMs): void
    {
        $threshold = (int) config('observability.slow_request_ms', 1500);

        if ($threshold <= 0 || $durationMs < $threshold) {
            return;
        }

        // Health probes are orchestrator polling, not traffic signal.
        if (in_array($request->path(), ['up', 'ready'], true)) {
            return;
        }

        Log::warning('http.slow_request', [
            'method' => $request->method(),
            // Route pattern only (e.g. "yonetim/sifre-sifirla/{token}");
            // raw paths can embed secrets such as password-reset tokens.
            'route' => $request->route()?->uri() ?? 'unmatched',
            'status' => $response->getStatusCode(),
            'duration_ms' => $durationMs,
            'tenant_id' => TenantContext::id(),
            'request_id' => $request->attributes->get('request_id'),
        ]);
    }
}
