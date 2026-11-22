<?php

namespace App\Modules\Pages;

use App\Modules\Pages\Models\PageBlock;
use App\Shared\Media\TenantMediaStorage;

/**
 * Block presentation helpers shared by owner and public readers
 * (Phase 06).
 *
 * Slot addressing is positional: image blocks expose slot 0 only,
 * gallery blocks expose one slot per item in order. URLs are versioned
 * with the path hash; paths missing from disk are omitted (never a
 * broken image, never an error leak).
 */
final class PageBlockPresenter
{
    /**
     * Server-owned stored paths for a canonical block payload, in slot
     * order. Used by media delivery and cleanup (never client input).
     *
     * @param  array<string, mixed>  $data
     * @return array<int, string>
     */
    public static function slotPaths(string $type, array $data): array
    {
        if ($type === PageBlockData::TYPE_IMAGE && isset($data['path']) && is_string($data['path'])) {
            return [$data['path']];
        }

        if ($type === PageBlockData::TYPE_GALLERY && isset($data['items']) && is_array($data['items'])) {
            $paths = [];

            foreach (array_values($data['items']) as $item) {
                if (is_array($item) && isset($item['path']) && is_string($item['path'])) {
                    $paths[] = $item['path'];
                }
            }

            return $paths;
        }

        return [];
    }

    /**
     * Public image URLs with preserved slot indexes: a missing file leaves
     * an empty-string placeholder at its own slot (never a shifted URL
     * paired with another item's alt/caption), and a fully missing set
     * resolves to []. Previews must skip falsy entries.
     *
     * @param  array<string, true>  $existing
     * @return array<int, string>
     */
    public static function publicImageUrls(PageBlock $block, int $tenantId, int $pageId, array $existing): array
    {
        $sanitized = PageBlockData::sanitizeForRead(
            $block->getAttribute('type'),
            $block->getAttribute('data')
        );

        if ($sanitized === null) {
            return [];
        }

        $paths = self::slotPaths((string) $block->getAttribute('type'), $sanitized);

        if ($paths === []) {
            return [];
        }

        $urls = [];
        $any = false;

        foreach ($paths as $slot => $path) {
            if (TenantMediaStorage::isPageOwnedBy($path, $tenantId) && isset($existing[$path])) {
                $urls[$slot] = '/medya/sayfa/'.((int) $block->getKey()).'/'.$slot.'?v='.sha1($path);
                $any = true;
            } else {
                $urls[$slot] = '';
            }
        }

        return $any ? $urls : [];
    }

    /**
     * Owner URLs serve any owned block (including drafts) through the
     * authenticated owner media route. Slot indexes are preserved with
     * empty-string placeholders, exactly like the public variant.
     *
     * @return array<int, string>
     */
    public static function ownerImageUrls(PageBlock $block, int $pageId, int $tenantId): array
    {
        $sanitized = PageBlockData::sanitizeForRead(
            $block->getAttribute('type'),
            $block->getAttribute('data')
        );

        if ($sanitized === null) {
            return [];
        }

        $paths = self::slotPaths((string) $block->getAttribute('type'), $sanitized);

        if ($paths === []) {
            return [];
        }

        $urls = [];
        $any = false;

        try {
            $disk = TenantMediaStorage::disk();
        } catch (\Throwable) {
            return [];
        }

        foreach ($paths as $slot => $path) {
            if (! TenantMediaStorage::isPageOwnedBy($path, $tenantId)) {
                $urls[$slot] = '';

                continue;
            }

            try {
                if (! $disk->exists($path)) {
                    $urls[$slot] = '';

                    continue;
                }
            } catch (\Throwable) {
                $urls[$slot] = '';

                continue;
            }

            $urls[$slot] = '/yonetim/sayfalar/'.$pageId.'/bloklar/'.((int) $block->getKey()).'/gorsel/'.$slot.'?v='.sha1($path);
            $any = true;
        }

        return $any ? $urls : [];
    }

    /**
     * @param  array<string, true>  $existing
     * @return array{id: int, type: string, data: array<string, mixed>, sort_order: int, image_urls: array<int, string>}|null
     */
    public static function forPublic(PageBlock $block, int $tenantId, int $pageId, array $existing): ?array
    {
        $sanitized = PageBlockData::sanitizeForRead(
            $block->getAttribute('type'),
            $block->getAttribute('data')
        );

        if ($sanitized === null) {
            return null;
        }

        return [
            'id' => (int) $block->getKey(),
            'type' => (string) $block->getAttribute('type'),
            'data' => $sanitized,
            'sort_order' => (int) $block->getAttribute('sort_order'),
            'image_urls' => self::publicImageUrls($block, $tenantId, $pageId, $existing),
        ];
    }

    /**
     * @return array{id: int, type: string, data: array<string, mixed>, sort_order: int, image_urls: array<int, string>}|null
     */
    public static function forOwner(PageBlock $block, int $pageId, int $tenantId): ?array
    {
        $sanitized = PageBlockData::sanitizeForRead(
            $block->getAttribute('type'),
            $block->getAttribute('data')
        );

        if ($sanitized === null) {
            return null;
        }

        return [
            'id' => (int) $block->getKey(),
            'type' => (string) $block->getAttribute('type'),
            'data' => $sanitized,
            'sort_order' => (int) $block->getAttribute('sort_order'),
            'image_urls' => self::ownerImageUrls($block, $pageId, $tenantId),
        ];
    }
}
