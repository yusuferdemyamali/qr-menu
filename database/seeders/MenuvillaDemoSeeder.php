<?php

namespace Database\Seeders;

use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\Product;
use App\Modules\Pages\Models\Page;
use App\Modules\Pages\Models\PageBlock;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use App\Shared\Media\TenantMediaPath;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Opt-in demo dataset for Menuvilla (Phase 02.8).
 *
 * OFF by default: never called from DatabaseSeeder (which stays a no-op),
 * never auto-runs anywhere. Run explicitly with:
 *
 *   php artisan menuvilla:demo
 *
 * Guarantees:
 * - Idempotent: safe to re-run. All rows are keyed on natural keys
 *   (tenant slug, category name, product name, page slug, block order) via
 *   firstOrCreate + deterministic updates. Re-runs never duplicate.
 * - Scoped: only the single demo slug below is ever touched. Real tenants
 *   (any other slug) are never read, updated or deleted.
 * - No users, no passwords: the demo ships with NO owner or admin account.
 *   Create a platform admin only via `php artisan platform:admin:create`.
 * - No external assets: product images are locally generated GD
 *   placeholders (freely-licensed by construction — no hotlinking).
 * - i18n (Phase 01): the schema has single-locale content columns, so demo
 *   copy carries both locales inline ("Türkçe / English") instead of
 *   inventing a translation layer. Interface chrome stays in lang files.
 */
class MenuvillaDemoSeeder extends Seeder
{
    public const string DEMO_SLUG = 'demo-bistro';

    /**
     * @return array<int, array{name: string, sort_order: int}>
     */
    public static function categories(): array
    {
        return [
            ['name' => 'Başlangıçlar / Starters', 'sort_order' => 10],
            ['name' => 'Ana Yemekler / Mains', 'sort_order' => 20],
            ['name' => 'Tatlılar ve İçecekler / Desserts & Drinks', 'sort_order' => 30],
        ];
    }

    /**
     * Keyed by category name.
     *
     * @return array<string, list<array{name: string, description: string, price: string, sort_order: int}>>
     */
    public static function products(): array
    {
        return [
            'Başlangıçlar / Starters' => [
                [
                    'name' => 'Mercimek Çorbası / Red Lentil Soup',
                    'description' => 'Geleneksel kırmızı mercimek çorbası, limon ve tereyağı ile. / Traditional red lentil soup finished with lemon and butter.',
                    'price' => '120.00',
                    'sort_order' => 10,
                ],
                [
                    'name' => 'Acılı Ezme / Spicy Tomato Dip',
                    'description' => 'İnce doğranmış domates, biber ve ceviz; sıcak pide ile. / Finely chopped tomato, pepper and walnut; served with warm pide.',
                    'price' => '150.00',
                    'sort_order' => 20,
                ],
            ],
            'Ana Yemekler / Mains' => [
                [
                    'name' => 'Izgara Köfte / Grilled Köfte',
                    'description' => 'Odun ateşinde ızgara köfte, bulgur pilavı ve salata ile. / Charcoal-grilled köfte with bulgur pilaf and salad.',
                    'price' => '320.00',
                    'sort_order' => 10,
                ],
                [
                    'name' => 'Tavuk Şiş / Chicken Shish',
                    'description' => 'Marine edilmiş tavuk şiş, közlenmiş sebze ile. / Marinated chicken shish with fire-roasted vegetables.',
                    'price' => '290.00',
                    'sort_order' => 20,
                ],
            ],
            'Tatlılar ve İçecekler / Desserts & Drinks' => [
                [
                    'name' => 'Fırın Sütlaç / Baked Rice Pudding',
                    'description' => 'Fırında kızarmış sütlaç, tarçın ile. / Oven-browned rice pudding with cinnamon.',
                    'price' => '140.00',
                    'sort_order' => 10,
                ],
                [
                    'name' => 'Türk Kahvesi / Turkish Coffee',
                    'description' => 'Bakır cezvede pişmiş geleneksel Türk kahvesi. / Traditional Turkish coffee brewed in a copper cezve.',
                    'price' => '90.00',
                    'sort_order' => 20,
                ],
            ],
        ];
    }

    /**
     * @return list<array{title: string, slug: string, sort_order: int, blocks: list<array{type: string, data: array<string, mixed>}>}>
     */
    public static function pages(): array
    {
        return [
            [
                'title' => 'Hakkımızda / About Us',
                'slug' => 'hakkimizda',
                'sort_order' => 10,
                'blocks' => [
                    [
                        'type' => 'heading',
                        'data' => ['text' => 'Hakkımızda / About Us', 'level' => 2],
                    ],
                    [
                        'type' => 'text',
                        'data' => ['text' => 'Demo Bistro, 2015\'ten beri mahalle mutfağını modern sunumla buluşturuyor. / Demo Bistro has paired neighbourhood cooking with modern presentation since 2015.'],
                    ],
                ],
            ],
            [
                'title' => 'İletişim / Contact',
                'slug' => 'iletisim',
                'sort_order' => 20,
                'blocks' => [
                    [
                        'type' => 'heading',
                        'data' => ['text' => 'İletişim / Contact', 'level' => 2],
                    ],
                    [
                        'type' => 'text',
                        'data' => ['text' => 'Örnek Cad. No: 1, Kadıköy — İstanbul. Her gün 11.00–23.00. / 1 Örnek Street, Kadıköy — Istanbul. Open daily 11:00–23:00.'],
                    ],
                ],
            ],
        ];
    }

    public function run(): void
    {
        DB::transaction(function (): void {
            $tenant = Tenant::query()->firstOrCreate(
                ['slug' => self::DEMO_SLUG],
                [
                    'name' => 'Demo Bistro',
                    'description' => 'Örnek restoran — menü, sayfa ve tema özelliklerini dener. / Sample restaurant for trying menu, page and theme features.',
                    // Valid code-owned theme key (ThemeRegistry); never user input.
                    'theme_key' => 'cafe',
                    'theme_settings' => [],
                    'is_active' => true,
                ]
            );

            // Keep deterministic display fields fresh on re-run without
            // touching the immutable slug or any other tenant.
            $tenant->fill([
                'name' => 'Demo Bistro',
                'description' => 'Örnek restoran — menü, sayfa ve tema özelliklerini dener. / Sample restaurant for trying menu, page and theme features.',
                'theme_key' => 'cafe',
                'is_active' => true,
            ]);
            if ($tenant->isDirty()) {
                $tenant->save();
            }

            // Server-side tenant context: BelongsToTenant assigns tenant_id
            // from here and rejects any other tenant, so all writes below
            // are provably scoped to the demo tenant.
            $tenant->makeCurrent();

            try {
                $tenantId = (int) $tenant->getKey();

                $categoryIds = [];
                foreach (self::categories() as $spec) {
                    $category = Category::query()->firstOrCreate(
                        ['tenant_id' => $tenantId, 'name' => $spec['name']],
                        ['sort_order' => $spec['sort_order'], 'is_visible' => true]
                    );
                    $category->fill(['sort_order' => $spec['sort_order'], 'is_visible' => true]);
                    if ($category->isDirty()) {
                        $category->save();
                    }
                    $categoryIds[$spec['name']] = (int) $category->getKey();
                }

                foreach (self::products() as $categoryName => $specs) {
                    foreach ($specs as $spec) {
                        $product = Product::query()->firstOrCreate(
                            [
                                'tenant_id' => $tenantId,
                                'category_id' => $categoryIds[$categoryName],
                                'name' => $spec['name'],
                            ],
                            [
                                'description' => $spec['description'],
                                'price' => $spec['price'],
                                'sort_order' => $spec['sort_order'],
                                'is_visible' => true,
                                'is_available' => true,
                            ]
                        );
                        $product->fill([
                            'category_id' => $categoryIds[$categoryName],
                            'description' => $spec['description'],
                            'price' => $spec['price'],
                            'sort_order' => $spec['sort_order'],
                            'is_visible' => true,
                            'is_available' => true,
                        ]);
                        if ($product->isDirty()) {
                            $product->save();
                        }

                        $this->ensureProductImage($tenantId, $product);
                    }
                }

                foreach (self::pages() as $spec) {
                    $page = Page::query()->firstOrCreate(
                        ['tenant_id' => $tenantId, 'slug' => $spec['slug']],
                        [
                            'title' => $spec['title'],
                            'is_published' => true,
                            'show_in_navigation' => true,
                            'sort_order' => $spec['sort_order'],
                        ]
                    );
                    $page->fill([
                        'title' => $spec['title'],
                        'is_published' => true,
                        'show_in_navigation' => true,
                        'sort_order' => $spec['sort_order'],
                    ]);
                    if ($page->isDirty()) {
                        $page->save();
                    }

                    $pageId = (int) $page->getKey();
                    foreach (array_values($spec['blocks']) as $index => $block) {
                        $existing = PageBlock::query()
                            ->where('tenant_id', $tenantId)
                            ->where('page_id', $pageId)
                            ->where('sort_order', ($index + 1) * 10)
                            ->first();

                        if ($existing !== null) {
                            $existing->fill(['type' => $block['type'], 'data' => $block['data']]);
                            if ($existing->isDirty()) {
                                $existing->save();
                            }

                            continue;
                        }

                        $row = new PageBlock([
                            'page_id' => $pageId,
                            'type' => $block['type'],
                            'data' => $block['data'],
                            'sort_order' => ($index + 1) * 10,
                        ]);
                        $row->tenant_id = $tenantId;
                        $row->save();
                    }

                    // Drop stale demo blocks beyond the spec so re-runs converge.
                    $expectedOrders = [];
                    foreach (array_keys($spec['blocks']) as $index) {
                        $expectedOrders[] = ($index + 1) * 10;
                    }
                    PageBlock::query()
                        ->where('tenant_id', $tenantId)
                        ->where('page_id', $pageId)
                        ->whereNotIn('sort_order', $expectedOrders)
                        ->delete();
                }
            } finally {
                TenantContext::forget();
            }
        });
    }

    /**
     * Attach a locally generated PNG placeholder when the product has no
     * usable image. Never overwrites a working owner upload, never fetches
     * remote bytes: the file is painted with GD (or skipped when GD is
     * unavailable) under the server-owned products/ path contract.
     */
    private function ensureProductImage(int $tenantId, Product $product): void
    {
        $current = (string) ($product->getAttribute('image_path') ?? '');

        if ($current !== ''
            && TenantMediaPath::isProductOwnedBy($current, $tenantId)
            && Storage::disk((string) config('business.media_disk', 'local'))->exists($current)
        ) {
            return;
        }

        $path = 'tenants/'.$tenantId.'/products/'.Str::uuid()->toString().'.png';

        if (! TenantMediaPath::isProductOwnedBy($path, $tenantId)) {
            return;
        }

        $bytes = self::placeholderPng((string) $product->getAttribute('name'));

        if ($bytes === null) {
            return;
        }

        try {
            Storage::disk((string) config('business.media_disk', 'local'))->put($path, $bytes);
        } catch (\Throwable) {
            return;
        }

        $product->setAttribute('image_path', $path);
        $product->save();
    }

    /**
     * Paint a small solid-color PNG with the product initial. Returns null
     * when GD is unavailable so seeding still succeeds without images.
     */
    private static function placeholderPng(string $label): ?string
    {
        if (! function_exists('imagecreatetruecolor')) {
            return null;
        }

        $image = @imagecreatetruecolor(800, 600);

        if ($image === false) {
            return null;
        }

        try {
            $palette = [
                [134, 90, 60], [78, 89, 72], [164, 73, 51],
                [64, 107, 72], [35, 107, 133], [148, 68, 95],
            ];
            $pick = $palette[abs(crc32($label)) % count($palette)];
            $bg = imagecolorallocate($image, $pick[0], $pick[1], $pick[2]);
            $fg = imagecolorallocate($image, 255, 255, 255);

            if ($bg === false || $fg === false) {
                return null;
            }

            imagefilledrectangle($image, 0, 0, 800, 600, $bg);

            $initial = mb_strtoupper(mb_substr(trim($label), 0, 1) ?: 'M');
            imagestring($image, 5, 380, 280, $initial, $fg);

            ob_start();
            $ok = imagepng($image);
            $bytes = ob_get_clean();

            if (! $ok || ! is_string($bytes) || $bytes === '') {
                return null;
            }

            return $bytes;
        } finally {
            imagedestroy($image);
        }
    }
}
