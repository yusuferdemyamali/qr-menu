<?php

namespace App\Modules\Business\Http\Controllers;

use App\Modules\Business\BusinessProfileReader;
use App\Modules\Subscriptions\Enums\ResourceKey;
use App\Modules\Subscriptions\Services\QuotaService;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use App\Shared\Media\TenantMediaLedger;
use App\Shared\Media\TenantMediaPath;
use App\Shared\Media\TenantMediaStorage;
use App\Shared\Media\TenantStorageQuota;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Throwable;

/**
 * Owner business settings (Phase 03): visible name, description, logo and
 * optional cover on the existing tenants row. No profile table, no slug
 * changes, no client-controlled paths/disks/roles — only the explicit
 * allowlist below is ever persisted.
 */
class BusinessSettingsController
{
    /**
     * @var array<int, string>
     */
    private const array PROHIBITED = [
        'tenant_id',
        'slug',
        'logo_path',
        'cover_path',
        'theme_key',
        'theme_settings',
        'is_active',
        'role',
        'disk',
    ];

    public function show(Request $request): InertiaResponse
    {
        $tenant = TenantContext::require();
        $user = Auth::guard('web')->user();

        $quotas = app(QuotaService::class);

        return Inertia::render('business/settings', [
            'tenant' => [
                'name' => $tenant->name,
                'slug' => $tenant->slug,
            ],
            'owner' => [
                'name' => $user->name,
                'email' => $user->email,
            ],
            'profile' => BusinessProfileReader::current()->toArray(),
            // Storage slice (Faz 10.2): plan meter for this tenant only —
            // used bytes (ledger sum), plan limit, headroom, unlimited flag.
            // Added alongside (never instead of) the existing props, so the
            // current .tsx contract keeps working without changes.
            'storage' => [
                'usedBytes' => $quotas->usage($tenant, ResourceKey::StorageBytes),
                'limit' => $quotas->limit($tenant, ResourceKey::StorageBytes),
                'remaining' => $quotas->remaining($tenant, ResourceKey::StorageBytes),
                'unlimited' => $quotas->unlimited($tenant, ResourceKey::StorageBytes),
            ],
            'status' => $request->session()->get('status'),
        ]);
    }

    public function update(Request $request, QuotaService $quotas): RedirectResponse
    {
        $logoMaxKb = (int) config('business.logo_max_kb', 2048);
        $coverMaxKb = (int) config('business.cover_max_kb', 5120);
        $maxWidth = (int) config('business.max_image_width', 4096);
        $maxHeight = (int) config('business.max_image_height', 4096);

        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:120',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_string($value) && trim($value) === '') {
                        $fail(__('validation.business.name_blank'));
                    }
                },
            ],
            'description' => ['nullable', 'string', 'max:1000'],
            'logo' => [
                'nullable',
                'file',
                'image',
                'mimes:jpeg,png,webp',
                'extensions:jpg,jpeg,png,webp',
                "dimensions:max_width={$maxWidth},max_height={$maxHeight}",
                "max:{$logoMaxKb}",
            ],
            'cover' => [
                'nullable',
                'file',
                'image',
                'mimes:jpeg,png,webp',
                'extensions:jpg,jpeg,png,webp',
                "dimensions:max_width={$maxWidth},max_height={$maxHeight}",
                "max:{$coverMaxKb}",
            ],
            'remove_logo' => ['nullable', 'boolean'],
            'remove_cover' => ['nullable', 'boolean'],
        ], [
            'name.required' => __('validation.business.name_required'),
            'name.max' => __('validation.business.name_max'),
            'description.string' => __('validation.business.description_string'),
            'description.max' => __('validation.business.description_max'),
            'logo.image' => __('validation.business.logo_image'),
            'logo.mimes' => __('validation.business.logo_mimes'),
            'logo.extensions' => __('validation.business.logo_extensions'),
            'logo.dimensions' => __('validation.business.logo_dimensions'),
            'logo.max' => __('validation.business.logo_max'),
            'cover.image' => __('validation.business.cover_image'),
            'cover.mimes' => __('validation.business.cover_mimes'),
            'cover.extensions' => __('validation.business.cover_extensions'),
            'cover.dimensions' => __('validation.business.cover_dimensions'),
            'cover.max' => __('validation.business.cover_max'),
            'remove_logo.boolean' => __('validation.business.remove_invalid'),
            'remove_cover.boolean' => __('validation.business.remove_invalid'),
        ]);

        // Server-owned fields: present means rejected (422 semantics),
        // never silently persisted. Absent/empty input is safely ignored.
        $forbidden = [];

        foreach (self::PROHIBITED as $field) {
            if ($request->has($field)) {
                $forbidden[$field] = __('validation.forbidden');
            }
        }

        if ($forbidden !== []) {
            throw ValidationException::withMessages($forbidden);
        }

        $removeLogo = $request->boolean('remove_logo');
        $removeCover = $request->boolean('remove_cover');

        if ($request->hasFile('logo') && $removeLogo) {
            throw ValidationException::withMessages([
                'logo' => __('validation.business.logo_conflict'),
            ]);
        }

        if ($request->hasFile('cover') && $removeCover) {
            throw ValidationException::withMessages([
                'cover' => __('validation.business.cover_conflict'),
            ]);
        }

        $tenant = TenantContext::require();
        $tenantId = (int) $tenant->getKey();

        // All validation first — staging below is the first IO.
        $stagedLogo = $request->hasFile('logo')
            ? $this->stageOrFail($request, 'logo', $tenantId, null)
            : null;

        $stagedCover = $request->hasFile('cover')
            ? $this->stageOrFail($request, 'cover', $tenantId, $stagedLogo)
            : null;

        // Server-side sizes of the staged files (never client-reported).
        // The object-store write happened above, outside any lock; the
        // quota check + ledger reserve below run inside the tenant lock.
        $newBytes = TenantMediaLedger::sizesOf(array_values(array_filter([$stagedLogo, $stagedCover])));

        try {
            /** @var array{string|null, string|null} $replaced */
            $replaced = DB::transaction(function () use ($validated, $tenantId, $removeLogo, $removeCover, $stagedLogo, $stagedCover, $newBytes, $quotas): array {
                /** @var Tenant $locked */
                $locked = Tenant::query()->whereKey($tenantId)->lockForUpdate()->firstOrFail();

                $oldLogo = is_string($locked->getAttribute('logo_path')) ? (string) $locked->getAttribute('logo_path') : null;
                $oldCover = is_string($locked->getAttribute('cover_path')) ? (string) $locked->getAttribute('cover_path') : null;

                // Net-delta gate: replaced/removed old bytes free quota for
                // the new files. A QuotaExceededException rolls back (the
                // staged files are compensated below; the ledger is
                // untouched) and renders 422.
                $freedPaths = [];

                if ($oldLogo !== null && ($stagedLogo !== null || $removeLogo)) {
                    $freedPaths[] = $oldLogo;
                }

                if ($oldCover !== null && ($oldCover !== $oldLogo) && ($stagedCover !== null || $removeCover)) {
                    $freedPaths[] = $oldCover;
                }

                TenantStorageQuota::assertDelta($quotas, $locked, $newBytes, TenantMediaLedger::sizesOf($freedPaths));

                $locked->setAttribute('name', trim((string) $validated['name']));

                $description = $validated['description'] ?? null;
                $locked->setAttribute(
                    'description',
                    is_string($description) && trim($description) !== '' ? trim($description) : null
                );

                if ($stagedLogo !== null) {
                    $locked->setAttribute('logo_path', $stagedLogo);
                } elseif ($removeLogo) {
                    $locked->setAttribute('logo_path', null);
                }

                if ($stagedCover !== null) {
                    $locked->setAttribute('cover_path', $stagedCover);
                } elseif ($removeCover) {
                    $locked->setAttribute('cover_path', null);
                }

                // Reserve inside the lock: concurrent uploads serialize
                // here, so the second checker sees the first reserver's
                // row. A rollback removes the rows again.
                foreach ([$stagedLogo, $stagedCover] as $staged) {
                    if ($staged !== null) {
                        TenantMediaLedger::record($tenantId, $staged);
                    }
                }

                $locked->save();

                return [$oldLogo, $oldCover];
            });
        } catch (Throwable $e) {
            // New staged files must never orphan on a DB failure; the old
            // references were never touched, so they stay intact.
            $this->deleteQuietly($stagedLogo, $tenantId);
            $this->deleteQuietly($stagedCover, $tenantId);

            throw $e;
        }

        // Only after commit: delete replaced files that are still not
        // referenced by any field. Deletion failure keeps the success, and
        // the ledger is reconciled to disk reality either way (gone frees,
        // still-there keeps — failed deletes free nothing).
        $current = Tenant::query()->whereKey($tenantId)->firstOrFail(['logo_path', 'cover_path']);
        $stillReferenced = [
            (string) $current->getAttribute('logo_path'),
            (string) $current->getAttribute('cover_path'),
        ];

        foreach (array_unique(array_filter([$replaced[0], $replaced[1]])) as $oldPath) {
            if (in_array($oldPath, $stillReferenced, true)) {
                continue;
            }

            if (! TenantMediaPath::isOwnedBy($oldPath, $tenantId)) {
                continue;
            }

            if (! TenantMediaStorage::deleteOwned($oldPath, $tenantId)) {
                Log::warning('business.media.delete_failed', ['tenant_id' => $tenantId]);
            }

            TenantMediaLedger::sync($oldPath, $tenantId);
        }

        return redirect()
            ->to('/yonetim/isletme-ayarlari', 303)
            ->with('status', __('notifications.business_saved'));
    }

    /**
     * Stage one upload; on IO failure clean the sibling staged file first
     * (so a failing second upload never orphans the first) and report a
     * plain field error — before any DB update.
     */
    private function stageOrFail(Request $request, string $field, int $tenantId, ?string $siblingStaged): string
    {
        /** @var UploadedFile $file */
        $file = $request->file($field);

        $staged = TenantMediaStorage::stage($file, $tenantId);

        if ($staged === null) {
            $this->deleteQuietly($siblingStaged, $tenantId);

            $label = $field === 'logo' ? __('validation.business.logo_label') : __('validation.business.cover_label');

            throw ValidationException::withMessages([
                $field => __('validation.business.upload_failed', ['label' => $label]),
            ]);
        }

        return $staged;
    }

    private function deleteQuietly(?string $path, int $tenantId): void
    {
        if ($path === null) {
            return;
        }

        try {
            TenantMediaStorage::deleteOwned($path, $tenantId);
        } catch (Throwable) {
            // Staging cleanup is best-effort; the request outcome is
            // decided by the caller, never by a delete failure.
        }
    }
}
