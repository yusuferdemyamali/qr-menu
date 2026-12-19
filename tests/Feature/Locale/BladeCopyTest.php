<?php

namespace Tests\Feature\Locale;

use App\Modules\I18n\TranslationScope;
use App\Modules\Menu\Support\PriceInput;
use App\Modules\Menu\Support\ProductAllergens;
use App\Modules\Subscriptions\Enums\ResourceKey;
use App\Modules\Subscriptions\Exceptions\QuotaExceededException;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;

/**
 * i18n Phase 01 Blade + backend-copy lane.
 *
 * Server-rendered HTML (landing, public menu/themes shell, errors already
 * covered elsewhere) resolves copy through lang keys per request locale;
 * the locale-aware display formatters keep parse behavior byte-identical;
 * machine codes and payload shapes stay byte-identical.
 */
class BladeCopyTest extends TestCase
{
    use MakesTenantRequests;

    public function test_landing_renders_en_copy_with_seo_and_switcher_by_default(): void
    {
        $this->withoutVite();

        $html = (string) $this->get($this->baseHost().'/')->assertOk()->getContent();

        $this->assertStringContainsString('lang="en"', $html);
        $this->assertStringContainsString('<title>menuvilla — QR menus made for your business</title>', $html);
        $this->assertStringContainsString('From table', $html);
        $this->assertStringContainsString('property="og:locale" content="en_US"', $html);
        $this->assertStringContainsString('property="og:locale:alternate" content="tr_TR"', $html);
        $this->assertStringContainsString('rel="canonical"', $html);
        $this->assertStringContainsString('hreflang="x-default"', $html);
        // Blade language switcher: explicit POST to locale.update, same page.
        $this->assertStringContainsString('action="'.route('locale.update').'"', $html);
        $this->assertStringContainsString('name="locale" value="tr"', $html);
        $this->assertStringContainsString('aria-current="true"', $html);
        $this->assertStringNotContainsString('Masadan', $html);
    }

    public function test_landing_renders_tr_copy_with_tr_cookie(): void
    {
        $this->withoutVite();

        $html = (string) $this->withCookie('menuvilla_locale', 'tr')->get($this->baseHost().'/')->assertOk()->getContent();

        $this->assertStringContainsString('lang="tr"', $html);
        $this->assertStringContainsString('<title>menuvilla — İşletmenize özel QR menü</title>', $html);
        $this->assertStringContainsString('Masadan', $html);
        $this->assertStringContainsString('property="og:locale" content="tr_TR"', $html);
        $this->assertStringContainsString('property="og:locale:alternate" content="en_US"', $html);
        $this->assertStringContainsString('Menünüzü bugün dijitale taşıyın.', $html);
    }

    public function test_public_menu_chrome_follows_locale_with_switcher_and_no_demo(): void
    {
        $this->makeBusiness('acme');

        $en = (string) $this->get($this->tenantHost('acme', '/'))->assertOk()->getContent();
        $this->assertStringContainsString('lang="en"', $en);
        $this->assertStringContainsString('The menu is not ready yet', $en);
        $this->assertStringContainsString('Skip to content', $en);
        $this->assertStringContainsString('action="'.route('locale.update').'"', $en);

        $tr = (string) $this->withCookie('menuvilla_locale', 'tr')->get($this->tenantHost('acme', '/'))->assertOk()->getContent();
        $this->assertStringContainsString('lang="tr"', $tr);
        $this->assertStringContainsString('Menü henüz hazır değil', $tr);
        $this->assertStringContainsString('İçeriğe atla', $tr);
    }

    public function test_demo_preview_follows_selected_locale_without_touching_real_data(): void
    {
        $made = $this->makeBusiness('acme');

        $preview = $this->tenantHost('acme', '/yonetim/gorunum/onizleme?'.http_build_query([
            'theme_key' => 'minimal',
            'primary_color' => '#1F2937',
            'font_key' => 'theme',
        ]));

        $en = (string) $this->actingAs($made['owner'])->get($preview)->assertOk()->getContent();
        $this->assertStringContainsString('Showing a sample menu for preview.', $en);
        $this->assertStringContainsString('Coffees', $en);
        $this->assertStringContainsString('Sold out', $en);
        $this->assertStringContainsString('135.00 ₺', $en);
        $this->assertStringContainsString('Milk and dairy products', $en);

        $tr = (string) $this->actingAs($made['owner'])->withCookie('menuvilla_locale', 'tr')->get($preview)->assertOk()->getContent();
        $this->assertStringContainsString('Önizleme için örnek menü gösteriliyor.', $tr);
        $this->assertStringContainsString('Kahveler', $tr);
        $this->assertStringContainsString('Tükendi', $tr);
        $this->assertStringContainsString('135,00 ₺', $tr);
        $this->assertStringContainsString('Süt ve süt ürünleri', $tr);
    }

    public function test_price_display_is_locale_aware_without_floats(): void
    {
        $this->assertSame('1.250,50 ₺', PriceInput::formatTr('1250.50'));
        $this->assertSame('1.250,50 ₺', PriceInput::format('1250.50', 'tr'));
        $this->assertSame('1,250.50 ₺', PriceInput::format('1250.50', 'en'));
        // Parsing/validation behavior is byte-identical.
        $this->assertSame('1250.50', PriceInput::normalize('1250.50'));
        $this->assertNull(PriceInput::normalize('1.250,50'));
    }

    public function test_allergen_labels_stay_turkish_for_real_data_with_en_demo_variant(): void
    {
        $this->assertSame(['Süt ve süt ürünleri'], ProductAllergens::labels(['milk']));
        $this->assertSame(['Milk and dairy products'], ProductAllergens::labelsFor(['milk'], 'en'));
        $this->assertSame(['Süt ve süt ürünleri'], ProductAllergens::labelsFor(['milk'], 'tr'));
    }

    public function test_app_shell_meta_description_is_localized(): void
    {
        $this->withoutVite();

        $page = ['component' => 'auth/login', 'props' => [], 'url' => '/yonetim/giris', 'version' => null];

        app()->setLocale('en');
        $en = (string) view('app', ['page' => $page])->render();
        $this->assertStringContainsString('lang="en"', $en);
        $this->assertStringContainsString('QR menu management dashboard', $en);
        $this->assertStringNotContainsString('yönetim paneli', $en);

        app()->setLocale('tr');
        $tr = (string) view('app', ['page' => $page])->render();
        $this->assertStringContainsString('lang="tr"', $tr);
        $this->assertStringContainsString('QR menü yönetim paneli', $tr);
        $this->assertStringNotContainsString('management dashboard', $tr);
    }

    public function test_quota_exception_keeps_code_and_payload_with_translated_message(): void
    {
        app()->setLocale('en');
        $en = new QuotaExceededException(ResourceKey::Products, 75, 75, 'plus-monthly');

        $this->assertSame('QUOTA_EXCEEDED', $en->errorCode());
        $this->assertSame(
            ['resource' => 'products', 'current_usage' => 75, 'limit' => 75, 'remaining' => 0, 'required_plan' => 'plus-monthly'],
            $en->payload()
        );
        $this->assertSame('You have reached your plan’s 75 product limit.', $en->getMessage());

        app()->setLocale('tr');
        $tr = new QuotaExceededException(ResourceKey::Products, 75, 75, 'plus-monthly');

        $this->assertSame('Paketinizin 75 ürün limitine ulaştınız.', $tr->getMessage());
        $this->assertSame($en->payload(), $tr->payload());
    }

    public function test_translation_scope_covers_new_namespaces(): void
    {
        $this->assertSame(['landing', 'common', 'errors', 'ui'], TranslationScope::namespacesFor('home'));
        $this->assertSame(['auth', 'landing', 'common', 'errors', 'ui'], TranslationScope::namespacesFor('register'));
        $this->assertSame(['auth', 'landing', 'common', 'errors', 'ui', 'notifications'], TranslationScope::namespacesFor('tenant.login'));
        $this->assertSame(['themes', 'subscription', 'common', 'errors', 'ui', 'notifications'], TranslationScope::namespacesFor('tenant.theme'));
        $this->assertSame(['dashboard', 'subscription', 'common', 'errors', 'ui', 'notifications'], TranslationScope::namespacesFor('tenant.dashboard'));
        $this->assertSame(['business', 'subscription', 'common', 'errors', 'ui', 'notifications'], TranslationScope::namespacesFor('tenant.settings'));
        $this->assertSame(['menu', 'subscription', 'common', 'errors', 'ui', 'notifications'], TranslationScope::namespacesFor('tenant.menu.index'));
        $this->assertSame(['pages', 'subscription', 'common', 'errors', 'ui', 'notifications'], TranslationScope::namespacesFor('tenant.pages.index'));
        $this->assertSame(['qr', 'subscription', 'common', 'errors', 'ui', 'notifications'], TranslationScope::namespacesFor('tenant.qr-code'));
        $this->assertSame(['subscription', 'common', 'errors', 'ui', 'notifications'], TranslationScope::namespacesFor('tenant.subscription'));
        $this->assertSame(['auth', 'landing', 'common', 'errors', 'ui'], TranslationScope::namespacesFor('admin.login'));
        $this->assertSame(['admin', 'common', 'auth', 'errors', 'ui'], TranslationScope::namespacesFor('admin.businesses.index'));

        $scoped = TranslationScope::forRoute('tenant.theme', 'en');

        $this->assertArrayHasKey('themes', $scoped);
        $this->assertArrayHasKey('subscription', $scoped);
        $this->assertArrayHasKey('notifications', $scoped);
        $this->assertArrayHasKey('ui', $scoped);
        $this->assertSame('Sold out', $scoped['themes']['soldout'] ?? null);
        $this->assertSame('Save appearance', $scoped['themes']['save'] ?? null);
    }

    public function test_auth_and_theme_keys_resolve_per_locale_without_raw_keys(): void
    {
        $trAuth = TranslationScope::forRoute('tenant.login', 'tr');
        $enAuth = TranslationScope::forRoute('tenant.login', 'en');

        $this->assertSame('Giriş yap', $trAuth['auth']['login'] ?? null);
        $this->assertSame('Log in', $enAuth['auth']['login'] ?? null);
        $this->assertSame('Şifre', $trAuth['auth']['password'] ?? null);
        $this->assertSame(':name girişi', $trAuth['auth']['login_title'] ?? null);
        $this->assertStringNotContainsString('auth.', (string) json_encode($trAuth['auth']));

        $trTheme = TranslationScope::forRoute('tenant.theme', 'tr');
        $enTheme = TranslationScope::forRoute('tenant.theme', 'en');

        $this->assertSame('Görünümü kaydet', $trTheme['themes']['save'] ?? null);
        $this->assertSame('Canlı önizleme', $trTheme['themes']['preview.title'] ?? null);
        $this->assertSame('Live preview', $enTheme['themes']['preview.title'] ?? null);
        $this->assertStringNotContainsString('themes.', (string) json_encode($trTheme['themes']));
    }
}
