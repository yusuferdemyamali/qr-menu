<?php

namespace App\Shared\Media;

/**
 * Server-owned branding path contract.
 *
 * Every branding file lives at tenants/{tenantId}/branding/{uuid}.{ext}.
 * This single predicate decides whether a stored DB reference may be read,
 * served or deleted. Anything else — traversal, absolute paths, URLs,
 * encoded input, sibling-tenant prefixes, unexpected extensions — is
 * rejected and treated as a missing reference (404), never an error leak.
 */
final class TenantMediaPath
{
    /**
     * Maps a public kind to its tenants-row field, or null for anything else.
     */
    public static function fieldForKind(string $kind): ?string
    {
        return match ($kind) {
            'logo' => 'logo_path',
            'cover' => 'cover_path',
            default => null,
        };
    }

    public static function isOwnedBy(string $path, int $tenantId): bool
    {
        if (str_contains($path, "\0")) {
            return false;
        }

        $pattern = '/\Atenants\/'.$tenantId.'\/branding\/'
            .'[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'
            .'\.(jpg|jpeg|png|webp)\z/';

        return (bool) preg_match($pattern, $path);
    }
}
