<?php

namespace Tests\Feature\Themes;

use App\Modules\Pages\Models\Page;
use App\Modules\Subscriptions\Actions\ActivateSubscription;
use App\Modules\Subscriptions\Actions\ProcessSubscriptionExpiration;
use App\Modules\Subscriptions\Enums\FeatureKey;
use App\Modules\Subscriptions\Services\EntitlementService;
use App\Modules\Subscriptions\Services\SubscriptionService;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Themes\ThemeRegistry;
use App\Modules\Themes\ThemeSettings;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;

/* Theme entitlement lane (Faz 10.2, TEST-ONLY).
 *
 * Contract: the owner's save compares nothing but EntitlementService —
 * no plan names, no client flags. Standard tenants persist only
 * minimal/cafe/premium (locked themes 403 FEATURE_NOT_AVAILABLE, Turkish
 * "Bu tema Plus paketten itibaren kullanılabilir."); plus/premium
 * persist all ten. Custom family fonts strip to the theme default for
 * standard (normal 303, nothing custom recorded); plus keeps them.
 * primary_color is BASIC on every package; advanced color fields do not
 * exist yet (undeveloped-commercial, documented in ThemeSettings), so
 * unknown color-ish fields are silently stripped like any unknown field.
 * Standard forcing hide_branding=true is stripped (mark forced-on);
 * plus hides it. A stored but ungranted theme never renders public
 * (fallback minimal, stored setting kept); locked themes preview
 * read-only (200, never persisted). CustomThemeBuilder ships no UI —
 * only the allows() matrix is asserted (premium true, else false).
 */
class ThemeEntitlementTest extends TestCase
{
    use MakesTenantRequests {
        setUp as protected traitSetUp;
    }

    protected function setUp(): void
    {
        $this->traitSetUp();

        config(['subscription.activation_mode' => 'simulated']);
    }

    private function activate(Tenant $tenant, string $planSlug): Tenant
    {
        app(ActivateSubscription::class)->handle($tenant->fresh(), $planSlug);

        return $tenant->fresh();
    }

    private function appearanceUrl(string $slug): string
    {
        return $this->tenantHost($slug, '/yonetim/gorunum');
    }

    private function entitlements(): EntitlementService
    {
        return app(EntitlementService::class);
    }

    private function tenantBySlug(string $slug): Tenant
    {
        /** @var Tenant $tenant */
        $tenant = Tenant::query()->where('slug', $slug)->firstOrFail();

        return $tenant;
    }

    /**
     * @return array<string, mixed>
     */
    private function showProps(string $slug, mixed $owner): array
    {
        $response = $this->actingAs($owner)->get($this->appearanceUrl($slug))->assertOk();

        /** @var mixed $page */
        $page = $response->viewData('page');
        $this->assertIsArray($page);
        /** @var array<string, mixed> $props */
        $props = $page['props'];
        $this->assertIsArray($props['entitlements'] ?? null);

        /** @var array<string, mixed> $entitlements */
        $entitlements = $props['entitlements'];

        return $entitlements;
    }

    public function test_standard_saves_only_the_legacy_trio(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made['tenant'], 'standard-monthly');

        foreach (['minimal', 'cafe', 'premium'] as $themeKey) {
            $this->actingAs($made['owner'])
                ->patch($this->appearanceUrl('acme'), [
                    'theme_key' => $themeKey,
                    'primary_color' => ThemeRegistry::defaultPrimaryColor($themeKey),
                    'font_key' => 'theme',
                ])
                ->assertStatus(303)
                ->assertSessionHasNoErrors();

            $this->assertSame($themeKey, $this->tenantBySlug('acme')->theme_key);
        }
    }

    public function test_standard_locked_theme_is_403_with_turkish_message(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made['tenant'], 'standard-monthly');

        foreach (['riviera', 'street', 'bistro'] as $locked) {
            // JSON callers get the literal 403 FEATURE_NOT_AVAILABLE.
            $this->actingAs($made['owner'])
                ->patchJson($this->appearanceUrl('acme'), [
                    'theme_key' => $locked,
                    'primary_color' => ThemeRegistry::defaultPrimaryColor($locked),
                    'font_key' => 'theme',
                ])
                ->assertStatus(403)
                ->assertJsonPath('code', 'FEATURE_NOT_AVAILABLE')
                ->assertJsonPath('errors.allowed_themes.0', 'Bu tema Plus paketten itibaren kullanılabilir.');

            // Inertia form posts bounce back with errors, same gate.
            $this->actingAs($made['owner'])
                ->patch($this->appearanceUrl('acme'), [
                    'theme_key' => $locked,
                    'primary_color' => ThemeRegistry::defaultPrimaryColor($locked),
                    'font_key' => 'theme',
                ])
                ->assertSessionHasErrors('allowed_themes');

            $this->assertSame('minimal', $this->tenantBySlug('acme')->theme_key);
            $this->assertSame([], $this->tenantBySlug('acme')->theme_settings);
        }
    }

    public function test_direct_payload_manipulation_cannot_unlock_theme(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made['tenant'], 'standard-monthly');

        // Nested server-owned block: rejected as unchangeable (existing
        // 422 semantics take precedence, before any entitlement check).
        $this->actingAs($made['owner'])
            ->patchJson($this->appearanceUrl('acme'), [
                'theme_key' => 'cafe',
                'primary_color' => '#865A3C',
                'font_key' => 'theme',
                'theme_settings' => ['primary_color' => '#BE123C'],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('theme_settings');

        // Hand-built flat payload (locked theme + custom font + forced
        // branding opt-out): the theme gate fires and nothing persists.
        $this->actingAs($made['owner'])
            ->patchJson($this->appearanceUrl('acme'), [
                'theme_key' => 'riviera',
                'primary_color' => '#A44933',
                'font_key' => 'manrope',
                'hide_branding' => true,
            ])
            ->assertStatus(403)
            ->assertJsonPath('code', 'FEATURE_NOT_AVAILABLE');

        $fresh = $this->tenantBySlug('acme');
        $this->assertSame('minimal', $fresh->theme_key);
        $this->assertSame([], $fresh->theme_settings);
    }

    public function test_plus_and_premium_unlock_all_ten_themes(): void
    {
        $plus = $this->makeBusiness('acme');
        $premium = $this->makeBusiness('bcafe');
        $this->activate($plus['tenant'], 'plus-monthly');
        $this->activate($premium['tenant'], 'premium-yearly');

        $this->assertCount(10, $this->entitlements()->allowedThemes($plus['tenant']->fresh()));
        $this->assertCount(10, $this->entitlements()->allowedThemes($premium['tenant']->fresh()));

        $this->actingAs($plus['owner'])
            ->patch($this->appearanceUrl('acme'), [
                'theme_key' => 'riviera',
                'primary_color' => '#A44933',
                'font_key' => 'theme',
            ])
            ->assertStatus(303)
            ->assertSessionHasNoErrors();

        $this->actingAs($premium['owner'])
            ->patch($this->appearanceUrl('bcafe'), [
                'theme_key' => 'azure',
                'primary_color' => '#236B85',
                'font_key' => 'theme',
            ])
            ->assertStatus(303)
            ->assertSessionHasNoErrors();

        $this->assertSame('riviera', $this->tenantBySlug('acme')->theme_key);
        $this->assertSame('azure', $this->tenantBySlug('bcafe')->theme_key);

        // Public render follows the granted theme (representative variants).
        $this->get($this->tenantHost('acme', '/'))->assertOk()
            ->assertViewHas('theme', fn (array $theme): bool => ($theme['key'] ?? null) === 'riviera');
        $this->get($this->tenantHost('bcafe', '/'))->assertOk()
            ->assertViewHas('theme', fn (array $theme): bool => ($theme['key'] ?? null) === 'azure');
    }

    public function test_standard_custom_font_strips_to_default_plus_keeps_it(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made['tenant'], 'standard-monthly');

        // Family font (code-owned CSS) strips to the theme default: normal
        // 303, nothing custom recorded, never 500.
        $this->actingAs($made['owner'])
            ->patch($this->appearanceUrl('acme'), [
                'theme_key' => 'cafe',
                'primary_color' => '#865A3C',
                'font_key' => 'manrope',
            ])
            ->assertStatus(303)
            ->assertSessionHasNoErrors();

        $fresh = $this->tenantBySlug('acme');
        $this->assertSame('theme', $fresh->theme_settings['font_key'] ?? null);

        $this->get($this->tenantHost('acme', '/'))->assertOk()
            ->assertViewHas('theme', fn (array $theme): bool => ($theme['font_key'] ?? null) === 'theme');
        $this->assertStringContainsString(
            'data-font="theme"',
            (string) $this->get($this->tenantHost('acme', '/'))->getContent()
        );

        // Generic system fonts stay settable on standard.
        $this->actingAs($made['owner'])
            ->patch($this->appearanceUrl('acme'), [
                'theme_key' => 'cafe',
                'primary_color' => '#865A3C',
                'font_key' => 'serif',
            ])
            ->assertStatus(303)
            ->assertSessionHasNoErrors();

        $this->assertSame('serif', $this->tenantBySlug('acme')->theme_settings['font_key'] ?? null);

        // Plus keeps the family font exactly as sent.
        $plus = $this->makeBusiness('bcafe');
        $this->activate($plus['tenant'], 'plus-monthly');

        $this->actingAs($plus['owner'])
            ->patch($this->appearanceUrl('bcafe'), [
                'theme_key' => 'riviera',
                'primary_color' => '#A44933',
                'font_key' => 'manrope',
            ])
            ->assertStatus(303)
            ->assertSessionHasNoErrors();

        $this->assertSame('manrope', $this->tenantBySlug('bcafe')->theme_settings['font_key'] ?? null);
        $this->get($this->tenantHost('bcafe', '/'))->assertOk()
            ->assertViewHas('theme', fn (array $theme): bool => ($theme['font_key'] ?? null) === 'manrope');
    }

    public function test_advanced_colors_are_undeveloped_and_unknown_fields_stripped(): void
    {
        // Central split: primary_color is BASIC; no advanced color fields
        // exist yet (undeveloped-commercial, documented in ThemeSettings).
        $this->assertSame(['primary_color'], ThemeSettings::basicColorKeys());
        $this->assertSame([], ThemeSettings::advancedColorKeys());

        $made = $this->makeBusiness('acme');
        $this->activate($made['tenant'], 'standard-monthly');

        // Standard freely sets any allowlisted primary_color (BASIC).
        $this->actingAs($made['owner'])
            ->patch($this->appearanceUrl('acme'), [
                'theme_key' => 'minimal',
                'primary_color' => '#BE123C',
                'font_key' => 'theme',
                // Unknown color-ish field: silent-strip, never persisted
                // (same as every other unknown field).
                'accent_color' => '#BE123C',
            ])
            ->assertStatus(303)
            ->assertSessionHasNoErrors();

        $this->assertEquals(
            ['primary_color' => '#BE123C', 'font_key' => 'theme'],
            $this->tenantBySlug('acme')->theme_settings
        );
    }

    public function test_standard_branding_forced_on_plus_hides(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made['tenant'], 'standard-monthly');

        // Standard forcing hide_branding=true: stripped, mark forced-on.
        $this->actingAs($made['owner'])
            ->patch($this->appearanceUrl('acme'), [
                'theme_key' => 'minimal',
                'primary_color' => '#4E5948',
                'font_key' => 'theme',
                'hide_branding' => true,
            ])
            ->assertStatus(303)
            ->assertSessionHasNoErrors();

        $this->assertArrayNotHasKey('hide_branding', $this->tenantBySlug('acme')->theme_settings);
        $this->assertStringContainsString(
            'menuvilla ile oluşturuldu',
            (string) $this->get($this->tenantHost('acme', '/'))->assertOk()->getContent()
        );

        // Plus opts out: mark hidden on the public menu.
        $plus = $this->makeBusiness('bcafe');
        $this->activate($plus['tenant'], 'plus-monthly');

        $this->actingAs($plus['owner'])
            ->patch($this->appearanceUrl('bcafe'), [
                'theme_key' => 'riviera',
                'primary_color' => '#A44933',
                'font_key' => 'theme',
                'hide_branding' => true,
            ])
            ->assertStatus(303)
            ->assertSessionHasNoErrors();

        $this->assertTrue(($this->tenantBySlug('bcafe')->theme_settings['hide_branding'] ?? false));
        $this->assertStringNotContainsString(
            'menuvilla ile oluşturuldu',
            (string) $this->get($this->tenantHost('bcafe', '/'))->assertOk()->getContent()
        );

        // CMS page shares the same shell: hidden there too.
        $this->seedPublishedPage($plus['tenant'], $plus['owner']);
        $this->assertStringNotContainsString(
            'menuvilla ile oluşturuldu',
            (string) $this->get($this->tenantHost('bcafe', '/hakkimizda'))->assertOk()->getContent()
        );

        // And the standard tenant's page is not publicly served at all
        // (Pages lane gate: PagesEnabled=false answers 404 like a draft,
        // rows kept). Branding forced-on for standard is already proven by
        // the public menu above; no theme render exists to mark here.
        $this->seedPublishedPageRow($made['tenant']);
        $this->get($this->tenantHost('acme', '/hakkimizda'))->assertNotFound();
    }

    public function test_show_exposes_entitlement_slice(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made['tenant'], 'standard-monthly');
        $plus = $this->makeBusiness('bcafe');
        $this->activate($plus['tenant'], 'plus-monthly');

        $standardSlice = $this->showProps('acme', $made['owner']);
        $this->assertSame(['minimal', 'cafe', 'premium'], $standardSlice['allowedThemes']);
        $this->assertFalse($standardSlice['customFonts']);
        $this->assertFalse($standardSlice['advancedColors']);
        $this->assertFalse($standardSlice['removeBranding']);
        $this->assertFalse($standardSlice['customThemeBuilder']);
        $this->assertTrue($standardSlice['currentBranding']);

        $plusSlice = $this->showProps('bcafe', $plus['owner']);
        $this->assertCount(10, $plusSlice['allowedThemes']);
        $this->assertTrue($plusSlice['customFonts']);
        $this->assertTrue($plusSlice['advancedColors']);
        $this->assertTrue($plusSlice['removeBranding']);
        $this->assertFalse($plusSlice['customThemeBuilder']);
        $this->assertTrue($plusSlice['currentBranding']);
    }

    public function test_ungranted_stored_theme_never_renders_public(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made['tenant'], 'standard-monthly');

        // Stored out-of-package value (e.g. downgraded tenant): public
        // renders the safe default, the stored setting is NOT deleted.
        $made['tenant']->update([
            'theme_key' => 'riviera',
            'theme_settings' => ['primary_color' => '#A44933', 'font_key' => 'theme'],
        ]);

        $this->get($this->tenantHost('acme', '/'))->assertOk()
            ->assertViewHas('theme', function (array $theme): bool {
                $this->assertSame('minimal', $theme['key'] ?? null);
                $this->assertSame('canvas', $theme['variant'] ?? null);
                $this->assertSame('themes.menu', $theme['view'] ?? null);

                return true;
            });

        $this->assertSame('riviera', $this->tenantBySlug('acme')->theme_key);
    }

    public function test_preview_of_locked_theme_is_readonly_demo(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activate($made['tenant'], 'standard-monthly');

        $response = $this->actingAs($made['owner'])
            ->get($this->tenantHost('acme', '/yonetim/gorunum/onizleme?theme_key=riviera&primary_color=%23A44933&font_key=theme'));

        $response->assertOk()
            ->assertViewIs('public.menu')
            ->assertViewHas('theme', function (array $theme): bool {
                $this->assertSame('riviera', $theme['key'] ?? null);
                $this->assertTrue((bool) ($theme['is_preview'] ?? false));

                return true;
            });

        // Read-only: nothing persisted, public menu unchanged.
        $fresh = $this->tenantBySlug('acme');
        $this->assertSame('minimal', $fresh->theme_key);
        $this->assertSame([], $fresh->theme_settings);

        $this->get($this->tenantHost('acme', '/'))->assertOk()
            ->assertViewHas('theme', fn (array $theme): bool => ($theme['key'] ?? null) === 'minimal');
    }

    public function test_custom_theme_builder_flag_matrix(): void
    {
        // No builder UI exists (verified): only the allows() matrix.
        $standard = $this->makeBusiness('acme');
        $plus = $this->makeBusiness('bcafe');
        $premium = $this->makeBusiness('cdef');
        $this->activate($standard['tenant'], 'standard-monthly');
        $this->activate($plus['tenant'], 'plus-monthly');
        $this->activate($premium['tenant'], 'premium-yearly');

        $this->assertFalse($this->entitlements()->allows($standard['tenant']->fresh(), FeatureKey::CustomThemeBuilder));
        $this->assertFalse($this->entitlements()->allows($plus['tenant']->fresh(), FeatureKey::CustomThemeBuilder));
        $this->assertTrue($this->entitlements()->allows($premium['tenant']->fresh(), FeatureKey::CustomThemeBuilder));
    }

    public function test_cross_tenant_theme_and_branding_isolation(): void
    {
        $madeA = $this->makeBusiness('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activate($madeA['tenant'], 'standard-monthly');
        $this->activate($madeB['tenant'], 'plus-monthly');

        // A (standard) is gated; B (plus) saves the same locked theme.
        $this->actingAs($madeA['owner'])
            ->patchJson($this->appearanceUrl('acme'), [
                'theme_key' => 'sakura',
                'primary_color' => '#A62C36',
                'font_key' => 'theme',
            ])
            ->assertStatus(403);

        $this->actingAs($madeB['owner'])
            ->patch($this->appearanceUrl('bcafe'), [
                'theme_key' => 'sakura',
                'primary_color' => '#A62C36',
                'font_key' => 'theme',
                'hide_branding' => true,
            ])
            ->assertStatus(303)
            ->assertSessionHasNoErrors();

        $this->assertSame('minimal', $this->tenantBySlug('acme')->theme_key);
        $this->assertSame('sakura', $this->tenantBySlug('bcafe')->theme_key);

        $htmlA = (string) $this->get($this->tenantHost('acme', '/'))->assertOk()->getContent();
        $htmlB = (string) $this->get($this->tenantHost('bcafe', '/'))->assertOk()->getContent();

        $this->assertStringContainsString('data-theme="minimal"', $htmlA);
        $this->assertStringContainsString('menuvilla ile oluşturuldu', $htmlA);
        $this->assertStringContainsString('data-theme="sakura"', $htmlB);
        $this->assertStringNotContainsString('menuvilla ile oluşturuldu', $htmlB);
    }

    private function seedPublishedPage(Tenant $tenant, mixed $owner): void
    {
        $this->actingAs($owner)->post($this->tenantHost($tenant->slug, '/yonetim/sayfalar'), [
            'title' => 'Hakkımızda',
            'slug' => 'hakkimizda',
            'is_published' => true,
            'show_in_navigation' => true,
            'sort_order' => 0,
        ])->assertRedirect();

        $tenantId = (int) $tenant->getKey();
        $pageId = (int) DB::table('pages')->where('tenant_id', $tenantId)->where('slug', 'hakkimizda')->value('id');
        $this->assertGreaterThan(0, $pageId);

        $this->actingAs($owner)->post($this->tenantHost($tenant->slug, '/yonetim/sayfalar/'.$pageId.'/bloklar'), [
            'type' => 'text',
            'data' => ['text' => '2010 yılından beri hizmet veriyoruz.'],
        ])->assertRedirect();
    }

    private function seedPublishedPageRow(Tenant $tenant): void
    {
        $tenant->makeCurrent();

        try {
            Page::query()->create([
                'title' => 'Hakkımızda',
                'slug' => 'hakkimizda',
                'is_published' => true,
                'show_in_navigation' => true,
                'sort_order' => 0,
            ]);
        } finally {
            Tenant::forgetCurrent();
        }
    }

    public function test_downgraded_tenant_keeps_stored_font_and_branding_choice(): void
    {
        // Faz 10.4 §8: a standard tenant whose stored settings predate a
        // downgrade keeps the custom font + branding opt-out in storage;
        // saving an unentitled choice must not destroy them. Render still
        // falls back (theme default font, mark forced-on) until upgrade.
        $made = $this->makeBusiness('acme');
        $this->activate($made['tenant'], 'plus-monthly');

        $this->actingAs($made['owner'])
            ->patch($this->appearanceUrl('acme'), [
                'theme_key' => 'cafe',
                'primary_color' => '#865A3C',
                'font_key' => 'manrope',
                'hide_branding' => true,
            ])
            ->assertStatus(303)
            ->assertSessionHasNoErrors();

        $this->assertSame('manrope', $this->tenantBySlug('acme')->theme_settings['font_key'] ?? null);
        $this->assertTrue((bool) ($this->tenantBySlug('acme')->theme_settings['hide_branding'] ?? false));

        // Simulate a period-end downgrade: stored values stay, package drops.
        $tenant = $this->tenantBySlug('acme');
        $active = app(SubscriptionService::class)->activeFor($tenant);
        $this->travelTo($active->ends_at->copy()->addMinute());
        app(ProcessSubscriptionExpiration::class)->handleTenant($tenant->fresh());
        $this->travelBack();

        $downgraded = $this->makeBusiness('dcafe');
        $this->activate($downgraded['tenant'], 'standard-monthly');
        $downgraded['tenant']->forceFill(['theme_settings' => [
            'primary_color' => '#865A3C',
            'font_key' => 'manrope',
            'hide_branding' => true,
        ]])->save();

        $this->actingAs($downgraded['owner'])
            ->patch($this->appearanceUrl('dcafe'), [
                'theme_key' => 'cafe',
                'primary_color' => '#865A3C',
                'font_key' => 'manrope',
                'hide_branding' => true,
            ])
            ->assertStatus(303)
            ->assertSessionHasNoErrors();

        $stored = $this->tenantBySlug('dcafe')->theme_settings;
        $this->assertSame('manrope', $stored['font_key'] ?? null);
        $this->assertTrue((bool) ($stored['hide_branding'] ?? false));

        // Public render falls back without leaking the stored preference.
        $content = (string) $this->get($this->tenantHost('dcafe', '/'))->assertOk()->getContent();
        $this->assertStringContainsString('menuvilla ile oluşturuldu', $content);
        $this->assertStringContainsString('data-font="theme"', $content);
    }
}
