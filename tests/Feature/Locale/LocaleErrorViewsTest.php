<?php

namespace Tests\Feature\Locale;

use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;

/**
 * i18n Phase 01: error views use the errors namespace (no raw keys) and
 * keep their existing behavior; the missing 429/500 views now exist.
 */
class LocaleErrorViewsTest extends TestCase
{
    use MakesTenantRequests;

    public function test_error_views_render_translated_copy_per_locale(): void
    {
        app()->setLocale('tr');
        $tr = view('errors.404')->render();
        $this->assertStringContainsString('lang="tr"', $tr);
        $this->assertStringContainsString('Sayfa bulunamadı', $tr);

        app()->setLocale('en');
        $en = view('errors.404')->render();
        $this->assertStringContainsString('lang="en"', $en);
        $this->assertStringContainsString('Page not found', $en);
    }

    public function test_new_429_and_500_views_exist_and_use_keys(): void
    {
        foreach (['tr', 'en'] as $locale) {
            app()->setLocale($locale);

            $tooMany = view('errors.429')->render();
            $server = view('errors.500')->render();

            $this->assertStringContainsString('lang="'.$locale.'"', $tooMany);
            $this->assertStringContainsString('lang="'.$locale.'"', $server);
            $this->assertStringNotContainsString('errors.', $tooMany);
            $this->assertStringNotContainsString('errors.', $server);
        }

        app()->setLocale('tr');
        $this->assertStringContainsString('Çok fazla istek gönderdiniz', view('errors.429')->render());
        $this->assertStringContainsString('Beklenmeyen bir sorun oluştu', view('errors.500')->render());

        app()->setLocale('en');
        $this->assertStringContainsString('You have sent too many requests', view('errors.429')->render());
        $this->assertStringContainsString('Something unexpected happened', view('errors.500')->render());
    }

    public function test_unavailable_screen_uses_keys_and_dynamic_lang(): void
    {
        app()->setLocale('tr');
        $html = view('public.unavailable')->render();

        $this->assertStringContainsString('lang="tr"', $html);
        $this->assertStringContainsString('Bu sayfa şu anda kullanılamıyor', $html);
    }

    public function test_inactive_tenant_keeps_503_contract_with_cookie_locale(): void
    {
        $made = $this->makeBusiness('acme');
        $made['tenant']->update(['is_active' => false]);

        // Default: English unavailable screen, same 503 contract.
        $this->get($this->tenantHost('acme', '/'))
            ->assertStatus(503)
            ->assertViewIs('public.unavailable')
            ->assertSee('lang="en"', false);

        // Turkish cookie: same contract, Turkish copy.
        $this->withCookie('menuvilla_locale', 'tr')
            ->get($this->tenantHost('acme', '/'))
            ->assertStatus(503)
            ->assertSee('Bu sayfa şu anda kullanılamıyor', false);
    }
}
