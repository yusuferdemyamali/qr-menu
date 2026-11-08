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
}
