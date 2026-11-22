<?php

namespace App\Modules\QrCode;

use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;

/**
 * Fixed public-menu target for QR codes (Phase 07).
 *
 * The target is ALWAYS the exact canonical HTTPS root of the CURRENT tenant:
 * https://{persisted slug}.{config app.base_domain}/
 *
 * - The slug comes from the persisted tenant row in the server-side context,
 *   never from the request host, query string, forwarded headers or user
 *   input. The local APP_URL (which may be plain HTTP with a dev port)
 *   must NOT leak into the target: scheme is always https, no port suffix.
 * - The slug is immutable, so the target survives product/theme/page edits
 *   without reprinting the QR code.
 *
 * This intentionally does NOT reuse the general TenantUrl builder, whose
 * contract derives scheme/port from APP_URL.
 */
final class QrCodeTarget
{
    public static function url(?Tenant $tenant = null): string
    {
        $tenant ??= TenantContext::require();

        return 'https://'.$tenant->slug.'.'.((string) config('app.base_domain')).'/';
    }
}
