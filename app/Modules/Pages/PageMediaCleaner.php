<?php

namespace App\Modules\Pages;

use App\Modules\Pages\Models\Page;
use App\Modules\Pages\Models\PageBlock;
use App\Shared\Media\TenantMediaStorage;
use Illuminate\Support\Facades\Log;

/**
 * Best-effort page media cleanup (Phase 06).
 *
 * Stale block files are deleted only after the owning transaction commits
 * AND only when no page block of the same tenant references the path
 * anymore. Collection inside the transaction reads fresh rows; deletion
 * failures are logged (tenant-ID only) and never fail the request.
 */
final class PageMediaCleaner
{
    /**
     * @var array<int, string>
     */
    private array $collected = [];

    public function collect(Page $page): void
    {
        $blocks = $page->blocks()->get(['id', 'type', 'data']);

        foreach ($blocks as $block) {
            $sanitized = PageBlockData::sanitizeForRead(
                $block->getAttribute('type'),
                $block->getAttribute('data')
            );

            if ($sanitized === null) {
                continue;
            }

            foreach (PageBlockPresenter::slotPaths((string) $block->getAttribute('type'), $sanitized) as $path) {
                $this->collected[] = $path;
            }
        }
    }

    /**
     * @param  array<int, string>  $paths
     */
    public function add(array $paths): void
    {
        foreach ($paths as $path) {
            $this->collected[] = $path;
        }
    }

    public function deleteCollected(int $tenantId): void
    {
        foreach (array_unique($this->collected) as $path) {
            self::deleteIfUnreferenced($path, $tenantId);
        }

        $this->collected = [];
    }

    public static function deleteIfUnreferenced(?string $path, int $tenantId, ?int $excludeBlockId = null): void
    {
        if ($path === null || ! TenantMediaStorage::isPageOwnedBy($path, $tenantId)) {
            return;
        }

        if (self::isReferenced($path, $excludeBlockId)) {
            return;
        }

        if (! TenantMediaStorage::deletePageOwned($path, $tenantId)) {
            Log::warning('pages.page-media.delete_failed', ['tenant_id' => $tenantId]);
        }
    }

    private static function isReferenced(string $path, ?int $excludeBlockId): bool
    {
        $query = PageBlock::query();

        if ($excludeBlockId !== null) {
            $query->where('id', '!=', $excludeBlockId);
        }

        foreach ($query->get(['type', 'data']) as $block) {
            $sanitized = PageBlockData::sanitizeForRead(
                $block->getAttribute('type'),
                $block->getAttribute('data')
            );

            if ($sanitized === null) {
                continue;
            }

            if (in_array($path, PageBlockPresenter::slotPaths((string) $block->getAttribute('type'), $sanitized), true)) {
                return true;
            }
        }

        return false;
    }
}
