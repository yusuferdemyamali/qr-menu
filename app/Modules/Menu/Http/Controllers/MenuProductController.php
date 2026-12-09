<?php

namespace App\Modules\Menu\Http\Controllers;

use App\Modules\Menu\BusinessMenuReader;
use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\Product;
use App\Modules\Menu\Support\CalorieInput;
use App\Modules\Menu\Support\PriceInput;
use App\Modules\Menu\Support\ProductAllergens;
use App\Modules\Subscriptions\Enums\ResourceKey;
use App\Modules\Subscriptions\Services\QuotaService;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use App\Shared\Media\TenantMediaLedger;
use App\Shared\Media\TenantMediaStorage;
use App\Shared\Media\TenantStorageQuota;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Owner product CRUD + ordering (Phase 04).
 *
 * category_id must belong to the current host tenant (validated AND backed
 * by the composite DB FK; a race lost at the FK becomes the same field
 * error, never a 500). Images stage to private
 * tenants/{id}/products/{uuid}.jpg|png|webp; staged files are compensated
 * on DB failure and replaced files are deleted only after commit when no
 * product references them anymore.
 */
class MenuProductController
{
    /**
     * @var array<int, string>
     */
    private const array PROHIBITED = [
        'tenant_id',
        'image_path',
        'disk',
    ];

    /**
     * @return array<string, mixed>
     */
    private function rules(int $tenantId): array
    {
        $nameMax = (int) config('menu.product_name_max', 160);
        $descMax = (int) config('menu.product_description_max', 2000);
        $ingMax = (int) config('menu.product_ingredients_max', 2000);
        $imageMaxKb = (int) config('menu.product_image_max_kb', 2048);
        $maxWidth = (int) config('menu.max_image_width', 4096);
        $maxHeight = (int) config('menu.max_image_height', 4096);
        $allergenKeys = ProductAllergens::keys();

        return [
            'category_id' => [
                'required',
                'integer',
                Rule::exists('categories', 'id')->where('tenant_id', $tenantId),
            ],
            'name' => [
                'required',
                'string',
                "max:{$nameMax}",
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_string($value) && trim($value) === '') {
                        $fail(__('validation.product.name_blank'));
                    }
                },
            ],
            'description' => ['nullable', 'string', "max:{$descMax}"],
            'ingredients' => ['nullable', 'string', "max:{$ingMax}"],
            'allergens' => [
                'nullable',
                'array',
                'max:14',
                // Multipart arrays arrive with numeric keys; an associative
                // payload is a malformed list and must be rejected.
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value === null) {
                        return;
                    }

                    if (! is_array($value) || ! array_is_list($value)) {
                        $fail(__('validation.product.allergens_invalid'));
                    }
                },
            ],
            'allergens.*' => ['required', 'string', Rule::in($allergenKeys)],
            'calories' => [
                'nullable',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value === null) {
                        return;
                    }

                    if (is_string($value) && trim($value) === '') {
                        return;
                    }

                    if (CalorieInput::normalize($value) === null) {
                        $fail(__('validation.product.calorie_invalid'));
                    }
                },
            ],
            'price' => [
                'required',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (PriceInput::normalize($value) === null) {
                        $fail(__('validation.product.price_invalid'));
                    }
                },
            ],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
            'is_visible' => ['nullable', 'boolean'],
            'is_available' => ['nullable', 'boolean'],
            'image' => [
                'nullable',
                'file',
                'image',
                'mimes:jpeg,png,webp',
                'extensions:jpg,jpeg,png,webp',
                "dimensions:max_width={$maxWidth},max_height={$maxHeight}",
                "max:{$imageMaxKb}",
            ],
            'remove_image' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return [
            'category_id.required' => __('validation.product.category_required'),
            'category_id.integer' => __('validation.product.category_integer'),
            'category_id.exists' => __('validation.product.category_exists'),
            'name.required' => __('validation.product.name_required'),
            'name.string' => __('validation.product.name_string'),
            'name.max' => __('validation.product.name_max'),
            'description.string' => __('validation.product.description_string'),
            'description.max' => __('validation.product.description_max'),
            'ingredients.string' => __('validation.product.ingredients_string'),
            'ingredients.max' => __('validation.product.ingredients_max'),
            'allergens.array' => __('validation.product.allergens_array'),
            'allergens.max' => __('validation.product.allergens_max'),
            'allergens.*.required' => __('validation.product.allergen_required'),
            'allergens.*.string' => __('validation.product.allergen_string'),
            'allergens.*.in' => __('validation.product.allergen_in'),
            'price.required' => __('validation.product.price_required'),
            'sort_order.integer' => __('validation.product.sort_integer'),
            'sort_order.min' => __('validation.product.sort_min'),
            'sort_order.max' => __('validation.product.sort_max'),
            'is_visible.boolean' => __('validation.product.visibility_invalid'),
            'is_available.boolean' => __('validation.product.availability_invalid'),
            'image.file' => __('validation.product.image_file'),
            'image.image' => __('validation.product.image_image'),
            'image.mimes' => __('validation.product.image_mimes'),
            'image.extensions' => __('validation.product.image_extensions'),
            'image.dimensions' => __('validation.product.image_dimensions'),
            'image.max' => __('validation.product.image_max'),
            'remove_image.boolean' => __('validation.product.remove_boolean'),
        ];
    }

    private function rejectProhibited(Request $request): void
    {
        $forbidden = [];

        foreach (self::PROHIBITED as $field) {
            if ($request->has($field)) {
                $forbidden[$field] = __('validation.forbidden');
            }
        }

        if ($forbidden !== []) {
            throw ValidationException::withMessages($forbidden);
        }
    }

    public function store(Request $request, QuotaService $quotas): RedirectResponse
    {
        $this->rejectProhibited($request);

        $tenant = TenantContext::require();
        $tenantId = (int) $tenant->getKey();

        /** @var array<string, mixed> $validated */
        $validated = $request->validate($this->rules($tenantId), $this->messages());

        if ($request->hasFile('image') && $request->boolean('remove_image')) {
            throw ValidationException::withMessages([
                'image' => __('validation.product.image_conflict'),
            ]);
        }

        $staged = $request->hasFile('image')
            ? $this->stageOrFail($request, $tenantId)
            : null;

        // Server-side size of the staged file (never client-reported).
        $newBytes = $staged !== null ? TenantMediaLedger::sizeOf($staged) : 0;

        try {
            DB::transaction(function () use ($validated, $tenantId, $staged, $quotas, $newBytes): void {
                /** @var Tenant $locked */
                $locked = Tenant::query()->whereKey($tenantId)->lockForUpdate()->firstOrFail();

                // Quota check runs inside the tenant row lock: concurrent
                // creates serialize here, so the count can never go stale
                // and two racers cannot both slip under the limit.
                $quotas->assertCanCreate($locked, ResourceKey::Products);

                // Storage gate on the same lock: the ledger reserve below
                // makes check+reserve atomic across concurrent uploads.
                TenantStorageQuota::assertDelta($quotas, $locked, $newBytes);

                if ($staged !== null) {
                    TenantMediaLedger::record($tenantId, $staged, $newBytes);
                }

                // Re-check inside the lock: the category may have moved or a
                // forged ID may have slipped past earlier validation.
                Category::query()->whereKey((int) $validated['category_id'])->firstOrFail();

                $sortOrder = $validated['sort_order'] ?? null;

                if (! is_int($sortOrder)) {
                    $sortOrder = (int) (Product::query()
                        ->where('category_id', (int) $validated['category_id'])
                        ->max('sort_order') ?? -1) + 1;
                }

                $product = new Product([
                    'category_id' => (int) $validated['category_id'],
                    'name' => trim((string) $validated['name']),
                    'description' => $this->cleanDescription($validated['description'] ?? null),
                    'ingredients' => $this->cleanIngredients($validated['ingredients'] ?? null),
                    'allergens' => $this->cleanAllergens($validated['allergens'] ?? null),
                    'calories' => $this->cleanCalories($validated['calories'] ?? null),
                    'price' => PriceInput::normalize($validated['price']),
                    'sort_order' => $sortOrder,
                    'is_visible' => array_key_exists('is_visible', $validated)
                        ? (bool) $validated['is_visible']
                        : true,
                    'is_available' => array_key_exists('is_available', $validated)
                        ? (bool) $validated['is_available']
                        : true,
                ]);

                if ($staged !== null) {
                    $product->setAttribute('image_path', $staged);
                }

                $product->save();
            });
        } catch (QueryException $e) {
            $this->deleteQuietly($staged, $tenantId);

            if (in_array($e->getCode(), ['23503', '23000'], true)) {
                throw ValidationException::withMessages([
                    'category_id' => __('validation.product.category_invalid'),
                ]);
            }

            throw $e;
        } catch (Throwable $e) {
            $this->deleteQuietly($staged, $tenantId);

            throw $e;
        }

        return redirect()->to('/yonetim/menu', 303)->with('status', __('notifications.product_created'));
    }

    // NOTE: {product} is read from the route explicitly because the {slug}
    // domain placeholder occupies the first route parameter and non-class
    // controller arguments resolve positionally. Tenant-scoped explicit
    // binding (routes/tenant.php) turns foreign IDs into 404 before this.
    // Multipart POST with _method=PATCH is routed here by Laravel's method
    // spoofing, exactly like the business settings form.
    public function show(Request $request): JsonResponse
    {
        $product = $request->route('product');

        if (! $product instanceof Product) {
            abort(404);
        }

        $tenantId = (int) TenantContext::require()->getKey();

        return response()->json($this->row($product->fresh() ?? $product, $tenantId));
    }

    public function update(Request $request, QuotaService $quotas): RedirectResponse
    {
        $this->rejectProhibited($request);

        $product = $request->route('product');

        if (! $product instanceof Product) {
            abort(404);
        }

        $tenant = TenantContext::require();
        $tenantId = (int) $tenant->getKey();
        $productId = (int) $product->getKey();

        /** @var array<string, mixed> $validated */
        $validated = $request->validate($this->rules($tenantId), $this->messages());

        if ($request->hasFile('image') && $request->boolean('remove_image')) {
            throw ValidationException::withMessages([
                'image' => __('validation.product.image_conflict'),
            ]);
        }

        $staged = $request->hasFile('image')
            ? $this->stageOrFail($request, $tenantId)
            : null;

        $removeImage = $request->boolean('remove_image');

        // Server-side size of the staged file (never client-reported).
        $newBytes = $staged !== null ? TenantMediaLedger::sizeOf($staged) : 0;

        try {
            /** @var string|null $replaced */
            $replaced = DB::transaction(function () use ($validated, $productId, $tenantId, $staged, $removeImage, $quotas, $newBytes): ?string {
                /** @var Tenant $locked */
                $locked = Tenant::query()->whereKey($tenantId)->lockForUpdate()->firstOrFail();

                $fresh = Product::query()->whereKey($productId)->firstOrFail();

                Category::query()->whereKey((int) $validated['category_id'])->firstOrFail();

                $oldImage = is_string($fresh->getAttribute('image_path'))
                    ? (string) $fresh->getAttribute('image_path')
                    : null;

                // Net-delta gate on the tenant lock: a replace frees its
                // old bytes for the new file; a pure removal needs no
                // gate. Reserve the staged file in the same transaction.
                $freedBytes = ($staged !== null || $removeImage) && $oldImage !== null
                    ? TenantMediaLedger::sizeOf($oldImage)
                    : 0;

                TenantStorageQuota::assertDelta($quotas, $locked, $newBytes, $freedBytes);

                $fresh->setAttribute('category_id', (int) $validated['category_id']);
                $fresh->setAttribute('name', trim((string) $validated['name']));
                $fresh->setAttribute('description', $this->cleanDescription($validated['description'] ?? null));
                $fresh->setAttribute('price', PriceInput::normalize($validated['price']));

                // Omitted detail fields preserve existing values for legacy
                // payloads; explicit null/blank/[] clears to null. Inertia
                // multipart omits empty arrays, so the owner client sends
                // null to clear allergens on updates.
                if (array_key_exists('ingredients', $validated)) {
                    $fresh->setAttribute('ingredients', $this->cleanIngredients($validated['ingredients']));
                }

                if (array_key_exists('allergens', $validated)) {
                    $fresh->setAttribute('allergens', $this->cleanAllergens($validated['allergens']));
                }

                if (array_key_exists('calories', $validated)) {
                    $fresh->setAttribute('calories', $this->cleanCalories($validated['calories']));
                }

                if (array_key_exists('sort_order', $validated) && $validated['sort_order'] !== null) {
                    $fresh->setAttribute('sort_order', (int) $validated['sort_order']);
                }

                if (array_key_exists('is_visible', $validated)) {
                    $fresh->setAttribute('is_visible', (bool) $validated['is_visible']);
                }

                if (array_key_exists('is_available', $validated)) {
                    $fresh->setAttribute('is_available', (bool) $validated['is_available']);
                }

                if ($staged !== null) {
                    $fresh->setAttribute('image_path', $staged);
                } elseif ($removeImage) {
                    $fresh->setAttribute('image_path', null);
                }

                if ($staged !== null) {
                    TenantMediaLedger::record($tenantId, $staged, $newBytes);
                }

                $fresh->save();

                return $oldImage;
            });
        } catch (QueryException $e) {
            $this->deleteQuietly($staged, $tenantId);

            if (in_array($e->getCode(), ['23503', '23000'], true)) {
                throw ValidationException::withMessages([
                    'category_id' => __('validation.product.category_invalid'),
                ]);
            }

            throw $e;
        } catch (Throwable $e) {
            $this->deleteQuietly($staged, $tenantId);

            throw $e;
        }

        // Only after commit: delete the replaced file when no product row
        // references it anymore. Deletion failure keeps the success.
        $this->deleteIfUnreferenced($replaced, $staged, $tenantId);

        return redirect()->to('/yonetim/menu', 303)->with('status', __('notifications.product_updated'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $product = $request->route('product');

        if (! $product instanceof Product) {
            abort(404);
        }

        $tenant = TenantContext::require();
        $tenantId = (int) $tenant->getKey();
        $productId = (int) $product->getKey();

        /** @var string|null $removed */
        $removed = DB::transaction(function () use ($productId, $tenantId): ?string {
            Tenant::query()->whereKey($tenantId)->lockForUpdate()->firstOrFail();

            $fresh = Product::query()->whereKey($productId)->firstOrFail();

            $oldImage = is_string($fresh->getAttribute('image_path'))
                ? (string) $fresh->getAttribute('image_path')
                : null;

            $fresh->delete();

            return $oldImage;
        });

        $this->deleteIfUnreferenced($removed, null, $tenantId);

        return redirect()->to('/yonetim/menu', 303)->with('status', __('notifications.product_deleted'));
    }

    public function reorder(Request $request): RedirectResponse
    {
        $tenant = TenantContext::require();
        $tenantId = (int) $tenant->getKey();

        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'category_id' => [
                'required',
                'integer',
                Rule::exists('categories', 'id')->where('tenant_id', $tenantId),
            ],
            'ids' => ['required', 'array'],
            'ids.*' => ['required', 'integer', 'min:1'],
        ], [
            'category_id.required' => __('validation.product.category_required'),
            'category_id.integer' => __('validation.product.category_integer'),
            'category_id.exists' => __('validation.product.category_exists'),
            'ids.required' => __('validation.product.reorder_required'),
            'ids.array' => __('validation.product.reorder_invalid'),
            'ids.*.required' => __('validation.product.reorder_invalid'),
            'ids.*.integer' => __('validation.product.reorder_invalid'),
            'ids.*.min' => __('validation.product.reorder_invalid'),
        ]);

        $categoryId = (int) $validated['category_id'];

        /** @var array<int, int> $ids */
        $ids = array_map('intval', (array) $validated['ids']);

        /** @var array<int, int> $current */
        $current = Product::query()->where('category_id', $categoryId)
            ->orderBy('id')->pluck('id')->map(
                fn ($id): int => (int) $id
            )->all();

        $sortedIds = $ids;
        sort($sortedIds);
        $sortedCurrent = $current;
        sort($sortedCurrent);

        if ($sortedIds !== $sortedCurrent || count($ids) !== count(array_unique($ids))) {
            throw ValidationException::withMessages([
                'ids' => __('validation.product.reorder_complete'),
            ]);
        }

        DB::transaction(function () use ($ids, $tenantId): void {
            Tenant::query()->whereKey($tenantId)->lockForUpdate()->firstOrFail();

            foreach ($ids as $position => $id) {
                Product::query()->whereKey($id)->update(['sort_order' => $position]);
            }
        });

        return redirect()->to('/yonetim/menu', 303)->with('status', __('notifications.product_reordered'));
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Product $product, int $tenantId): array
    {
        $allergens = $product->getAttribute('allergens');

        if (! is_array($allergens)) {
            $allergens = null;
        }

        return [
            'id' => (int) $product->getKey(),
            'category_id' => (int) $product->getAttribute('category_id'),
            'name' => (string) $product->getAttribute('name'),
            'description' => $product->getAttribute('description') !== null
                ? (string) $product->getAttribute('description')
                : null,
            'ingredients' => $product->getAttribute('ingredients') !== null
                ? (string) $product->getAttribute('ingredients')
                : null,
            'allergens' => $allergens,
            'calories' => CalorieInput::stored($product->getAttribute('calories')),
            'price' => PriceInput::stored($product->getAttribute('price')),
            'image_url' => BusinessMenuReader::managementImageUrl(
                $product->getAttribute('image_path'),
                (int) $product->getKey(),
                $tenantId
            ),
            'sort_order' => (int) $product->getAttribute('sort_order'),
            'is_visible' => (bool) $product->getAttribute('is_visible'),
            'is_available' => (bool) $product->getAttribute('is_available'),
        ];
    }

    private function cleanDescription(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return trim($value);
    }

    private function cleanIngredients(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return trim($value);
    }

    /**
     * @return list<string>|null
     */
    private function cleanAllergens(mixed $value): ?array
    {
        if ($value === null) {
            return null;
        }

        if (! is_array($value)) {
            return null;
        }

        return ProductAllergens::normalizeForStorage($value);
    }

    private function cleanCalories(mixed $value): ?string
    {
        return CalorieInput::normalize($value);
    }

    private function stageOrFail(Request $request, int $tenantId): string
    {
        /** @var UploadedFile $file */
        $file = $request->file('image');

        $staged = TenantMediaStorage::stageProduct($file, $tenantId);

        if ($staged === null) {
            throw ValidationException::withMessages([
                'image' => __('validation.product.upload_failed'),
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
            TenantMediaStorage::deleteProductOwned($path, $tenantId);
        } catch (Throwable) {
            // Staging cleanup is best-effort; the request outcome is decided
            // by the caller, never by a delete failure.
        }
    }

    private function deleteIfUnreferenced(?string $oldPath, ?string $staged, int $tenantId): void
    {
        if ($oldPath === null || $oldPath === $staged) {
            return;
        }

        if (! TenantMediaStorage::isProductOwnedBy($oldPath, $tenantId)) {
            return;
        }

        if (Product::query()->withoutGlobalScopes()->where('image_path', $oldPath)->exists()) {
            return;
        }

        if (! TenantMediaStorage::deleteProductOwned($oldPath, $tenantId)) {
            Log::warning('menu.product-image.delete_failed', ['tenant_id' => $tenantId]);
        }

        // Reconcile the ledger to disk reality: gone frees the bytes, a
        // still-present file (delete failure) keeps its row and frees
        // nothing. Shared paths never reach here (early return above), so
        // a double-referenced file is never double-freed.
        TenantMediaLedger::sync($oldPath, $tenantId);
    }
}
