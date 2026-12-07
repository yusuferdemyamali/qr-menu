<?php

namespace App\Modules\Pages\Http\Controllers;

use App\Modules\Pages\Models\Page;
use App\Modules\Pages\Models\PageBlock;
use App\Modules\Pages\PageBlockData;
use App\Modules\Pages\PageBlockPresenter;
use App\Modules\Pages\PageMediaCleaner;
use App\Modules\Subscriptions\Enums\FeatureKey;
use App\Modules\Subscriptions\Exceptions\FeatureNotAvailableException;
use App\Modules\Subscriptions\Services\EntitlementService;
use App\Modules\Subscriptions\Services\QuotaService;
use App\Modules\Subscriptions\Services\SubscriptionService;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use App\Shared\Media\TenantMediaLedger;
use App\Shared\Media\TenantMediaStorage;
use App\Shared\Media\TenantStorageQuota;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Owner block CRUD + ordering nested under a page (Phase 06).
 *
 * {page} and {block} bindings are tenant-scoped (foreign IDs 404); every
 * mutation additionally re-reads fresh rows inside a tenant-locked
 * transaction and verifies the block belongs to the page from the route
 * (nested page-block check). The block type is immutable after creation.
 * Uploads are staged to server-generated paths before the transaction and
 * compensated on failure; replaced/deleted files are removed after commit
 * only when no same-tenant block references them anymore.
 */
class PageBlockController
{
    /**
     * @var array<int, string>
     */
    private const array PROHIBITED = [
        'tenant_id',
        'page_id',
        'path',
        'disk',
    ];

    /**
     * @var array<int, string>
     */
    private const array ALLOWED_STORE = [
        'type',
        'data',
        'sort_order',
        'image',
        'images',
    ];

    /**
     * @var array<int, string>
     */
    private const array ALLOWED_UPDATE = [
        'data',
        'sort_order',
        'image',
        'images',
    ];

    /**
     * @return array<int, mixed>
     */
    private function fileRules(): array
    {
        $imageMaxKb = (int) config('pages.image_max_kb', 2048);
        $maxWidth = (int) config('pages.max_image_width', 4096);
        $maxHeight = (int) config('pages.max_image_height', 4096);

        return [
            'file',
            'image',
            'mimes:jpeg,png,webp',
            'extensions:jpg,jpeg,png,webp',
            "dimensions:max_width={$maxWidth},max_height={$maxHeight}",
            "max:{$imageMaxKb}",
        ];
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return [
            'type.required' => 'Blok türü zorunludur.',
            'type.in' => 'Geçersiz blok türü.',
            'data.required' => 'Blok içeriği zorunludur.',
            'data.array' => 'Blok içeriği geçersiz.',
            'sort_order.integer' => 'Sıralama sayı olmalıdır.',
            'sort_order.min' => 'Sıralama 0 veya daha büyük olmalıdır.',
            'sort_order.max' => 'Sıralama çok büyük.',
            'image.file' => 'Görsel geçerli bir dosya olmalıdır.',
            'image.image' => 'Görsel geçerli bir görsel dosyası olmalıdır.',
            'image.mimes' => 'Görsel yalnızca JPG, PNG veya WebP olabilir.',
            'image.extensions' => 'Görsel dosya uzantısı jpg, jpeg, png veya webp olmalıdır.',
            'image.dimensions' => 'Görsel en fazla 4096x4096 piksel olabilir.',
            'image.max' => 'Görsel dosyası en fazla 2 MB olabilir.',
            'images.array' => 'Galeri görselleri geçersiz.',
            'images.min' => 'Galeri için en az bir görsel zorunludur.',
            'images.max' => 'Galeri en fazla 12 görsel içerebilir.',
            'images.*.file' => 'Görsel geçerli bir dosya olmalıdır.',
            'images.*.image' => 'Görsel geçerli bir görsel dosyası olmalıdır.',
            'images.*.mimes' => 'Görsel yalnızca JPG, PNG veya WebP olabilir.',
            'images.*.extensions' => 'Görsel dosya uzantısı jpg, jpeg, png veya webp olmalıdır.',
            'images.*.dimensions' => 'Görsel en fazla 4096x4096 piksel olabilir.',
            'images.*.max' => 'Görsel dosyası en fazla 2 MB olabilir.',
        ];
    }

    /**
     * @param  array<int, string>  $allowed
     */
    private function rejectProhibitedAndUnknown(Request $request, array $allowed): void
    {
        $forbidden = [];

        foreach (self::PROHIBITED as $field) {
            if ($request->has($field)) {
                $forbidden[$field] = 'Bu alan değiştirilemez.';
            }
        }

        foreach (array_keys($request->all()) as $key) {
            if (in_array($key, ['_token', '_method'], true)) {
                continue;
            }

            if (! in_array($key, $allowed, true) && ! array_key_exists($key, $forbidden)) {
                $forbidden[$key] = 'Bu alan kabul edilmiyor.';
            }
        }

        if ($forbidden !== []) {
            throw ValidationException::withMessages($forbidden);
        }
    }

    /**
     * @return array{page: Page, block: PageBlock|null}
     */
    private function resolveNested(Request $request, bool $requireBlock): array
    {
        $page = $request->route('page');

        if (! $page instanceof Page) {
            abort(404);
        }

        $block = null;

        if ($requireBlock) {
            $block = $request->route('block');

            if (! $block instanceof PageBlock) {
                abort(404);
            }

            // Nested page-block check on fresh rows: the bound block must
            // belong to the bound page, otherwise 404 (never cross-page).
            $fresh = PageBlock::query()->whereKey($block->getKey())->first();

            if (! $fresh instanceof PageBlock || (int) $fresh->getAttribute('page_id') !== (int) $page->getKey()) {
                abort(404);
            }

            $block = $fresh;
        }

        return ['page' => $page, 'block' => $block];
    }

    private function editUrl(int $pageId): string
    {
        return '/yonetim/sayfalar/'.$pageId;
    }

    /**
     * @throws FeatureNotAvailableException
     */
    private function requirePagesEnabled(Tenant $tenant): void
    {
        if (app(EntitlementService::class)->allows($tenant, FeatureKey::PagesEnabled)) {
            return;
        }

        throw FeatureNotAvailableException::forFeature(
            FeatureKey::PagesEnabled,
            app(SubscriptionService::class)->planKey($tenant)?->value
        );
    }

    public function store(Request $request, QuotaService $quotas): RedirectResponse
    {
        ['page' => $page] = $this->resolveNested($request, false);

        // Block writes need the pages feature, but they never consume the
        // page quota: blocks are not pages, and no new page is created here.
        $this->requirePagesEnabled(TenantContext::require());

        $this->rejectProhibitedAndUnknown($request, self::ALLOWED_STORE);

        $tenant = TenantContext::require();
        $tenantId = (int) $tenant->getKey();
        $pageId = (int) $page->getKey();

        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'type' => ['required', 'string', 'in:'.implode(',', PageBlockData::types())],
            'data' => ['required', 'array'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
            'image' => array_merge(['nullable'], $this->fileRules()),
            'images' => ['nullable', 'array', 'min:1', 'max:'.((int) config('pages.gallery_max', 12))],
            'images.*' => $this->fileRules(),
        ], $this->messages());

        $type = (string) $validated['type'];

        /** @var array<string, mixed> $data */
        $data = $validated['data'];

        $hasImage = $request->hasFile('image');
        $imageCount = $this->uploadedCount($request, 'images');

        $canonical = PageBlockData::validateForStore($type, $data, $hasImage, $imageCount);

        if ($type === PageBlockData::TYPE_IMAGE && $imageCount > 0) {
            throw ValidationException::withMessages(['images' => 'Bu alan kabul edilmiyor.']);
        }

        if ($type === PageBlockData::TYPE_GALLERY && $hasImage) {
            throw ValidationException::withMessages(['image' => 'Bu alan kabul edilmiyor.']);
        }

        if (! in_array($type, [PageBlockData::TYPE_IMAGE, PageBlockData::TYPE_GALLERY], true) && ($hasImage || $imageCount > 0)) {
            throw ValidationException::withMessages(['image' => 'Bu blok türü görsel kabul etmiyor.']);
        }

        $staged = $this->stageUploads($request, $tenantId, $type);

        // Server-side sizes of the staged files (never client-reported).
        $newBytes = TenantMediaLedger::sizesOf($staged);

        try {
            DB::transaction(function () use ($validated, $canonical, $type, $staged, $pageId, $tenantId, $quotas, $newBytes): void {
                /** @var Tenant $locked */
                $locked = Tenant::query()->whereKey($tenantId)->lockForUpdate()->firstOrFail();

                // Storage gate on the tenant lock (blocks never consume the
                // page quota — checked by the pages lane elsewhere); the
                // ledger reserve below makes check+reserve atomic across
                // concurrent uploads.
                TenantStorageQuota::assertDelta($quotas, $locked, $newBytes);

                foreach ($staged as $path) {
                    TenantMediaLedger::record($tenantId, $path);
                }

                // Re-check inside the lock: the page may have been deleted.
                Page::query()->whereKey($pageId)->firstOrFail();

                // Multipart bodies arrive as strings: cast the validated
                // value instead of ignoring it.
                $sortOrder = $validated['sort_order'] ?? null;
                $sortOrder = $sortOrder !== null
                    ? (int) $sortOrder
                    : (int) (PageBlock::query()->where('page_id', $pageId)->max('sort_order') ?? -1) + 1;

                PageBlock::query()->create([
                    'page_id' => $pageId,
                    'type' => $type,
                    'data' => PageBlockData::withFreshPaths($type, $canonical, $staged, []),
                    'sort_order' => $sortOrder,
                ]);
            });
        } catch (QueryException $e) {
            $this->deleteQuietly($staged, $tenantId);

            if (in_array($e->getCode(), ['23503', '23000'], true)) {
                throw ValidationException::withMessages([
                    'page_id' => 'Seçilen sayfa geçersiz.',
                ]);
            }

            throw $e;
        } catch (Throwable $e) {
            $this->deleteQuietly($staged, $tenantId);

            throw $e;
        }

        return redirect()->to($this->editUrl($pageId), 303)->with('status', 'Blok eklendi.');
    }

    public function update(Request $request, QuotaService $quotas): RedirectResponse
    {
        ['page' => $page, 'block' => $block] = $this->resolveNested($request, true);

        assert($block instanceof PageBlock);

        $this->requirePagesEnabled(TenantContext::require());

        // Type is immutable: echoing the stored type back is accepted and
        // ignored, but any other value is rejected on the field (422
        // semantics) so the type can never move.
        $storedType = (string) $block->getAttribute('type');
        $allowed = self::ALLOWED_UPDATE;

        if ($request->has('type')) {
            if ($request->input('type') !== $storedType) {
                throw ValidationException::withMessages(['type' => 'Blok türü değiştirilemez.']);
            }

            $allowed[] = 'type';
        }

        $this->rejectProhibitedAndUnknown($request, $allowed);

        $tenant = TenantContext::require();
        $tenantId = (int) $tenant->getKey();
        $pageId = (int) $page->getKey();
        $blockId = (int) $block->getKey();

        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'data' => ['required', 'array'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
            'image' => array_merge(['nullable'], $this->fileRules()),
            'images' => ['nullable', 'array', 'min:1', 'max:'.((int) config('pages.gallery_max', 12))],
            'images.*' => $this->fileRules(),
        ], $this->messages());

        $type = (string) $block->getAttribute('type');

        /** @var array<string, mixed> $data */
        $data = $validated['data'];

        $hasImage = $request->hasFile('image');
        $imageCount = $this->uploadedCount($request, 'images');

        if ($type === PageBlockData::TYPE_IMAGE && $imageCount > 0) {
            throw ValidationException::withMessages(['images' => 'Bu alan kabul edilmiyor.']);
        }

        if ($type === PageBlockData::TYPE_GALLERY && $hasImage) {
            throw ValidationException::withMessages(['image' => 'Bu alan kabul edilmiyor.']);
        }

        if (! in_array($type, [PageBlockData::TYPE_IMAGE, PageBlockData::TYPE_GALLERY], true) && ($hasImage || $imageCount > 0)) {
            throw ValidationException::withMessages(['image' => 'Bu blok türü görsel kabul etmiyor.']);
        }

        $storedPaths = PageBlockPresenter::slotPaths(
            $type,
            PageBlockData::sanitizeForRead($type, $block->getAttribute('data')) ?? []
        );

        $canonical = PageBlockData::validateForUpdate($type, $data, $hasImage, $imageCount, count($storedPaths));

        $staged = $this->stageUploads($request, $tenantId, $type);

        // Server-side sizes of the staged files (never client-reported).
        $newBytes = TenantMediaLedger::sizesOf($staged);

        try {
            /** @var array<int, string> $replaced */
            $replaced = DB::transaction(function () use ($validated, $canonical, $type, $staged, $pageId, $blockId, $tenantId, $quotas, $newBytes): array {
                /** @var Tenant $locked */
                $locked = Tenant::query()->whereKey($tenantId)->lockForUpdate()->firstOrFail();

                Page::query()->whereKey($pageId)->firstOrFail();

                $fresh = PageBlock::query()->whereKey($blockId)->firstOrFail();

                if ((int) $fresh->getAttribute('page_id') !== $pageId) {
                    abort(404);
                }

                $freshType = (string) $fresh->getAttribute('type');

                if ($freshType !== $type) {
                    abort(404);
                }

                $freshPaths = PageBlockPresenter::slotPaths(
                    $freshType,
                    PageBlockData::sanitizeForRead($freshType, $fresh->getAttribute('data')) ?? []
                );

                // Uploads always replace the entire media set, so the fresh
                // paths are the freed bytes. A shared-path edge (same file
                // referenced by another block) may transiently over-credit
                // here; the post-commit reference guard still prevents file
                // loss and the ledger stays exact.
                TenantStorageQuota::assertDelta($quotas, $locked, $newBytes, $staged !== [] ? TenantMediaLedger::sizesOf($freshPaths) : 0);

                foreach ($staged as $path) {
                    TenantMediaLedger::record($tenantId, $path);
                }

                // Authoritative merge inside the lock: the pre-lock count
                // check may be stale, so paths align to the fresh row here.
                $fresh->setAttribute('data', PageBlockData::withFreshPaths($type, $canonical, $staged, $freshPaths));

                if (array_key_exists('sort_order', $validated) && $validated['sort_order'] !== null) {
                    $fresh->setAttribute('sort_order', (int) $validated['sort_order']);
                }

                $fresh->save();

                return $staged !== [] ? $freshPaths : [];
            });
        } catch (Throwable $e) {
            $this->deleteQuietly($staged, $tenantId);

            throw $e;
        }

        // Only after commit: delete replaced files when no same-tenant
        // block references them anymore, then reconcile the ledger to disk
        // reality (gone frees, kept — referenced or delete failure — keeps
        // and frees nothing).
        foreach ($replaced as $oldPath) {
            PageMediaCleaner::deleteIfUnreferenced($oldPath, $tenantId, $blockId);
            TenantMediaLedger::sync($oldPath, $tenantId);
        }

        return redirect()->to($this->editUrl($pageId), 303)->with('status', 'Blok güncellendi.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        ['page' => $page, 'block' => $block] = $this->resolveNested($request, true);

        assert($block instanceof PageBlock);

        $tenant = TenantContext::require();
        $tenantId = (int) $tenant->getKey();
        $pageId = (int) $page->getKey();
        $blockId = (int) $block->getKey();

        /** @var array<int, string> $removed */
        $removed = DB::transaction(function () use ($pageId, $blockId, $tenantId): array {
            Tenant::query()->whereKey($tenantId)->lockForUpdate()->firstOrFail();

            Page::query()->whereKey($pageId)->firstOrFail();

            $fresh = PageBlock::query()->whereKey($blockId)->firstOrFail();

            if ((int) $fresh->getAttribute('page_id') !== $pageId) {
                abort(404);
            }

            $paths = PageBlockPresenter::slotPaths(
                (string) $fresh->getAttribute('type'),
                PageBlockData::sanitizeForRead($fresh->getAttribute('type'), $fresh->getAttribute('data')) ?? []
            );

            $fresh->delete();

            return $paths;
        });

        foreach ($removed as $oldPath) {
            PageMediaCleaner::deleteIfUnreferenced($oldPath, $tenantId);
            TenantMediaLedger::sync($oldPath, $tenantId);
        }

        return redirect()->to($this->editUrl($pageId), 303)->with('status', 'Blok silindi.');
    }

    public function reorder(Request $request): RedirectResponse
    {
        ['page' => $page] = $this->resolveNested($request, false);

        $pageId = (int) $page->getKey();

        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['required', 'integer', 'min:1'],
        ], [
            'ids.required' => 'Sıralama için blok listesi zorunludur.',
            'ids.array' => 'Sıralama listesi geçersiz.',
            'ids.*.required' => 'Sıralama listesi geçersiz.',
            'ids.*.integer' => 'Sıralama listesi geçersiz.',
            'ids.*.min' => 'Sıralama listesi geçersiz.',
        ]);

        /** @var array<int, int> $ids */
        $ids = array_map('intval', (array) $validated['ids']);

        if (count($ids) !== count(array_unique($ids))) {
            throw ValidationException::withMessages([
                'ids' => 'Sıralama, bu sayfadaki blokların tamamını ve yalnızca birer kez içermelidir.',
            ]);
        }

        $tenant = TenantContext::require();
        $tenantId = (int) $tenant->getKey();

        // The exact-set check reads the current set AFTER acquiring the
        // tenant lock, in the same transaction as the mutation: a
        // concurrent create/delete between check and write fails closed
        // instead of applying a stale partial set.
        DB::transaction(function () use ($ids, $pageId, $tenantId): void {
            Tenant::query()->whereKey($tenantId)->lockForUpdate()->firstOrFail();

            Page::query()->whereKey($pageId)->firstOrFail();

            /** @var array<int, int> $current */
            $current = PageBlock::query()->where('page_id', $pageId)
                ->orderBy('id')->pluck('id')->map(
                    fn ($id): int => (int) $id
                )->all();

            $sortedIds = $ids;
            sort($sortedIds);
            $sortedCurrent = $current;
            sort($sortedCurrent);

            if ($sortedIds !== $sortedCurrent) {
                throw ValidationException::withMessages([
                    'ids' => 'Sıralama, bu sayfadaki blokların tamamını ve yalnızca birer kez içermelidir.',
                ]);
            }

            foreach ($ids as $position => $id) {
                PageBlock::query()->whereKey($id)->update(['sort_order' => $position]);
            }
        });

        return redirect()->to($this->editUrl($pageId), 303)->with('status', 'Blok sıralaması kaydedildi.');
    }

    /**
     * Stage validated uploads to server-generated paths. Any staging IO
     * failure becomes a field error; staged files are compensated by the
     * caller when the transaction fails.
     *
     * @return array<int, string>
     */
    private function stageUploads(Request $request, int $tenantId, string $type): array
    {
        if ($type === PageBlockData::TYPE_IMAGE && $request->hasFile('image')) {
            /** @var UploadedFile $file */
            $file = $request->file('image');

            $staged = TenantMediaStorage::stagePage($file, $tenantId);

            if ($staged === null) {
                throw ValidationException::withMessages([
                    'image' => 'Görsel yüklenemedi, lütfen tekrar deneyin.',
                ]);
            }

            return [$staged];
        }

        if ($type === PageBlockData::TYPE_GALLERY && $request->hasFile('images')) {
            /** @var array<int, UploadedFile> $files */
            $files = $request->file('images');
            $staged = [];

            foreach (array_values($files) as $file) {
                $path = TenantMediaStorage::stagePage($file, $tenantId);

                if ($path === null) {
                    $this->deleteQuietly($staged, $tenantId);

                    throw ValidationException::withMessages([
                        'images' => 'Görsel yüklenemedi, lütfen tekrar deneyin.',
                    ]);
                }

                $staged[] = $path;
            }

            return $staged;
        }

        return [];
    }

    private function uploadedCount(Request $request, string $key): int
    {
        if (! $request->hasFile($key)) {
            return 0;
        }

        $files = $request->file($key);

        return is_array($files) ? count($files) : 0;
    }

    /**
     * @param  array<int, string>  $paths
     */
    private function deleteQuietly(array $paths, int $tenantId): void
    {
        foreach ($paths as $path) {
            try {
                TenantMediaStorage::deletePageOwned($path, $tenantId);
            } catch (Throwable) {
                // Staging cleanup is best-effort; the request outcome is
                // decided by the caller, never by a delete failure.
            }
        }
    }
}
