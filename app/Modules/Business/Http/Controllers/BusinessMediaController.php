<?php

namespace App\Modules\Business\Http\Controllers;

use App\Modules\Subscriptions\Services\PublicSubscriptionGate;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use App\Shared\Media\MediaResponse;
use App\Shared\Media\TenantImageRendition;
use App\Shared\Media\TenantMediaPath;
use App\Shared\Media\TenantMediaStorage;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Public tenant branding images (Phase 03).
 *
 * No auth by design — these are the already-public business visuals. The
 * tenant comes only from the active host context (unknown hosts 404,
 * known inactive tenants 503 in Phase 08 middleware before this runs).
 * The stored DB reference is re-read fresh per request, ownership/UUID/extension re-validated, and a
 * poisoned, missing or foreign reference answers 404 without leaking.
 *
 * WS-C / PERF-002: served as `private, max-age=0, must-revalidate` with a
 * strong ETag (see MediaResponse). The tenant/ownership checks below still
 * run on every request BEFORE any 304 shortcut, so tenant deactivation or a
 * branding replacement takes effect on the next request; repeat views skip
 * the image body via ETag revalidation instead of re-downloading bytes. No
 * long-lived public/immutable cache is used; bytes already delivered cannot
 * be revoked.
 */
class BusinessMediaController
{
    // NOTE: {kind} is read from the route explicitly because the {slug}
    // domain placeholder occupies the first route parameter and non-class
    // controller arguments resolve positionally.
    public function show(Request $request, PublicSubscriptionGate $gate): StreamedResponse|Response
    {
        $gate->ensureAvailable();

        $kind = (string) $request->route('kind');
        $field = TenantMediaPath::fieldForKind($kind);

        if ($field === null) {
            abort(404);
        }

        $tenant = TenantContext::require();
        $tenantId = (int) $tenant->getKey();

        $path = Tenant::query()->whereKey($tenantId)->value($field);

        if (! is_string($path) || ! TenantMediaPath::isOwnedBy($path, $tenantId)) {
            abort(404);
        }

        try {
            $disk = TenantMediaStorage::disk();

            if (! $disk->exists($path)) {
                abort(404);
            }

            $size = $disk->size($path);
        } catch (Throwable) {
            abort(404);
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        /** @var array<string, string> $map */
        $map = config('business.mime_extension_map', []);
        $mime = array_search($extension, $map, true);

        if (! is_string($mime)) {
            abort(404);
        }

        $edge = $kind === 'logo'
            ? TenantImageRendition::requestedEdge($request, ['96', '192'])
            : TenantImageRendition::requestedEdge($request, ['1536']);

        return MediaResponse::image(
            $request,
            MediaResponse::etag($path, $edge, $size),
            $mime,
            MediaResponse::PUBLIC_CACHE,
            fn (): array => TenantImageRendition::open($disk, $path, $size, $mime, $edge),
        );
    }
}
