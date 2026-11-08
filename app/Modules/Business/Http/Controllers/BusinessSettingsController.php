<?php

namespace App\Modules\Business\Http\Controllers;

use App\Modules\Business\BusinessProfileReader;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use App\Shared\Media\TenantMediaPath;
use App\Shared\Media\TenantMediaStorage;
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
            'status' => $request->session()->get('status'),
        ]);
    }

    public function update(Request $request): RedirectResponse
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
                        $fail('İşletme adı boş olamaz.');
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
            'name.required' => 'İşletme adı zorunludur.',
            'name.max' => 'İşletme adı en fazla 120 karakter olabilir.',
            'description.string' => 'Açıklama metin olmalıdır.',
            'description.max' => 'Açıklama en fazla 1000 karakter olabilir.',
            'logo.image' => 'Logo geçerli bir görsel dosyası olmalıdır.',
            'logo.mimes' => 'Logo yalnızca JPG, PNG veya WebP olabilir.',
            'logo.extensions' => 'Logo dosya uzantısı jpg, jpeg, png veya webp olmalıdır.',
            'logo.dimensions' => 'Logo en fazla 4096x4096 piksel olabilir.',
            'logo.max' => 'Logo dosyası en fazla 2 MB olabilir.',
            'cover.image' => 'Kapak geçerli bir görsel dosyası olmalıdır.',
            'cover.mimes' => 'Kapak yalnızca JPG, PNG veya WebP olabilir.',
            'cover.extensions' => 'Kapak dosya uzantısı jpg, jpeg, png veya webp olmalıdır.',
            'cover.dimensions' => 'Kapak en fazla 4096x4096 piksel olabilir.',
            'cover.max' => 'Kapak dosyası en fazla 5 MB olabilir.',
            'remove_logo.boolean' => 'Geçersiz seçim.',
            'remove_cover.boolean' => 'Geçersiz seçim.',
        ]);

        // Server-owned fields: present means rejected (422 semantics),
        // never silently persisted. Absent/empty input is safely ignored.
        $forbidden = [];

        foreach (self::PROHIBITED as $field) {
            if ($request->has($field)) {
                $forbidden[$field] = 'Bu alan değiştirilemez.';
            }
        }

        if ($forbidden !== []) {
            throw ValidationException::withMessages($forbidden);
        }

        $removeLogo = $request->boolean('remove_logo');
        $removeCover = $request->boolean('remove_cover');

        if ($request->hasFile('logo') && $removeLogo) {
            throw ValidationException::withMessages([
                'logo' => 'Yeni logo yüklerken kaldırma işaretini kaldırın.',
            ]);
        }

        if ($request->hasFile('cover') && $removeCover) {
            throw ValidationException::withMessages([
                'cover' => 'Yeni kapak yüklerken kaldırma işaretini kaldırın.',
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

        try {
            /** @var array{string|null, string|null} $replaced */
            $replaced = DB::transaction(function () use ($validated, $tenantId, $removeLogo, $removeCover, $stagedLogo, $stagedCover): array {
                $fresh = Tenant::query()->whereKey($tenantId)->lockForUpdate()->firstOrFail();

                $oldLogo = is_string($fresh->getAttribute('logo_path')) ? (string) $fresh->getAttribute('logo_path') : null;
                $oldCover = is_string($fresh->getAttribute('cover_path')) ? (string) $fresh->getAttribute('cover_path') : null;

                $fresh->setAttribute('name', trim((string) $validated['name']));

                $description = $validated['description'] ?? null;
                $fresh->setAttribute(
                    'description',
                    is_string($description) && trim($description) !== '' ? trim($description) : null
                );

                if ($stagedLogo !== null) {
                    $fresh->setAttribute('logo_path', $stagedLogo);
                } elseif ($removeLogo) {
                    $fresh->setAttribute('logo_path', null);
                }

                if ($stagedCover !== null) {
                    $fresh->setAttribute('cover_path', $stagedCover);
                } elseif ($removeCover) {
                    $fresh->setAttribute('cover_path', null);
                }

                $fresh->save();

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
        // referenced by any field. Deletion failure keeps the success.
        $current = Tenant::query()->whereKey($tenantId)->firstOrFail(['logo_path', 'cover_path']);
        $stillReferenced = [
            (string) $current->getAttribute('logo_path'),
            (string) $current->getAttribute('cover_path'),
        ];

        foreach ([$replaced[0], $replaced[1]] as $oldPath) {
            if ($oldPath === null || in_array($oldPath, $stillReferenced, true)) {
                continue;
            }

            if (! TenantMediaPath::isOwnedBy($oldPath, $tenantId)) {
                continue;
            }

            if (! TenantMediaStorage::deleteOwned($oldPath, $tenantId)) {
                Log::warning('business.media.delete_failed', ['tenant_id' => $tenantId]);
            }
        }

        return redirect()
            ->to('/yonetim/isletme-ayarlari', 303)
            ->with('status', 'İşletme bilgileri kaydedildi.');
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

            $label = $field === 'logo' ? 'Logo' : 'Kapak';

            throw ValidationException::withMessages([
                $field => $label.' yüklenemedi, lütfen tekrar deneyin.',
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
