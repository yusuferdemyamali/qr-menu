<?php

namespace App\Modules\Pages\Http\Controllers;

use App\Modules\Pages\Models\Page;
use App\Modules\Pages\PageBlockPresenter;
use App\Modules\Pages\PageMediaCleaner;
use App\Modules\Pages\PageSlug;
use App\Modules\Subscriptions\Enums\FeatureKey;
use App\Modules\Subscriptions\Enums\ResourceKey;
use App\Modules\Subscriptions\Exceptions\FeatureNotAvailableException;
use App\Modules\Subscriptions\Services\EntitlementService;
use App\Modules\Subscriptions\Services\QuotaService;
use App\Modules\Subscriptions\Services\SubscriptionService;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Owner page CRUD + ordering (Phase 06).
 *
 * All endpoints run on the current host tenant only; {page} binding is
 * tenant-scoped so foreign IDs resolve to 404. Slugs are unique per
 * tenant (friendly pre-check, DB constraint decides races) and can never
 * be system route heads. Unknown request keys are rejected — only the
 * explicit allowlist below is ever persisted.
 */
class PageController
{
    /**
     * @var array<int, string>
     */
    private const array PROHIBITED = [
        'tenant_id',
        'id',
    ];

    /**
     * @var array<int, string>
     */
    private const array ALLOWED = [
        'title',
        'slug',
        'is_published',
        'show_in_navigation',
        'sort_order',
    ];

    /**
     * @return array<string, mixed>
     */
    private function rules(?int $ignoreId = null): array
    {
        $tenantId = (int) TenantContext::require()->getKey();
        $titleMax = (int) config('pages.title_max', 160);
        $slugMax = (int) config('pages.slug_max', 60);

        $unique = Rule::unique('pages', 'slug')->where('tenant_id', $tenantId);

        if ($ignoreId !== null) {
            $unique->ignore($ignoreId);
        }

        return [
            'title' => [
                'required',
                'string',
                "max:{$titleMax}",
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_string($value) && trim($value) === '') {
                        $fail('Sayfa başlığı boş olamaz.');
                    }
                },
            ],
            'slug' => [
                'required',
                'string',
                "max:{$slugMax}",
                'regex:'.PageSlug::pattern(),
                $unique,
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (PageSlug::isReserved($value)) {
                        $fail('Bu adres sistem tarafından kullanılıyor; başka bir adres seçin.');
                    }
                },
            ],
            'is_published' => ['nullable', 'boolean'],
            'show_in_navigation' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return [
            'title.required' => 'Sayfa başlığı zorunludur.',
            'title.string' => 'Sayfa başlığı metin olmalıdır.',
            'title.max' => 'Sayfa başlığı en fazla 160 karakter olabilir.',
            'slug.required' => 'Sayfa adresi zorunludur.',
            'slug.string' => 'Sayfa adresi metin olmalıdır.',
            'slug.max' => 'Sayfa adresi en fazla 60 karakter olabilir.',
            'slug.regex' => 'Sayfa adresi küçük harf, rakam veya tire içermeli; başında/sonda tire olmamalıdır.',
            'slug.unique' => 'Bu sayfa adresi zaten kullanılıyor.',
            'is_published.boolean' => 'Geçersiz yayın seçimi.',
            'show_in_navigation.boolean' => 'Geçersiz navigasyon seçimi.',
            'sort_order.integer' => 'Sıralama sayı olmalıdır.',
            'sort_order.min' => 'Sıralama 0 veya daha büyük olmalıdır.',
            'sort_order.max' => 'Sıralama çok büyük.',
        ];
    }

    private function rejectProhibitedAndUnknown(Request $request): void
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

            if (! in_array($key, self::ALLOWED, true) && ! array_key_exists($key, $forbidden)) {
                $forbidden[$key] = 'Bu alan kabul edilmiyor.';
            }
        }

        if ($forbidden !== []) {
            throw ValidationException::withMessages($forbidden);
        }
    }

    public function index(Request $request): InertiaResponse
    {
        $tenant = TenantContext::require();
        $user = Auth::guard('web')->user();

        $pages = Page::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->withCount('blocks')
            ->get();

        return Inertia::render('pages/index', [
            'tenant' => [
                'name' => $tenant->name,
                'slug' => $tenant->slug,
            ],
            'owner' => [
                'name' => $user->name,
                'email' => $user->email,
            ],
            'pages' => $pages->map(fn (Page $page): array => [
                'id' => (int) $page->getKey(),
                'title' => (string) $page->getAttribute('title'),
                'slug' => (string) $page->getAttribute('slug'),
                'is_published' => (bool) $page->getAttribute('is_published'),
                'show_in_navigation' => (bool) $page->getAttribute('show_in_navigation'),
                'sort_order' => (int) $page->getAttribute('sort_order'),
                'blocks_count' => (int) $page->getAttribute('blocks_count'),
            ])->all(),
            ...$this->entitlementProps($tenant),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $tenant = TenantContext::require();

        // Feature gate first: a tenant without the pages feature answers
        // 403 regardless of payload validity (never a plan-name check,
        // never client input).
        $this->requirePagesEnabled($tenant);

        $this->rejectProhibitedAndUnknown($request);

        /** @var array<string, mixed> $validated */
        $validated = $request->validate($this->rules(), $this->messages());

        $tenantId = (int) $tenant->getKey();

        try {
            /** @var Page $page */
            $page = DB::transaction(function () use ($validated, $tenant, $tenantId): Page {
                Tenant::query()->whereKey($tenantId)->lockForUpdate()->firstOrFail();

                // Quota is enforced inside the tenant lock: concurrent
                // creates at the boundary serialize here, so the loser
                // observes the winner's row and answers 422 instead of
                // overshooting the plan limit.
                app(QuotaService::class)->assertCanCreate($tenant, ResourceKey::Pages);

                // Multipart bodies arrive as strings: cast the validated
                // value instead of ignoring it.
                $sortOrder = $validated['sort_order'] ?? null;
                $sortOrder = $sortOrder !== null
                    ? (int) $sortOrder
                    : (int) (Page::query()->max('sort_order') ?? -1) + 1;

                return Page::query()->create([
                    'title' => trim((string) $validated['title']),
                    'slug' => (string) $validated['slug'],
                    'is_published' => array_key_exists('is_published', $validated)
                        ? (bool) $validated['is_published']
                        : false,
                    'show_in_navigation' => array_key_exists('show_in_navigation', $validated)
                        ? (bool) $validated['show_in_navigation']
                        : false,
                    'sort_order' => $sortOrder,
                ]);
            });
        } catch (QueryException $e) {
            // Lost a slug race: the DB unique constraint decides, mapped
            // back to the exact field — never a partial record or a 500.
            if (in_array($e->getCode(), ['23505', '23000'], true)) {
                throw ValidationException::withMessages([
                    'slug' => 'Bu sayfa adresi zaten kullanılıyor.',
                ]);
            }

            throw $e;
        }

        return redirect()->to('/yonetim/sayfalar/'.((int) $page->getKey()), 303)->with('status', 'Sayfa oluşturuldu.');
    }

    // NOTE: {page} is read from the route explicitly because the {slug}
    // domain placeholder occupies the first route parameter and non-class
    // controller arguments resolve positionally. Tenant-scoped explicit
    // binding (routes/tenant.php) turns foreign IDs into 404 before this.
    public function edit(Request $request): InertiaResponse
    {
        $page = $request->route('page');

        if (! $page instanceof Page) {
            abort(404);
        }

        $tenant = TenantContext::require();
        $user = Auth::guard('web')->user();
        $tenantId = (int) $tenant->getKey();

        $blocks = $page->blocks()->orderBy('sort_order')->orderBy('id')->get();

        return Inertia::render('pages/edit', [
            'tenant' => [
                'name' => $tenant->name,
                'slug' => $tenant->slug,
            ],
            'owner' => [
                'name' => $user->name,
                'email' => $user->email,
            ],
            'page' => [
                'id' => (int) $page->getKey(),
                'title' => (string) $page->getAttribute('title'),
                'slug' => (string) $page->getAttribute('slug'),
                'is_published' => (bool) $page->getAttribute('is_published'),
                'show_in_navigation' => (bool) $page->getAttribute('show_in_navigation'),
                'sort_order' => (int) $page->getAttribute('sort_order'),
                'blocks' => $blocks
                    ->map(fn ($block): ?array => PageBlockPresenter::forOwner($block, (int) $page->getKey(), $tenantId))
                    ->filter()
                    ->values()
                    ->all(),
            ],
            ...$this->entitlementProps($tenant),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $page = $request->route('page');

        if (! $page instanceof Page) {
            abort(404);
        }

        $this->rejectProhibitedAndUnknown($request);

        $tenant = TenantContext::require();
        $tenantId = (int) $tenant->getKey();
        $pageId = (int) $page->getKey();

        // Faz 10.4 §8: pages-unentitled tenants keep their rows but cannot
        // edit, publish or reorder them (destroy stays allowed for cleanup).
        $this->requirePagesEnabled($tenant);

        /** @var array<string, mixed> $validated */
        $validated = $request->validate($this->rules($pageId), $this->messages());

        try {
            DB::transaction(function () use ($validated, $pageId, $tenantId): void {
                Tenant::query()->whereKey($tenantId)->lockForUpdate()->firstOrFail();

                $fresh = Page::query()->whereKey($pageId)->firstOrFail();

                $fresh->setAttribute('title', trim((string) $validated['title']));
                $fresh->setAttribute('slug', (string) $validated['slug']);

                if (array_key_exists('is_published', $validated)) {
                    $fresh->setAttribute('is_published', (bool) $validated['is_published']);
                }

                if (array_key_exists('show_in_navigation', $validated)) {
                    $fresh->setAttribute('show_in_navigation', (bool) $validated['show_in_navigation']);
                }

                if (array_key_exists('sort_order', $validated) && $validated['sort_order'] !== null) {
                    $fresh->setAttribute('sort_order', (int) $validated['sort_order']);
                }

                $fresh->save();
            });
        } catch (QueryException $e) {
            if (in_array($e->getCode(), ['23505', '23000'], true)) {
                throw ValidationException::withMessages([
                    'slug' => 'Bu sayfa adresi zaten kullanılıyor.',
                ]);
            }

            throw $e;
        }

        return redirect()->to('/yonetim/sayfalar/'.$pageId, 303)->with('status', 'Sayfa güncellendi.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $page = $request->route('page');

        if (! $page instanceof Page) {
            abort(404);
        }

        $tenant = TenantContext::require();
        $tenantId = (int) $tenant->getKey();
        $pageId = (int) $page->getKey();

        $cleaner = new PageMediaCleaner;

        DB::transaction(function () use ($pageId, $tenantId, $cleaner): void {
            Tenant::query()->whereKey($tenantId)->lockForUpdate()->firstOrFail();

            $fresh = Page::query()->whereKey($pageId)->firstOrFail();

            $cleaner->collect($fresh);

            $fresh->delete();
        });

        $cleaner->deleteCollected($tenantId);

        return redirect()->to('/yonetim/sayfalar', 303)->with('status', 'Sayfa silindi.');
    }

    public function reorder(Request $request): RedirectResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['required', 'integer', 'min:1'],
        ], [
            'ids.required' => 'Sıralama için sayfa listesi zorunludur.',
            'ids.array' => 'Sıralama listesi geçersiz.',
            'ids.*.required' => 'Sıralama listesi geçersiz.',
            'ids.*.integer' => 'Sıralama listesi geçersiz.',
            'ids.*.min' => 'Sıralama listesi geçersiz.',
        ]);

        /** @var array<int, int> $ids */
        $ids = array_map('intval', (array) $validated['ids']);

        if (count($ids) !== count(array_unique($ids))) {
            throw ValidationException::withMessages([
                'ids' => 'Sıralama, mevcut sayfaların tamamını ve yalnızca birer kez içermelidir.',
            ]);
        }

        $tenant = TenantContext::require();
        $tenantId = (int) $tenant->getKey();

        // Faz 10.4 §8: pages-unentitled tenants keep their rows but cannot
        // reorder them (destroy stays allowed for cleanup).
        $this->requirePagesEnabled($tenant);

        // The exact-set check reads the current set AFTER acquiring the
        // tenant lock, in the same transaction as the mutation: a
        // concurrent create/delete between check and write fails closed
        // instead of applying a stale partial set.
        DB::transaction(function () use ($ids, $tenantId): void {
            Tenant::query()->whereKey($tenantId)->lockForUpdate()->firstOrFail();

            /** @var array<int, int> $current */
            $current = Page::query()->orderBy('id')->pluck('id')->map(
                fn ($id): int => (int) $id
            )->all();

            $sortedIds = $ids;
            sort($sortedIds);
            $sortedCurrent = $current;
            sort($sortedCurrent);

            if ($sortedIds !== $sortedCurrent) {
                throw ValidationException::withMessages([
                    'ids' => 'Sıralama, mevcut sayfaların tamamını ve yalnızca birer kez içermelidir.',
                ]);
            }

            foreach ($ids as $position => $id) {
                Page::query()->whereKey($id)->update(['sort_order' => $position]);
            }
        });

        return redirect()->to('/yonetim/sayfalar', 303)->with('status', 'Sayfa sıralaması kaydedildi.');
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

    /**
     * Per-page entitlement slice (Faz 10.2): the pages quota numbers plus
     * the pages feature flag. Server-computed every request; the client
     * never derives them. Shape follows resources/js/types/subscription.ts.
     *
     * @return array{quotas: array{pages: array{used: int, limit: int|null, remaining: int|null, unlimited: bool, canCreate: bool}}, pagesEnabled: bool}
     */
    private function entitlementProps(Tenant $tenant): array
    {
        $quotas = app(QuotaService::class);

        return [
            'quotas' => [
                'pages' => [
                    'used' => $quotas->usage($tenant, ResourceKey::Pages),
                    'limit' => $quotas->limit($tenant, ResourceKey::Pages),
                    'remaining' => $quotas->remaining($tenant, ResourceKey::Pages),
                    'unlimited' => $quotas->unlimited($tenant, ResourceKey::Pages),
                    'canCreate' => $quotas->canCreate($tenant, ResourceKey::Pages),
                ],
            ],
            'pagesEnabled' => app(EntitlementService::class)->allows($tenant, FeatureKey::PagesEnabled),
        ];
    }
}
