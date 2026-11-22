<?php

namespace App\Modules\Pages;

use Illuminate\Validation\ValidationException;

/**
 * Canonical block payloads (Phase 06).
 *
 * Single validation/normalization point for writes AND public reads:
 * - validateForStore / validateForUpdate throw Turkish 422 errors for any
 *   shape violation (unknown types, unknown data keys, client-supplied
 *   paths, gallery count mismatches).
 * - sanitizeForRead re-validates persisted data; corrupt rows return null
 *   so readers skip them instead of rendering broken output.
 *
 * Persisted shapes (paths are ALWAYS server-generated):
 * - heading: {text, level}
 * - text: {text}
 * - image: {alt, caption, path}
 * - gallery: {items: [{alt, caption, path}]}
 */
final class PageBlockData
{
    public const string TYPE_HEADING = 'heading';

    public const string TYPE_TEXT = 'text';

    public const string TYPE_IMAGE = 'image';

    public const string TYPE_GALLERY = 'gallery';

    /**
     * @return array<int, string>
     */
    public static function types(): array
    {
        return [
            self::TYPE_HEADING,
            self::TYPE_TEXT,
            self::TYPE_IMAGE,
            self::TYPE_GALLERY,
        ];
    }

    public static function isType(mixed $value): bool
    {
        return is_string($value) && in_array($value, self::types(), true);
    }

    /**
     * Validate a store payload. Returns canonical client data WITHOUT
     * paths (the controller stages uploads and adds paths itself).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function validateForStore(string $type, array $data, bool $hasImage, int $imageCount): array
    {
        return match ($type) {
            self::TYPE_HEADING => self::heading($data),
            self::TYPE_TEXT => self::text($data),
            self::TYPE_IMAGE => self::image($data, $hasImage, true),
            self::TYPE_GALLERY => self::gallery($data, $imageCount, true),
            default => throw ValidationException::withMessages(['type' => 'Geçersiz blok türü.']),
        };
    }

    /**
     * Validate an update payload for an existing block of $type (immutable).
     * Without new uploads the current server paths are preserved by the
     * caller: gallery items must then match the stored count so paths map
     * by index.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function validateForUpdate(string $type, array $data, bool $hasImage, int $imageCount, int $storedImageCount): array
    {
        return match ($type) {
            self::TYPE_HEADING => self::heading($data),
            self::TYPE_TEXT => self::text($data),
            self::TYPE_IMAGE => self::image($data, $hasImage, false),
            self::TYPE_GALLERY => self::galleryUpdate($data, $imageCount, $storedImageCount),
            default => throw ValidationException::withMessages(['type' => 'Geçersiz blok türü.']),
        };
    }

    /**
     * Re-validate persisted data for safe reads. Returns the canonical
     * payload (with paths) or null when corrupt — readers skip nulls.
     *
     * @return array<string, mixed>|null
     */
    public static function sanitizeForRead(mixed $type, mixed $data): ?array
    {
        if (! is_string($type) || ! is_array($data)) {
            return null;
        }

        return match ($type) {
            self::TYPE_HEADING => self::readHeading($data),
            self::TYPE_TEXT => self::readText($data),
            self::TYPE_IMAGE => self::readImage($data),
            self::TYPE_GALLERY => self::readGallery($data),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{text: string, level: int}
     */
    private static function heading(array $data): array
    {
        self::rejectUnknown($data, ['text', 'level'], 'data');

        $max = (int) config('pages.heading_text_max', 200);
        $text = $data['text'] ?? null;

        if (! is_string($text) || trim($text) === '') {
            throw ValidationException::withMessages(['data.text' => 'Başlık metni zorunludur.']);
        }

        if (mb_strlen($text) > $max) {
            throw ValidationException::withMessages(['data.text' => "Başlık en fazla {$max} karakter olabilir."]);
        }

        $level = $data['level'] ?? 2;

        if (is_string($level) && ctype_digit($level)) {
            $level = (int) $level;
        }

        if (! in_array($level, [2, 3], true)) {
            throw ValidationException::withMessages(['data.level' => 'Başlık düzeyi 2 veya 3 olabilir.']);
        }

        return ['text' => trim($text), 'level' => $level];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{text: string}
     */
    private static function text(array $data): array
    {
        self::rejectUnknown($data, ['text'], 'data');

        $max = (int) config('pages.text_max', 5000);
        $text = $data['text'] ?? null;

        if (! is_string($text) || trim($text) === '') {
            throw ValidationException::withMessages(['data.text' => 'Metin zorunludur.']);
        }

        if (mb_strlen($text) > $max) {
            throw ValidationException::withMessages(['data.text' => "Metin en fazla {$max} karakter olabilir."]);
        }

        return ['text' => trim($text)];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{alt: string, caption: string|null}
     */
    private static function image(array $data, bool $hasImage, bool $isStore): array
    {
        self::rejectUnknown($data, ['alt', 'caption'], 'data');
        self::rejectPath($data, 'data');

        if ($isStore && ! $hasImage) {
            throw ValidationException::withMessages(['image' => 'Görsel blok için görsel yüklemek zorunludur.']);
        }

        $captionMax = (int) config('pages.caption_max', 300);

        $caption = $data['caption'] ?? null;

        if ($caption !== null && ! is_string($caption)) {
            throw ValidationException::withMessages(['data.caption' => 'Açıklama metin olmalıdır.']);
        }

        if (is_string($caption) && mb_strlen($caption) > $captionMax) {
            throw ValidationException::withMessages(['data.caption' => "Açıklama en fazla {$captionMax} karakter olabilir."]);
        }

        return [
            'alt' => self::alt($data['alt'] ?? null),
            'caption' => is_string($caption) && trim($caption) !== '' ? trim($caption) : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{items: array<int, array{alt: string, caption: string|null}>}
     */
    private static function gallery(array $data, int $imageCount, bool $isStore): array
    {
        self::rejectUnknown($data, ['items'], 'data');
        self::rejectPath($data, 'data');

        $max = (int) config('pages.gallery_max', 12);

        $items = $data['items'] ?? null;

        if (! is_array($items) || $items === [] || array_is_list($items) === false) {
            throw ValidationException::withMessages(['data.items' => 'Galeri için en az bir öğe zorunludur.']);
        }

        if (count($items) > $max) {
            throw ValidationException::withMessages(['data.items' => "Galeri en fazla {$max} görsel içerebilir."]);
        }

        if ($isStore && $imageCount === 0) {
            throw ValidationException::withMessages(['images' => 'Galeri için görselleri yüklemek zorunludur.']);
        }

        if ($imageCount > 0 && count($items) !== $imageCount) {
            throw ValidationException::withMessages(['images' => 'Yüklenen görsel sayısı galeri öğe sayısıyla eşleşmelidir.']);
        }

        $out = [];

        foreach ($items as $index => $item) {
            if (! is_array($item)) {
                throw ValidationException::withMessages(["data.items.{$index}" => 'Galeri öğesi geçersiz.']);
            }

            self::rejectUnknown($item, ['alt', 'caption'], "data.items.{$index}");
            self::rejectPath($item, "data.items.{$index}");

            $caption = $item['caption'] ?? null;
            $captionMax = (int) config('pages.caption_max', 300);

            if ($caption !== null && ! is_string($caption)) {
                throw ValidationException::withMessages(["data.items.{$index}.caption" => 'Açıklama metin olmalıdır.']);
            }

            if (is_string($caption) && mb_strlen($caption) > $captionMax) {
                throw ValidationException::withMessages(["data.items.{$index}.caption" => "Açıklama en fazla {$captionMax} karakter olabilir."]);
            }

            $out[] = [
                'alt' => self::alt($item['alt'] ?? null, "data.items.{$index}.alt"),
                'caption' => is_string($caption) && trim($caption) !== '' ? trim($caption) : null,
            ];
        }

        return ['items' => $out];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{items: array<int, array{alt: string, caption: string|null}>}
     */
    private static function galleryUpdate(array $data, int $imageCount, int $storedImageCount): array
    {
        if ($imageCount > 0) {
            return self::gallery($data, $imageCount, false);
        }

        $canonical = self::gallery($data, 0, false);

        if (count($canonical['items']) !== $storedImageCount) {
            throw ValidationException::withMessages([
                'data.items' => 'Yeni görsel yüklemeden öğe sayısı değiştirilemez.',
            ]);
        }

        return $canonical;
    }

    private static function alt(mixed $value, string $field = 'data.alt'): string
    {
        $max = (int) config('pages.alt_max', 200);

        if (! is_string($value)) {
            throw ValidationException::withMessages([$field => 'Alternatif metin zorunludur.']);
        }

        if (mb_strlen($value) > $max) {
            throw ValidationException::withMessages([$field => "Alternatif metin en fazla {$max} karakter olabilir."]);
        }

        return trim($value);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, string>  $allowed
     */
    private static function rejectUnknown(array $data, array $allowed, string $prefix): void
    {
        foreach (array_keys($data) as $key) {
            if (! in_array($key, $allowed, true)) {
                throw ValidationException::withMessages(["{$prefix}.{$key}" => 'Bu alan kabul edilmiyor.']);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function rejectPath(array $data, string $prefix): void
    {
        if (array_key_exists('path', $data)) {
            throw ValidationException::withMessages(["{$prefix}.path" => 'Bu alan değiştirilemez.']);
        }
    }

    /**
     * Merge canonical client data with server-owned paths re-read inside
     * the tenant lock. Uploaded files always replace the entire media set;
     * without uploads the current paths are preserved by index. The item
     * count is checked against the FRESH paths (not the pre-lock
     * validation input), so a concurrent gallery resize fails closed
     * instead of persisting misaligned or path-less data.
     *
     * @param  array<string, mixed>  $canonical  Client data, no paths.
     * @param  array<int, string>  $staged  Fresh uploads, may be empty.
     * @param  array<int, string>  $freshPaths  Server paths, re-read in-lock.
     * @return array<string, mixed>
     */
    public static function withFreshPaths(string $type, array $canonical, array $staged, array $freshPaths): array
    {
        if ($type === self::TYPE_IMAGE) {
            $paths = $staged !== [] ? $staged : $freshPaths;

            if ($paths === []) {
                throw ValidationException::withMessages(['data' => 'Görsel bulunamadı, lütfen yeniden yükleyin.']);
            }

            $canonical['path'] = $paths[0];

            return $canonical;
        }

        if ($type === self::TYPE_GALLERY) {
            $paths = $staged !== [] ? $staged : $freshPaths;
            $items = $canonical['items'] ?? null;

            if (! is_array($items) || count($paths) !== count($items)) {
                throw ValidationException::withMessages(['data.items' => 'Blok başka bir işlemde değiştirildi; sayfayı yenileyip tekrar deneyin.']);
            }

            foreach (array_values($items) as $index => $item) {
                $canonical['items'][$index]['path'] = $paths[$index];
            }

            return $canonical;
        }

        return $canonical;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{text: string, level: int}|null
     */
    private static function readHeading(array $data): ?array
    {
        $text = $data['text'] ?? null;
        $level = $data['level'] ?? 2;

        if (! is_string($text) || trim($text) === '' || mb_strlen($text) > (int) config('pages.heading_text_max', 200)) {
            return null;
        }

        if (! in_array($level, [2, 3, '2', '3'], true)) {
            return null;
        }

        return ['text' => $text, 'level' => (int) $level];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{text: string}|null
     */
    private static function readText(array $data): ?array
    {
        $text = $data['text'] ?? null;

        if (! is_string($text) || trim($text) === '' || mb_strlen($text) > (int) config('pages.text_max', 5000)) {
            return null;
        }

        return ['text' => $text];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{alt: string, caption: string|null, path: string}|null
     */
    private static function readImage(array $data): ?array
    {
        $alt = $data['alt'] ?? null;
        $caption = $data['caption'] ?? null;
        $path = $data['path'] ?? null;

        if (! is_string($alt) || mb_strlen($alt) > (int) config('pages.alt_max', 200)) {
            return null;
        }

        if ($caption !== null && (! is_string($caption) || mb_strlen($caption) > (int) config('pages.caption_max', 300))) {
            return null;
        }

        if (! is_string($path)) {
            return null;
        }

        return ['alt' => $alt, 'caption' => $caption, 'path' => $path];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{items: array<int, array{alt: string, caption: string|null, path: string}>}|null
     */
    private static function readGallery(array $data): ?array
    {
        $items = $data['items'] ?? null;

        if (! is_array($items) || $items === [] || count($items) > (int) config('pages.gallery_max', 12)) {
            return null;
        }

        $out = [];

        foreach (array_values($items) as $item) {
            if (! is_array($item)) {
                return null;
            }

            $alt = $item['alt'] ?? null;
            $caption = $item['caption'] ?? null;
            $path = $item['path'] ?? null;

            if (! is_string($alt) || mb_strlen($alt) > (int) config('pages.alt_max', 200)) {
                return null;
            }

            if ($caption !== null && (! is_string($caption) || mb_strlen($caption) > (int) config('pages.caption_max', 300))) {
                return null;
            }

            if (! is_string($path)) {
                return null;
            }

            $out[] = ['alt' => $alt, 'caption' => $caption, 'path' => $path];
        }

        return ['items' => $out];
    }
}
