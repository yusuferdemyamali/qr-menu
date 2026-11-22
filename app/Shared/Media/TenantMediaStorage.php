<?php

namespace App\Shared\Media;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LogicException;
use Throwable;

/**
 * Private tenant media storage.
 *
 * Only the allowlisted BUSINESS_MEDIA_DISK (local default, s3) is ever
 * resolved — never the direct public disk, a symlink or a bucket URL.
 * Filenames are always server-generated (UUID); client paths, disks and
 * extensions are never trusted for storage.
 */
final class TenantMediaStorage
{
    public static function disk(): Filesystem
    {
        $disk = (string) config('business.media_disk', 'local');

        /** @var array<int, string> $allowed */
        $allowed = config('business.allowed_media_disks', ['local', 's3']);

        if (! in_array($disk, $allowed, true)) {
            throw new LogicException('Unsupported business media disk.');
        }

        return Storage::disk($disk);
    }

    public static function extensionForMime(string $mime): ?string
    {
        /** @var array<string, string> $map */
        $map = config('business.mime_extension_map', []);

        return $map[$mime] ?? null;
    }

    /**
     * Store an already-validated upload under a fresh UUID path.
     *
     * Returns the stored path, or null when the IO itself failed (caller
     * cleans up any sibling staged file and turns this into a field error).
     */
    public static function stage(UploadedFile $file, int $tenantId): ?string
    {
        $extension = self::extensionForMime((string) $file->getMimeType());

        if ($extension === null) {
            return null;
        }

        $path = 'tenants/'.$tenantId.'/branding/'.Str::uuid()->toString().'.'.$extension;

        if (! TenantMediaPath::isOwnedBy($path, $tenantId)) {
            return null;
        }

        try {
            $stored = self::disk()->putFileAs(
                'tenants/'.$tenantId.'/branding',
                $file,
                basename($path)
            );

            if (! is_string($stored)) {
                return null;
            }

            return TenantMediaPath::isOwnedBy($stored, $tenantId) ? $stored : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Delete a stored reference only when it is owned by the tenant.
     * Missing files count as done; IO failures return false (caller logs a
     * tenant-ID-only warning and keeps the request successful).
     */
    public static function deleteOwned(string $path, int $tenantId): bool
    {
        if (! TenantMediaPath::isOwnedBy($path, $tenantId)) {
            return false;
        }

        try {
            $disk = self::disk();

            if (! $disk->exists($path)) {
                return true;
            }

            return (bool) $disk->delete($path);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Ownership predicate for product images (Phase 04 convenience alias).
     */
    public static function isProductOwnedBy(string $path, int $tenantId): bool
    {
        return TenantMediaPath::isProductOwnedBy($path, $tenantId);
    }

    /**
     * Store an already-validated product upload under a fresh UUID path in
     * tenants/{tenantId}/products/. Same fail-closed contract as branding:
     * returns the stored path, or null when the IO itself failed.
     */
    public static function stageProduct(UploadedFile $file, int $tenantId): ?string
    {
        $extension = self::extensionForMime((string) $file->getMimeType());

        // The shared mime map already normalizes image/jpeg to jpg, matching
        // the products/{uuid}.jpg|png|webp path contract.
        if ($extension === null) {
            return null;
        }

        $path = 'tenants/'.$tenantId.'/products/'.Str::uuid()->toString().'.'.$extension;

        if (! TenantMediaPath::isProductOwnedBy($path, $tenantId)) {
            return null;
        }

        try {
            $stored = self::disk()->putFileAs(
                'tenants/'.$tenantId.'/products',
                $file,
                basename($path)
            );

            if (! is_string($stored)) {
                return null;
            }

            return TenantMediaPath::isProductOwnedBy($stored, $tenantId) ? $stored : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Delete a stored product reference only when owned by the tenant.
     * Missing files count as done; IO failures return false.
     */
    public static function deleteProductOwned(string $path, int $tenantId): bool
    {
        if (! TenantMediaPath::isProductOwnedBy($path, $tenantId)) {
            return false;
        }

        try {
            $disk = self::disk();

            if (! $disk->exists($path)) {
                return true;
            }

            return (bool) $disk->delete($path);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Single directory listing of the tenant product folder, keyed as a set.
     *
     * Lets readers resolve many image URLs with one listing + membership
     * instead of N exists() calls. IO failure returns an empty set, which
     * callers treat as "no image" (null URLs), never an error.
     *
     * @return array<string, true>
     */
    public static function existingProductPaths(int $tenantId): array
    {
        try {
            $files = self::disk()->files('tenants/'.$tenantId.'/products');
        } catch (Throwable) {
            return [];
        }

        $set = [];

        foreach ($files as $file) {
            if (TenantMediaPath::isProductOwnedBy((string) $file, $tenantId)) {
                $set[(string) $file] = true;
            }
        }

        return $set;
    }

    /**
     * Ownership predicate for page block images (Phase 06 convenience alias).
     */
    public static function isPageOwnedBy(string $path, int $tenantId): bool
    {
        return TenantMediaPath::isPageOwnedBy($path, $tenantId);
    }

    /**
     * Store an already-validated page block upload under a fresh UUID path
     * in tenants/{tenantId}/pages/. Same fail-closed contract as
     * branding/products: returns the stored path, or null when the IO
     * itself failed.
     */
    public static function stagePage(UploadedFile $file, int $tenantId): ?string
    {
        $extension = self::extensionForMime((string) $file->getMimeType());

        if ($extension === null) {
            return null;
        }

        $filename = Str::uuid()->toString().'.'.$extension;

        if (! TenantMediaPath::isPageOwnedBy('tenants/'.$tenantId.'/pages/'.$filename, $tenantId)) {
            return null;
        }

        try {
            $stored = self::disk()->putFileAs(
                'tenants/'.$tenantId.'/pages',
                $file,
                $filename
            );

            if (! is_string($stored)) {
                return null;
            }

            return TenantMediaPath::isPageOwnedBy($stored, $tenantId) ? $stored : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Delete a stored page block reference only when owned by the tenant.
     * Missing files count as done; IO failures return false.
     */
    public static function deletePageOwned(string $path, int $tenantId): bool
    {
        if (! TenantMediaPath::isPageOwnedBy($path, $tenantId)) {
            return false;
        }

        try {
            $disk = self::disk();

            if (! $disk->exists($path)) {
                return true;
            }

            return (bool) $disk->delete($path);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Single directory listing of the tenant page folder, keyed as a set.
     *
     * Lets readers resolve many block image URLs with one listing +
     * membership instead of N exists() calls. IO failure returns an empty
     * set, which callers treat as "no image" (null URLs), never an error.
     *
     * @return array<string, true>
     */
    public static function existingPagePaths(int $tenantId): array
    {
        try {
            $files = self::disk()->files('tenants/'.$tenantId.'/pages');
        } catch (Throwable) {
            return [];
        }

        $set = [];

        foreach ($files as $file) {
            if (TenantMediaPath::isPageOwnedBy((string) $file, $tenantId)) {
                $set[(string) $file] = true;
            }
        }

        return $set;
    }
}
