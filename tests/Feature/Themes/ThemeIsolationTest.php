<?php

declare(strict_types=1);

namespace Tests\Feature\Themes;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\Support\ActivatesSubscriptions;
use Tests\TestCase;

/* Isolation lane (TEST-ONLY).
 * Two tenants A/B: saving or previewing a theme on one host never affects
 * the other and never leaks content across hosts. Guest, foreign-owner,
 * platform-admin, root-domain and unknown-host access to
 * /yonetim/gorunum and /yonetim/gorunum/onizleme is gated exactly like the
 * other owner management routes (redirect to tenant login, or 404 where the
 * tenant cannot resolve); inactive tenants answer 503 via ResolveTenantHost
 * before any owner check. Save and preview leave every category, product
 * and non-theme tenant field byte-identical. */
class ThemeIsolationTest extends TestCase
{
    use ActivatesSubscriptions;
    use MakesTenantRequests {
        MakesTenantRequests::setUp as private setUpTenantRequests;
    }
    use MakesThemeFixtures;

    protected function setUp(): void
    {
        $this->setUpTenantRequests();
        config(['business.media_disk' => 'local']);
        Storage::fake('local');
    }

    public function test_theme_save_is_scoped_to_current_tenant(): void
    {
        $this->requireThemeBackend();
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');

        $catA = $this->makeCategory($madeA['tenant'], ['name' => 'A Kat']);
        $this->makeProduct($madeA['tenant'], $catA, ['name' => 'A Özel Ürün']);
        $catB = $this->makeCategory($madeB['tenant'], ['name' => 'B Kat']);
        $this->makeProduct($madeB['tenant'], $catB, ['name' => 'B Özel Ürün']);

        ['color' => $color] = $this->appearanceCatalog($madeA['tenant'], $madeA['owner']);

        $this->actingAs($madeA['owner'])->patch($this->appearanceUrl('acme'), [
            'theme_key' => 'azure',
            'primary_color' => $color,
            'font_key' => 'theme',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('azure', $madeA['tenant']->fresh()->theme_key);
        $this->assertSame('minimal', $madeB['tenant']->fresh()->theme_key, 'B keeps its own theme.');

        $htmlB = (string) $this->publicMenuResponse('bcafe')->assertOk()->getContent();
        $this->assertStringContainsString('B Özel Ürün', $htmlB);
        $this->assertStringNotContainsString('A Özel Ürün', $htmlB);

        $htmlA = (string) $this->publicMenuResponse('acme')->assertOk()->getContent();
        $this->assertStringContainsString('A Özel Ürün', $htmlA);
        $this->assertStringContainsString('data-theme="azure"', $htmlA);
        $this->assertStringContainsString('data-variant="azure"', $htmlA);

        $indexB = $this->actingAs($madeB['owner'])->get($this->appearanceUrl('bcafe'))->assertOk();
        $this->assertSame('minimal', ($this->themeProps($indexB)['current']['theme_key'] ?? null));
    }

    public function test_cross_host_session_replay_rejected_for_appearance_and_preview(): void
    {
        $this->requireThemeBackend();
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');

        $catA = $this->makeCategory($madeA['tenant'], ['name' => 'A Kat']);
        $this->makeProduct($madeA['tenant'], $catA, ['name' => 'A Özel Ürün']);

        ['color' => $color] = $this->appearanceCatalog($madeA['tenant'], $madeA['owner']);

        $this->actingAs($madeB['owner'])->get($this->appearanceUrl('acme'))
            ->assertRedirect($this->loginUrl('acme'));
        $this->actingAs($madeB['owner'])->patch($this->appearanceUrl('acme'), [
            'theme_key' => 'bistro',
            'primary_color' => $color,
            'font_key' => 'theme',
        ])->assertRedirect($this->loginUrl('acme'));
        $this->actingAs($madeB['owner'])->get($this->appearancePreviewUrl('acme', ['theme_key' => 'cafe']))
            ->assertRedirect($this->loginUrl('acme'));

        $this->actingAs($madeA['owner'])->get($this->appearanceUrl('bcafe'))
            ->assertRedirect($this->loginUrl('bcafe'));
        $this->actingAs($madeA['owner'])->get($this->appearancePreviewUrl('bcafe', ['theme_key' => 'premium']))
            ->assertRedirect($this->loginUrl('bcafe'));

        $this->assertSame('minimal', $madeA['tenant']->fresh()->theme_key, 'Replayed sessions must not mutate.');
        $this->assertSame('minimal', $madeB['tenant']->fresh()->theme_key);
    }

    public function test_guest_admin_root_and_unknown_hosts_are_gated(): void
    {
        $this->requireThemeBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $category = $this->makeCategory($made['tenant'], ['name' => 'Korunan Kat']);
        $this->makeProduct($made['tenant'], $category, ['name' => 'Korunan Ürün']);
        $admin = $this->makeAdmin('owner@admin.test');

        ['color' => $color] = $this->appearanceCatalog($made['tenant'], $made['owner']);

        // appearanceCatalog authenticates as the owner; drop back to a real
        // guest before asserting guest gating — actingAs would otherwise
        // persist and the "guest" requests would run authenticated.
        Auth::guard('web')->logout();

        $payload = ['theme_key' => 'azure', 'primary_color' => $color, 'font_key' => 'theme'];

        $this->get($this->appearanceUrl('acme'))->assertRedirect($this->loginUrl('acme'));
        $this->patch($this->appearanceUrl('acme'), $payload)->assertRedirect($this->loginUrl('acme'));
        $this->get($this->appearancePreviewUrl('acme', ['theme_key' => 'premium']))
            ->assertRedirect($this->loginUrl('acme'));

        $this->actingAs($admin)->get($this->appearanceUrl('acme'))->assertRedirect($this->loginUrl('acme'));
        $this->actingAs($admin)->patch($this->appearanceUrl('acme'), $payload)->assertRedirect($this->loginUrl('acme'));
        $this->actingAs($admin)->get($this->appearancePreviewUrl('acme', ['theme_key' => 'premium']))
            ->assertRedirect($this->loginUrl('acme'));

        $this->get($this->baseHost().'/yonetim/gorunum')->assertNotFound();
        $this->get($this->baseHost().'/yonetim/gorunum/onizleme')->assertNotFound();

        $this->get($this->tenantHost('bilinmeyen', '/'))->assertNotFound();
        $this->get($this->tenantHost('bilinmeyen', '/yonetim/gorunum'))->assertNotFound();

        $this->assertSame('minimal', $made['tenant']->fresh()->theme_key);
        $this->assertTrue($category->fresh()->exists);
    }

    public function test_inactive_tenant_hides_menu_appearance_and_preview(): void
    {
        $this->requireThemeBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $category = $this->makeCategory($made['tenant'], ['name' => 'Kahvaltı']);
        $this->makeProduct($made['tenant'], $category, ['name' => 'Menemen']);

        ['color' => $color] = $this->appearanceCatalog($made['tenant'], $made['owner']);
        $this->actingAs($made['owner'])->patch($this->appearanceUrl('acme'), [
            'theme_key' => 'street',
            'primary_color' => $color,
            'font_key' => 'theme',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $made['tenant']->update(['is_active' => false]);

        $this->publicMenuResponse('acme')->assertServiceUnavailable();
        $this->actingAs($made['owner'])->get($this->appearanceUrl('acme'))->assertServiceUnavailable();
        $this->actingAs($made['owner'])->get($this->appearancePreviewUrl('acme', ['theme_key' => 'cafe']))
            ->assertServiceUnavailable();

        $made['tenant']->update(['is_active' => true]);

        $html = (string) $this->publicMenuResponse('acme')->assertOk()->getContent();
        $this->assertStringContainsString('Menemen', $html, 'Reactivated tenant keeps its content.');
        $this->assertSame('street', $made['tenant']->fresh()->theme_key, 'Reactivated tenant keeps its theme.');
    }

    public function test_save_and_preview_leave_all_content_byte_identical(): void
    {
        $this->requireThemeBackend();
        $this->requirePageBackend();
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $this->seedRichMenu($made['tenant']);
        $this->seedSimplePage($made['tenant'], $made['owner']);
        $this->uploadBranding($made['tenant'], $made['owner']);

        ['color' => $color] = $this->appearanceCatalog($made['tenant'], $made['owner']);
        $before = $this->snapshotContent($made['tenant']);
        $this->assertNotEmpty($before['pages'] ?? [], 'Seeded page must be snapshotted.');
        $this->assertNotEmpty($before['blocks'] ?? [], 'Seeded blocks must be snapshotted.');

        $this->actingAs($made['owner'])->patch($this->appearanceUrl('acme'), [
            'theme_key' => 'azure',
            'primary_color' => $color,
            'font_key' => 'theme',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $afterSave = $this->snapshotContent($made['tenant']);
        $this->assertEquals($before['categories'], $afterSave['categories']);
        $this->assertEquals($before['products'], $afterSave['products']);

        $beforeProfile = $before['tenant'];
        $afterProfile = $afterSave['tenant'];
        unset($beforeProfile['theme_key'], $beforeProfile['theme_settings']);
        unset($afterProfile['theme_key'], $afterProfile['theme_settings']);
        $this->assertEquals($beforeProfile, $afterProfile, 'Save must not touch non-theme tenant fields.');

        $this->actingAs($made['owner'])->get($this->appearancePreviewUrl('acme', [
            'theme_key' => 'bistro',
            'primary_color' => $color,
            'font_key' => 'theme',
        ]))->assertOk();
        $this->actingAs($made['owner'])->get($this->appearancePreviewUrl('acme', [
            'theme_key' => 'bozuk',
            'primary_color' => ['#fff'],
        ]))->assertOk();

        $this->assertEquals($afterSave, $this->snapshotContent($made['tenant']), 'Preview must not mutate anything.');

        $this->assertTrue(Schema::hasTable('pages'), 'Phase 06 pages table must exist.');
        $this->assertTrue(Schema::hasTable('page_blocks'), 'Phase 06 page_blocks table must exist.');

        // Previews must not touch page content and the seeded page still
        // renders with its blocks under the saved theme.
        $pageResponse = $this->get($this->tenantHost('acme', '/hakkimizda'))->assertOk();
        $pageResponse->assertViewIs('public.page');
        $this->assertStringContainsString('Hikayemiz', (string) $pageResponse->getContent());
    }
}
