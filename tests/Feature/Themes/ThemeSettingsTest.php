<?php

namespace Tests\Feature\Themes;

use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\Product;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Themes\ThemeRegistry;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\Support\ActivatesSubscriptions;
use Tests\TestCase;

/* Owner-appearance lane (TEST-ONLY, backend focus).
 * Contract: GET/PATCH /yonetim/gorunum (tenant.theme, tenant.theme.update)
 * + GET /yonetim/gorunum/onizleme (tenant.theme.preview), all behind
 * RequiresTenantOwner. GET renders Inertia 'themes/index' with
 * tenant{name,slug}, owner{name,email}, themes, fonts, colors, current,
 * preview_url and status. PATCH takes the FLAT {theme_key,primary_color,
 * font_key}, validates against strict allowlists (ten keys, four fonts,
 * sixteen colors), writes only theme_key+theme_settings on the current
 * tenant, answers 303 with a Turkish flash. Preview renders the real public
 * Blade entry with per-field fallback, persists nothing, and sends
 * no-store headers. */
class ThemeSettingsTest extends TestCase
{
    use ActivatesSubscriptions;
    use MakesTenantRequests {
        setUp as protected traitSetUp;
    }

    protected function setUp(): void
    {
        $this->traitSetUp();

        config(['business.media_disk' => 'local']);
        Storage::fake('local');
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeCategory(Tenant $tenant, array $overrides = []): Category
    {
        $tenant->makeCurrent();

        try {
            /** @var Category $category */
            $category = Category::query()->create(array_merge([
                'name' => 'Kategori',
                'sort_order' => 0,
                'is_visible' => true,
            ], $overrides));

            return $category;
        } finally {
            Tenant::forgetCurrent();
        }
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeProduct(Tenant $tenant, Category $category, array $overrides = []): Product
    {
        $tenant->makeCurrent();

        try {
            /** @var Product $product */
            $product = Product::query()->create(array_merge([
                'category_id' => $category->getKey(),
                'name' => 'Ürün',
                'description' => null,
                'price' => '10.00',
                'sort_order' => 0,
                'is_visible' => true,
                'is_available' => true,
            ], $overrides));

            return $product;
        } finally {
            Tenant::forgetCurrent();
        }
    }

    private function seedMenu(Tenant $tenant): void
    {
        $cat = $this->makeCategory($tenant, ['name' => 'Kahvaltı']);
        $this->makeProduct($tenant, $cat, ['name' => 'Menemen', 'price' => '1250.00']);
    }

    /**
     * @return array{categories: int, products: int}
     */
    private function menuCounts(Tenant $tenant): array
    {
        $tenant->makeCurrent();

        try {
            return [
                'categories' => Category::query()->count(),
                'products' => Product::query()->count(),
            ];
        } finally {
            Tenant::forgetCurrent();
        }
    }

    public function test_guest_and_foreign_owner_cannot_open_or_update_appearance(): void
    {
        $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');
        $login = 'http://acme.'.config('app.base_domain').'/yonetim/giris';

        foreach (['/yonetim/gorunum', '/yonetim/gorunum/onizleme'] as $path) {
            $this->get($this->tenantHost('acme', $path))->assertRedirect($login);
            $this->actingAs($madeB['owner'])->get($this->tenantHost('acme', $path))->assertRedirect($login);
        }

        $this->patch($this->tenantHost('acme', '/yonetim/gorunum'), [
            'theme_key' => 'cafe',
            'primary_color' => '#865A3C',
            'font_key' => 'theme',
        ])->assertRedirect($login);

        $this->actingAs($madeB['owner'])->patch($this->tenantHost('acme', '/yonetim/gorunum'), [
            'theme_key' => 'cafe',
            'primary_color' => '#865A3C',
            'font_key' => 'theme',
        ])->assertRedirect($login);

        $this->assertSame('minimal', $this->tenantBySlug('acme')->theme_key);
    }

    public function test_index_renders_contract_props(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');

        // NOTE: ->component('themes/index') file check is the designer's
        // lane (resources/js/Pages). Props are asserted here; the file
        // check runs once the designer ships the page.
        $this->actingAs($made['owner'])
            ->get($this->tenantHost('acme', '/yonetim/gorunum'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('tenant.slug', 'acme')
                ->where('owner.email', $made['owner']->email)
                ->has('themes', 10)
                ->where('themes.0.key', 'minimal')
                ->where('themes.0.variant', 'canvas')
                ->where('themes.0.default_display_font', 'manrope')
                ->where('themes.0.preview_image', '/theme-previews/canvas.webp')
                ->where('themes.1.key', 'cafe')
                ->where('themes.1.variant', 'espresso')
                ->where('themes.1.default_display_font', 'fraunces')
                ->where('themes.2.key', 'premium')
                ->where('themes.2.variant', 'noir')
                ->where('themes.2.default_display_font', 'playfair-display')
                ->where('themes.9.key', 'bistro')
                ->where('themes.9.variant', 'bistro')
                ->where('themes.9.default_display_font', 'bodoni-moda')
                ->has('fonts', 16)
                ->where('fonts.0.key', 'theme')
                ->where('fonts.0.family', null)
                ->where('fonts.4.key', 'manrope')
                ->where('fonts.4.family', 'Manrope')
                ->where('fonts.15.key', 'bodoni-moda')
                ->where('fonts.15.family', 'Bodoni Moda')
                ->has('colors', 16)
                ->where('current.theme_key', 'minimal')
                ->where('current.font_key', 'theme')
                ->where('preview_url', '/yonetim/gorunum/onizleme')
                ->where('status', null));
    }

    public function test_owner_saves_theme_with_303_and_turkish_flash(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $other = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');
        $this->seedMenu($made['tenant']);
        $before = $this->menuCounts($made['tenant']);

        $response = $this->actingAs($made['owner'])
            ->patch($this->tenantHost('acme', '/yonetim/gorunum'), [
                'theme_key' => 'bistro',
                'primary_color' => '#792D3F',
                'font_key' => 'theme',
            ]);

        $response->assertStatus(303);
        $response->assertRedirect('/yonetim/gorunum');
        $response->assertSessionHas('status', 'Görünüm kaydedildi.');

        $fresh = $this->tenantBySlug('acme');
        $this->assertSame('bistro', $fresh->theme_key);
        // jsonb normalizes key order — compare order-insensitively.
        $this->assertEquals(['primary_color' => '#792D3F', 'font_key' => 'theme'], $fresh->theme_settings);

        // Other tenant untouched; menu content preserved.
        $this->assertSame('minimal', $this->tenantBySlug('bcafe')->theme_key);
        $this->assertSame([], $other['tenant']->fresh()->theme_settings);
        $this->assertSame($before, $this->menuCounts($made['tenant']));
    }

    public function test_lowercase_color_is_accepted_and_stored_canonical(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');

        $this->actingAs($made['owner'])
            ->patch($this->tenantHost('acme', '/yonetim/gorunum'), [
                'theme_key' => 'premium',
                'primary_color' => '#c9a96e',
                'font_key' => 'theme',
            ])
            ->assertStatus(303);

        $fresh = $this->tenantBySlug('acme');
        $this->assertEquals(['primary_color' => '#C9A96E', 'font_key' => 'theme'], $fresh->theme_settings);
    }

    public function test_invalid_theme_font_and_color_are_rejected_atomically(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');

        foreach ([
            ['theme_key' => 'dark', 'primary_color' => '#865A3C', 'font_key' => 'theme'],
            // Variants are not keys: no alias keys exist.
            ['theme_key' => 'canvas', 'primary_color' => '#4E5948', 'font_key' => 'theme'],
            ['theme_key' => 'cafe', 'primary_color' => '#865A3C', 'font_key' => 'comic'],
            ['theme_key' => 'cafe', 'primary_color' => '#FF0000', 'font_key' => 'theme'],
            ['theme_key' => 'cafe', 'primary_color' => 'red', 'font_key' => 'theme'],
            ['theme_key' => 'cafe', 'primary_color' => '#FFF', 'font_key' => 'theme'],
        ] as $payload) {
            $this->actingAs($made['owner'])
                ->patch($this->tenantHost('acme', '/yonetim/gorunum'), $payload)
                ->assertSessionHasErrors();
        }

        $fresh = $this->tenantBySlug('acme');
        $this->assertSame('minimal', $fresh->theme_key);
        $this->assertSame([], $fresh->theme_settings);
    }

    public function test_forged_server_owned_fields_are_rejected(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $other = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');

        $response = $this->actingAs($made['owner'])
            ->patch($this->tenantHost('acme', '/yonetim/gorunum'), [
                'theme_key' => 'cafe',
                'primary_color' => '#865A3C',
                'font_key' => 'theme',
                'tenant_id' => $other['tenant']->getKey(),
                'slug' => 'stolen',
                'theme_settings' => ['primary_color' => '#BE123C', 'font_key' => 'serif', 'evil' => 1],
                'is_active' => false,
                'role' => 'platform_admin',
                'custom_css' => 'body{display:none}',
            ]);

        $response->assertSessionHasErrors(['tenant_id', 'slug', 'theme_settings', 'is_active', 'role', 'custom_css']);

        $fresh = $this->tenantBySlug('acme');
        $this->assertSame('minimal', $fresh->theme_key);
        $this->assertSame([], $fresh->theme_settings);
        $this->assertSame('acme', $fresh->slug);
        $this->assertTrue((bool) $fresh->is_active);
    }

    public function test_theme_change_preserves_profile_and_content(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $made['tenant']->update(['name' => 'Acme Kafe', 'description' => 'Sıcak servis']);
        $this->seedMenu($made['tenant']);

        $this->actingAs($made['owner'])
            ->patch($this->tenantHost('acme', '/yonetim/gorunum'), [
                'theme_key' => 'premium',
                'primary_color' => '#C9A96E',
                'font_key' => 'theme',
            ])
            ->assertStatus(303);

        $fresh = $this->tenantBySlug('acme');
        $this->assertSame('premium', $fresh->theme_key);
        $this->assertSame('Acme Kafe', $fresh->name);
        $this->assertSame('Sıcak servis', $fresh->description);
        $this->assertSame(['categories' => 1, 'products' => 1], $this->menuCounts($made['tenant']));
    }

    public function test_public_menu_carries_theme_payload_and_falls_back_safely(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $this->seedMenu($made['tenant']);

        $this->get($this->tenantHost('acme', '/'))
            ->assertOk()
            ->assertViewIs('public.menu')
            ->assertViewHas('theme', function (array $theme): bool {
                $this->assertSame('minimal', $theme['key'] ?? null);
                $this->assertSame('canvas', $theme['variant'] ?? null);
                $this->assertSame('themes.menu', $theme['view'] ?? null);
                $this->assertArrayHasKey('font_stack', $theme);
                $this->assertArrayHasKey('primary_color', $theme);
                $this->assertArrayHasKey('is_custom_color', $theme);
                $this->assertFalse((bool) ($theme['is_preview'] ?? true));

                return true;
            });

        // Corrupt stored values fall back to the safe default — still 200.
        $made['tenant']->update(['theme_key' => 'nope', 'theme_settings' => ['primary_color' => 'x', 'font_key' => 'y']]);

        $this->get($this->tenantHost('acme', '/'))
            ->assertOk()
            ->assertViewHas('theme', function (array $theme): bool {
                $this->assertSame('minimal', $theme['key'] ?? null);
                $this->assertSame('canvas', $theme['variant'] ?? null);
                $this->assertSame('themes.menu', $theme['view'] ?? null);

                return true;
            });
    }

    public function test_preview_overrides_without_persisting_and_sends_safe_headers(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $this->seedMenu($made['tenant']);

        // The View itself is the response content, so the shared renderer
        // entry (same view + normalized reader as the public menu) is
        // asserted directly. Override correctness per field is covered at
        // unit level (ThemeRegistryTest::forPreview); the Blade surfacing
        // of $theme is the designer's lane.
        $response = $this->actingAs($made['owner'])
            ->get($this->tenantHost('acme', '/yonetim/gorunum/onizleme?theme_key=cafe&primary_color=%23BE123C&font_key=serif'));

        $response->assertOk();
        $response->assertViewIs('public.menu');
        $response->assertViewHas('theme', function (array $theme): bool {
            $this->assertSame('cafe', $theme['key'] ?? null);
            $this->assertSame('espresso', $theme['variant'] ?? null);
            $this->assertSame('#BE123C', $theme['primary_color'] ?? null);
            $this->assertSame('serif', $theme['font_key'] ?? null);
            $this->assertSame('themes.menu', $theme['view'] ?? null);
            $this->assertTrue((bool) ($theme['is_custom_color'] ?? false), 'Legacy override must flag custom.');
            $this->assertTrue((bool) ($theme['is_preview'] ?? false));

            return true;
        });
        $response->assertViewHas('menu', function (array $menu): bool {
            /** @var array<int, array<string, mixed>> $categories */
            $categories = $menu['categories'] ?? [];
            $this->assertCount(1, $categories);
            $this->assertSame('Kahvaltı', $categories[0]['name'] ?? null);

            return true;
        });
        // Symfony normalizes directive order — assert both are present.
        $cacheControl = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString('private', $cacheControl);
        $response->assertHeader('X-Robots-Tag', 'noindex');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertSessionHasNoErrors();

        $html = (string) $response->getContent();
        $this->assertStringContainsString('Menemen', $html);
        $this->assertStringContainsString('1.250,00 ₺', $html);

        // Read-only: nothing persisted, public menu unchanged.
        $fresh = $this->tenantBySlug('acme');
        $this->assertSame('minimal', $fresh->theme_key);
        $this->assertSame([], $fresh->theme_settings);

        $this->get($this->tenantHost('acme', '/'))
            ->assertOk()
            ->assertViewHas('theme', fn (array $theme): bool => ($theme['key'] ?? null) === 'minimal');
    }

    public function test_preview_with_bad_query_falls_back_per_field_without_errors(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $this->seedMenu($made['tenant']);

        $response = $this->actingAs($made['owner'])
            ->get($this->tenantHost('acme', '/yonetim/gorunum/onizleme?theme_key=evil&primary_color=%3Cscript%3E&font_key%5B%5D=sans'));

        $response->assertOk();
        $response->assertViewIs('public.menu');
        $response->assertSessionHasNoErrors();
        $response->assertViewHas('theme', function (array $theme): bool {
            // Hostile query falls back per field to the saved values.
            $this->assertSame('minimal', $theme['key'] ?? null);
            $this->assertTrue((bool) ($theme['is_preview'] ?? false));

            return true;
        });
        $cacheControl = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('no-store', $cacheControl);

        $html = (string) $response->getContent();
        $this->assertStringContainsString('Menemen', $html);
        $this->assertStringNotContainsString('<script>', $html);
    }

    public function test_each_font_saves_persists_across_reload_and_renders_public_data_font(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $this->seedMenu($made['tenant']);

        foreach (ThemeRegistry::fontKeys() as $fontKey) {
            $this->actingAs($made['owner'])
                ->patch($this->tenantHost('acme', '/yonetim/gorunum'), [
                    'theme_key' => 'minimal',
                    'primary_color' => '#1F2937',
                    'font_key' => $fontKey,
                ])
                ->assertStatus(303)
                ->assertSessionHasNoErrors();

            // Persists exactly as stored.
            $fresh = $this->tenantBySlug('acme');
            $this->assertSame($fontKey, $fresh->theme_settings['font_key'] ?? null, "Font {$fontKey} must persist.");

            // Survives a panel reload with the same resolved triple.
            $index = $this->actingAs($made['owner'])->get($this->tenantHost('acme', '/yonetim/gorunum'))->assertOk();
            /** @var mixed $page */
            $page = $index->viewData('page');
            $this->assertIsArray($page);
            /** @var array<string, mixed> $props */
            $props = $page['props'];
            $this->assertSame($fontKey, $props['current']['font_key'] ?? null, "Font {$fontKey} must survive reload.");

            // Renders on the public menu body with the trusted CSS parity.
            $public = $this->get($this->tenantHost('acme', '/'))->assertOk();
            $public->assertViewHas('theme', function (array $theme) use ($fontKey): bool {
                $this->assertSame($fontKey, $theme['font_key'] ?? null);
                $this->assertSame(ThemeRegistry::fontCssFor($fontKey), $theme['font_css']);
                $this->assertSame(ThemeRegistry::fontStackFor($fontKey), $theme['font_stack'] ?? null);

                return true;
            });
            $this->assertStringContainsString(
                'data-font="'.$fontKey.'"',
                (string) $public->getContent(),
                "Public menu must mark body[data-font] for {$fontKey}."
            );
        }

        // 'theme' keeps the designed combo: no CSS file, generic system stack.
        $this->actingAs($made['owner'])
            ->patch($this->tenantHost('acme', '/yonetim/gorunum'), [
                'theme_key' => 'minimal',
                'primary_color' => '#1F2937',
                'font_key' => 'theme',
            ])
            ->assertStatus(303)
            ->assertSessionHasNoErrors();

        $final = $this->get($this->tenantHost('acme', '/'))->assertOk();
        $final->assertViewHas('theme', function (array $theme): bool {
            $this->assertSame('theme', $theme['font_key'] ?? null);
            $this->assertNull($theme['font_css']);

            return true;
        });
    }

    public function test_invalid_family_font_is_rejected_without_mutation(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');

        $this->actingAs($made['owner'])
            ->patch($this->tenantHost('acme', '/yonetim/gorunum'), [
                'theme_key' => 'minimal',
                'primary_color' => '#1F2937',
                'font_key' => 'comic-sans',
            ])
            ->assertSessionHasErrors(['font_key']);

        $fresh = $this->tenantBySlug('acme');
        $this->assertSame('minimal', $fresh->theme_key);
        $this->assertSame([], $fresh->theme_settings);
    }

    private function tenantBySlug(string $slug): Tenant
    {
        /** @var Tenant $tenant */
        $tenant = Tenant::query()->where('slug', $slug)->firstOrFail();

        return $tenant;
    }
}
