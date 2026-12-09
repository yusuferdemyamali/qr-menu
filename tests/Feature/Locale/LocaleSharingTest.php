<?php

namespace Tests\Feature\Locale;

use App\Modules\I18n\TranslationScope;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;

/**
 * i18n Phase 01: Inertia shares + dictionary parity.
 *
 * Every Inertia response carries `locale` + `availableLocales`, and
 * `translations` scoped to the route's namespaces only (never the whole
 * dictionary). en/tr files keep key parity; missing keys fall back to the
 * key itself (never 500, never raw untranslated UI for covered namespaces).
 */
class LocaleSharingTest extends TestCase
{
    use MakesTenantRequests;

    public function test_dashboard_shares_locale_available_locales_and_scoped_translations(): void
    {
        $made = $this->makeBusiness('acme');

        $this->actingAs($made['owner'])
            ->get($this->tenantHost('acme', '/yonetim'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('locale', 'en')
                ->where('availableLocales', ['en', 'tr'])
                ->has('translations.common')
                ->where('translations.common.app_name', 'menuvilla')
                ->has('translations.errors')
                ->missing('translations.landing')
                ->missing('translations.passwords')
                ->missing('translations.validation'));
    }

    public function test_auth_page_shares_auth_namespace_in_current_locale(): void
    {
        $this->makeBusiness('acme');

        $this->withCookie('menuvilla_locale', 'tr')
            ->get($this->tenantHost('acme', '/yonetim/giris'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('locale', 'tr')
                ->where('translations.auth.failed', 'Giriş bilgileri hatalı.')
                ->where('translations.common.skip_to_content', 'İçeriğe atla'));
    }

    public function test_translations_follow_users_locale_over_cookie(): void
    {
        $made = $this->makeBusiness('acme');
        $made['owner']->forceFill(['locale' => 'tr'])->save();

        // Cookie says en, stored user locale says tr: user wins.
        $this->actingAs($made['owner'])
            ->withCookie('menuvilla_locale', 'en')
            ->get($this->tenantHost('acme', '/yonetim'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('locale', 'tr'));
    }

    public function test_missing_key_falls_back_to_the_key_itself(): void
    {
        app()->setLocale('tr');

        $this->assertSame('common.no_such_key_xyz', __('common.no_such_key_xyz'));
        $this->assertSame('en', config('i18n.fallback'));
    }

    public function test_en_and_tr_keep_key_parity_for_covered_namespaces(): void
    {
        foreach (['auth', 'passwords', 'validation', 'common', 'errors'] as $namespace) {
            $en = require lang_path('en/'.$namespace.'.php');
            $tr = require lang_path('tr/'.$namespace.'.php');

            $this->assertSame(
                $this->leafKeys($en),
                $this->leafKeys($tr),
                "Key parity broken for lang files: {$namespace}.php"
            );
        }
    }

    public function test_landing_namespace_is_shared_for_home_with_fallback(): void
    {
        $scoped = TranslationScope::forRoute('home', 'tr');

        $this->assertArrayHasKey('landing', $scoped);
        $this->assertArrayHasKey('common', $scoped);
        $this->assertArrayHasKey('errors', $scoped);
        $this->assertSame('Masadan', $scoped['landing']['hero.line1'] ?? null);

        $en = TranslationScope::forRoute('home', 'en');

        $this->assertSame('From table', $en['landing']['hero.line1'] ?? null);

        // Unknown keys still fall back to the key itself (never 500).
        $this->assertSame('landing.no_such_key_xyz', __('landing.no_such_key_xyz'));
    }

    /**
     * @param  array<string, mixed>  $lines
     * @return list<string>
     */
    private function leafKeys(array $lines, string $prefix = ''): array
    {
        $keys = [];

        foreach ($lines as $key => $value) {
            $dotted = $prefix === '' ? (string) $key : $prefix.'.'.$key;

            if (is_array($value)) {
                array_push($keys, ...$this->leafKeys($value, $dotted));
            } else {
                $keys[] = $dotted;
            }
        }

        sort($keys);

        return $keys;
    }
}
