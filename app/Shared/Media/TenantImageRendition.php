<?php

namespace App\Shared\Media;

use Closure;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

final class TenantImageRendition
{
    // Product photos and logos are limited to 2 MiB and 4096 px per axis.
    // A smaller pixel budget keeps the GD working set bounded.
    private const MAX_BYTES = 2 * 1024 * 1024;

    private const MAX_DIMENSION = 4096;

    private const MAX_PIXELS = 8 * 1024 * 1024;

    private const SMALL_RENDITION_BYTES = 16 * 1024;

    /**
     * @param  list<string>  $allowed
     */
    public static function requestedEdge(Request $request, array $allowed): ?int
    {
        $raw = $request->server('QUERY_STRING');

        if (! is_string($raw)) {
            return null;
        }

        // Do not accept whitespace that the global TrimStrings normalizes.
        @parse_str($raw, $query);
        $width = $query['w'] ?? null;

        return in_array($width, $allowed, true) ? (int) $width : null;
    }

    /**
     * Call only after authorizing the current request and verifying the
     * server-owned path, its existence and original MIME.
     *
     * @return array{Closure(): void, int}
     */
    public static function open(Filesystem $disk, string $path, int $size, string $mime, ?int $edge): array
    {
        if ($edge !== null && $size > 0 && $size <= self::MAX_BYTES) {
            try {
                $bytes = self::rendition($disk, $path, $size, $mime, $edge);

                if ($bytes !== null) {
                    return [static function () use ($bytes): void {
                        echo $bytes;
                    }, strlen($bytes)];
                }
            } catch (Throwable) {
                // A rendition or cache failure must not affect the original.
            }
        }

        $stream = $disk->readStream($path);

        if (! is_resource($stream)) {
            throw new RuntimeException('Tenant image could not be opened.');
        }

        return [static function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, $size];
    }

    private static function rendition(Filesystem $disk, string $path, int $size, string $mime, int $edge): ?string
    {
        $store = config('cache.default');
        $cache = in_array($store, ['redis', 'array'], true) ? Cache::store() : null;
        // Replacements receive new UUID paths. Cache only the derived bytes,
        // never an authorization decision or a reference to the original.
        $key = 'tenant-image:v1:'.$edge.':'.hash('sha256', $path);

        if ($cache !== null) {
            try {
                $cached = $cache->get($key);
            } catch (Throwable) {
                // Cache health must never change the representation: the
                // same (path, edge, size) has to map to the same bytes or
                // the edge-tagged ETag would validate stale originals.
                $cached = null;
            }

            if (is_string($cached) && $cached !== '') {
                return $cached;
            }
        }

        $stream = $disk->readStream($path);

        if (! is_resource($stream)) {
            return null;
        }

        try {
            $source = stream_get_contents($stream, $size + 1);
        } finally {
            fclose($stream);
        }

        if ($source === false || strlen($source) !== $size) {
            return null;
        }

        $bytes = self::resize($source, $mime, $edge);

        if ($bytes !== null && $cache !== null) {
            try {
                $cache->put($key, $bytes, 600);
            } catch (Throwable) {
                // Best effort: serve the deterministic rendition bytes even
                // when caching them fails (see the get() note above).
            }
        }

        return $bytes;
    }

    private static function resize(string $source, string $mime, int $edge): ?string
    {
        $info = @getimagesizefromstring($source);

        if ($info === false || $info['mime'] !== $mime) {
            return null;
        }

        [$width, $height] = $info;
        $longest = max($width, $height);

        if (min($width, $height) < 1 || $longest <= $edge || $longest > self::MAX_DIMENSION || $width * $height > self::MAX_PIXELS) {
            return null;
        }

        // GD drops orientation metadata and cannot preserve animation.
        if (match ($mime) {
            'image/jpeg' => str_contains($source, "Exif\0\0"),
            'image/png' => str_contains($source, 'acTL') || str_contains($source, 'eXIf'),
            'image/webp' => str_contains($source, 'ANIM') || str_contains($source, 'EXIF'),
            default => true,
        }) {
            return null;
        }

        $image = @imagecreatefromstring($source);

        if ($image === false) {
            return null;
        }

        $targetWidth = max(1, (int) round($width * $edge / $longest));
        $targetHeight = max(1, (int) round($height * $edge / $longest));
        $target = imagecreatetruecolor($targetWidth, $targetHeight);

        if ($target === false) {
            return null;
        }

        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagecopyresampled($target, $image, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

        ob_start();

        try {
            $ok = match ($mime) {
                'image/jpeg' => imagejpeg($target, null, 82),
                'image/png' => imagepng($target),
                'image/webp' => imagewebp($target, null, 80),
                default => false,
            };
            $bytes = ob_get_contents();

            // A small PNG can compress less after resampling; in that case
            // favor fewer decoded pixels only while the transfer stays small.
            return $ok && is_string($bytes) && $bytes !== '' && strlen($bytes) <= max(self::SMALL_RENDITION_BYTES, strlen($source))
                ? $bytes
                : null;
        } finally {
            ob_end_clean();
        }
    }
}
