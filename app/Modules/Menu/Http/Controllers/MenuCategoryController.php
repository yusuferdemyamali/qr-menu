<?php

namespace App\Modules\Menu\Http\Controllers;

use App\Modules\Menu\Models\Category;
use App\Modules\Subscriptions\Enums\ResourceKey;
use App\Modules\Subscriptions\Services\QuotaService;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Owner category CRUD + ordering (Phase 04).
 *
 * All endpoints run on the current host tenant only; {category} binding is
 * tenant-scoped so foreign IDs 404. Deletes are refused while products
 * reference the category (including a race lost at the RESTRICT FK, which
 * surfaces as the same validation error — never a 500).
 */
class MenuCategoryController
{
    /**
     * @var array<int, string>
     */
    private const array PROHIBITED = [
        'tenant_id',
    ];

    /**
     * @return array<string, mixed>
     */
    private function rules(): array
    {
        $max = (int) config('menu.category_name_max', 120);

        return [
            'name' => [
                'required',
                'string',
                "max:{$max}",
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_string($value) && trim($value) === '') {
                        $fail('Kategori adı boş olamaz.');
                    }
                },
            ],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
            'is_visible' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return [
            'name.required' => 'Kategori adı zorunludur.',
            'name.string' => 'Kategori adı metin olmalıdır.',
            'name.max' => 'Kategori adı en fazla 120 karakter olabilir.',
            'sort_order.integer' => 'Sıralama sayı olmalıdır.',
            'sort_order.min' => 'Sıralama 0 veya daha büyük olmalıdır.',
            'sort_order.max' => 'Sıralama çok büyük.',
            'is_visible.boolean' => 'Geçersiz görünürlük seçimi.',
        ];
    }

    private function rejectProhibited(Request $request): void
    {
        $forbidden = [];

        foreach (self::PROHIBITED as $field) {
            if ($request->has($field)) {
                $forbidden[$field] = 'Bu alan değiştirilemez.';
            }
        }

        if ($forbidden !== []) {
            throw ValidationException::withMessages($forbidden);
        }
    }

    public function store(Request $request, QuotaService $quotas): RedirectResponse
    {
        $this->rejectProhibited($request);

        /** @var array<string, mixed> $validated */
        $validated = $request->validate($this->rules(), $this->messages());

        $tenant = TenantContext::require();
        $tenantId = (int) $tenant->getKey();

        DB::transaction(function () use ($validated, $tenantId, $quotas): void {
            /** @var Tenant $locked */
            $locked = Tenant::query()->whereKey($tenantId)->lockForUpdate()->firstOrFail();

            // Quota check runs inside the tenant row lock: concurrent
            // creates serialize here, so the count can never go stale.
            $quotas->assertCanCreate($locked, ResourceKey::Categories);

            $sortOrder = $validated['sort_order'] ?? null;

            if (! is_int($sortOrder)) {
                $sortOrder = (int) (Category::query()->max('sort_order') ?? -1) + 1;
            }

            Category::query()->create([
                'name' => trim((string) $validated['name']),
                'sort_order' => $sortOrder,
                'is_visible' => array_key_exists('is_visible', $validated)
                    ? (bool) $validated['is_visible']
                    : true,
            ]);
        });

        return redirect()->to('/yonetim/menu', 303)->with('status', 'Kategori eklendi.');
    }

    // NOTE: {category} is read from the route explicitly because the {slug}
    // domain placeholder occupies the first route parameter and non-class
    // controller arguments resolve positionally. Tenant-scoped explicit
    // binding (routes/tenant.php) turns foreign IDs into 404 before this.
    public function show(Request $request): JsonResponse
    {
        $category = $request->route('category');

        if (! $category instanceof Category) {
            abort(404);
        }

        return response()->json([
            'id' => (int) $category->getKey(),
            'name' => (string) $category->getAttribute('name'),
            'sort_order' => (int) $category->getAttribute('sort_order'),
            'is_visible' => (bool) $category->getAttribute('is_visible'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->rejectProhibited($request);

        /** @var array<string, mixed> $validated */
        $validated = $request->validate($this->rules(), $this->messages());

        $category = $request->route('category');

        if (! $category instanceof Category) {
            abort(404);
        }

        $tenant = TenantContext::require();
        $tenantId = (int) $tenant->getKey();

        DB::transaction(function () use ($validated, $category, $tenantId): void {
            Tenant::query()->whereKey($tenantId)->lockForUpdate()->firstOrFail();

            $fresh = Category::query()->whereKey($category->getKey())->firstOrFail();

            $fresh->setAttribute('name', trim((string) $validated['name']));

            if (array_key_exists('sort_order', $validated) && $validated['sort_order'] !== null) {
                $fresh->setAttribute('sort_order', (int) $validated['sort_order']);
            }

            if (array_key_exists('is_visible', $validated)) {
                $fresh->setAttribute('is_visible', (bool) $validated['is_visible']);
            }

            $fresh->save();
        });

        return redirect()->to('/yonetim/menu', 303)->with('status', 'Kategori güncellendi.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $category = $request->route('category');

        if (! $category instanceof Category) {
            abort(404);
        }

        $tenant = TenantContext::require();
        $tenantId = (int) $tenant->getKey();
        $categoryId = (int) $category->getKey();

        try {
            DB::transaction(function () use ($categoryId, $tenantId): void {
                Tenant::query()->whereKey($tenantId)->lockForUpdate()->firstOrFail();

                $fresh = Category::query()->whereKey($categoryId)->firstOrFail();

                if ($fresh->products()->count() > 0) {
                    throw ValidationException::withMessages([
                        'category' => 'Bu kategoride ürünler bulunduğu için silinemez. Önce ürünleri taşıyın veya silin.',
                    ]);
                }

                $fresh->delete();
            });
        } catch (QueryException $e) {
            // Lost a race: a product was attached after the count check and
            // the RESTRICT FK refused the delete. Same safe validation error.
            if (! in_array($e->getCode(), ['23503', '23000'], true)) {
                throw $e;
            }

            throw ValidationException::withMessages([
                'category' => 'Bu kategoride ürünler bulunduğu için silinemez. Önce ürünleri taşıyın veya silin.',
            ]);
        }

        return redirect()->to('/yonetim/menu', 303)->with('status', 'Kategori silindi.');
    }

    public function reorder(Request $request): RedirectResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['required', 'integer', 'min:1'],
        ], [
            'ids.required' => 'Sıralama için kategori listesi zorunludur.',
            'ids.array' => 'Sıralama listesi geçersiz.',
            'ids.*.required' => 'Sıralama listesi geçersiz.',
            'ids.*.integer' => 'Sıralama listesi geçersiz.',
            'ids.*.min' => 'Sıralama listesi geçersiz.',
        ]);

        /** @var array<int, int> $ids */
        $ids = array_map('intval', (array) $validated['ids']);

        $tenant = TenantContext::require();
        $tenantId = (int) $tenant->getKey();

        /** @var array<int, int> $current */
        $current = Category::query()->orderBy('id')->pluck('id')->map(
            fn ($id): int => (int) $id
        )->all();

        $sortedIds = $ids;
        sort($sortedIds);
        $sortedCurrent = $current;
        sort($sortedCurrent);

        if ($sortedIds !== $sortedCurrent || count($ids) !== count(array_unique($ids))) {
            throw ValidationException::withMessages([
                'ids' => 'Sıralama, mevcut kategorilerin tamamını ve yalnızca birer kez içermelidir.',
            ]);
        }

        DB::transaction(function () use ($ids, $tenantId): void {
            Tenant::query()->whereKey($tenantId)->lockForUpdate()->firstOrFail();

            foreach ($ids as $position => $id) {
                Category::query()->whereKey($id)->update(['sort_order' => $position]);
            }
        });

        return redirect()->to('/yonetim/menu', 303)->with('status', 'Kategori sıralaması kaydedildi.');
    }
}
