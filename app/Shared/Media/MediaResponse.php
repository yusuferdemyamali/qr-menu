<?php

namespace App\Shared\Media;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Shared image response builder for tenant media (public + owner routes).
 *
 * WS-C / PERF-002: public media stays authorization-gated on every request
 * (hidden product/category, unpublished page, inactive/expired tenant are
 * decided BEFORE this helper runs), so the public cache policy cannot be a
 * long-lived immutable one: hiding or deactivation must take effect on the
 * next request. Instead each response carries a strong ETag derived from
 * the server-owned path + rendition edge + source size; a repeat visit
 * revalidates (`If-None-Match`) and receives `304 Not Modified` with zero
 * body bytes, while the backend still re-runs the access checks.
 *
 * The URL is already content-versioned (`?v=sha1(path)` and a new UUID per
 * replacement), so the ETag only changes when the stored path or the
 * requested rendition edge changes. `?v=` is never trusted for lookups.
 *
 * The conditional check happens BEFORE the bytes are opened/rendered: a
 * revalidation hit performs no rendition decode and (on object storage) no
 * object GET.
 *
 * `Last-Modified` is intentionally not emitted: an mtime lookup is an extra
 * storage round-trip on S3/R2 and a one-second-granularity timestamp is
 * weaker than the content-derived ETag (a same-second replacement would be
 * missed). ETag alone gives exact revalidation.
 */
final class MediaResponse
{
    /**
     * Public media: browser may keep the bytes, but must revalidate before
     * every reuse. This keeps instant visibility/tenant revocation while
     * turning repeat views into 304 responses (no image transfer).
     */
    public const string PUBLIC_CACHE = 'private, max-age=0, must-revalidate';

    /**
     * Authenticated owner media: private, short-lived; the tenant/owner
     * gate is re-checked per request.
     */
    public const string OWNER_CACHE = 'private, max-age=3600';

    public static function etag(string $path, ?int $edge, int $size): string
    {
        return '"'.substr(hash('sha256', $path.'|'.($edge ?? 'original').'|'.$size), 0, 32).'"';
    }

    /**
     * Build either a 304 Not Modified response (condition matched) or a
     * streamed 200 carrying the image bytes.
     *
     * @param  Closure(): array{0: Closure(): void, 1: int}  $open  opens/renders the representation
     *                                                              and returns [sender, bytes]
     */
    public static function image(
        Request $request,
        string $etag,
        string $mime,
        string $cacheControl,
        Closure $open,
    ): StreamedResponse|Response {
        $headers = [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => $cacheControl,
            'ETag' => $etag,
        ];

        // Symfony's isNotModified() sets 304 and strips body headers; use a
        // plain Response for the probe so a 304 never carries a stream.
        $probe = new Response('', 200, $headers);

        if ($probe->isNotModified($request)) {
            return $probe;
        }

        try {
            [$send, $size] = $open();
        } catch (Throwable) {
            abort(404);
        }

        return new StreamedResponse($send, 200, [
            ...$headers,
            'Content-Length' => (string) $size,
        ]);
    }
}
