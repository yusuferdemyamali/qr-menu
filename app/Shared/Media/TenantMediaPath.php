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

    /**
     * Server-owned product image path contract (Phase 04).
     *
     * Product files live at tenants/{tenantId}/products/{uuid}.{ext} where
     * ext is jpg|png|webp (uploads are normalized to jpg, never jpeg). Same
     * fail-closed semantics as branding: anything else is treated as a
     * missing reference, never an error leak.
     */
    public static function isProductOwnedBy(string $path, int $tenantId): bool
    {
        if (str_contains($path, "\0")) {
            return false;
        }

        $pattern = '/\Atenants\/'.$tenantId.'\/products\/'
            .'[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'
            .'\.(jpg|png|webp)\z/';

        return (bool) preg_match($pattern, $path);
    }

    /**
     * Server-owned page block image contract (Phase 06, additive).
     *
     * Block files live at tenants/{tenantId}/pages/{uuid}.{ext} where ext
     * is jpg|png|webp. Same fail-closed semantics as branding/products:
     * anything else is treated as a missing reference, never an error leak.
     */
    public static function isPageOwnedBy(string $path, int $tenantId): bool
    {
        if (str_contains($path, "\0")) {
            return false;
        }

        $pattern = '/\Atenants\/'.$tenantId.'\/pages\/'
            .'[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'
            .'\.(jpg|png|webp)\z/';

        return (bool) preg_match($pattern, $path);
    }
}
