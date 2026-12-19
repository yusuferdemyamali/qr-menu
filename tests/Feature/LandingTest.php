<?php

namespace Tests\Feature;

use App\Modules\Themes\ThemeRegistry;
use Tests\TestCase;

class LandingTest extends TestCase
{
    public function test_platform_home_renders_brand_and_existing_auth_links_without_javascript(): void
    {
        $this->withoutVite();

        $response = $this->get(route('home'));

        $response->assertOk()
            ->assertViewIs('platform.landing')
            // i18n Phase 01: default interface locale is 'en' (dynamic
            // <html lang>); the Blade copy lane ships per-language copy.
            ->assertSee('lang="en"', false)
            ->assertSeeTextInOrder(['From table', 'to screen.', 'Create your menu'])
            ->assertSee('Next-generation menus')
            ->assertSee('href="'.route('register').'"', false)
            ->assertSee('href="'.route('find-business').'"', false)
            ->assertSee('href="'.route('demo').'"', false)
            ->assertSee('/logo/favicon.svg')
            ->assertDontSee('<script', false);
    }

    public function test_platform_home_renders_turkish_copy_with_tr_cookie(): void
    {
        $this->withoutVite();

        $response = $this->withCookie('menuvilla_locale', 'tr')->get(route('home'));

        $response->assertOk()
            ->assertSee('lang="tr"', false)
            ->assertSeeTextInOrder(['Masadan', 'ekrana.', 'Menünüzü oluşturun'])
            ->assertSee('Yeni nesil menü')
            ->assertSee('Menünüzü bugün dijitale taşıyın.');
    }

    public function test_project_site_landing_replaces_hosted_actions_with_static_and_project_links(): void
    {
        $this->withoutVite();

        $view = $this->view('platform.landing', ['projectSite' => [
            'home' => '/qr-menuvilla/en/',
            'localeLinks' => ['tr' => '/qr-menuvilla/', 'en' => '/qr-menuvilla/en/'],
            'repository' => 'https://github.com/yusuferdemyamali/qr-menuvilla',
            'documentation' => 'https://github.com/yusuferdemyamali/qr-menuvilla/blob/main/docs/README.md',
            'quickStart' => 'https://github.com/yusuferdemyamali/qr-menuvilla/blob/main/README.md#quick-start',
        ]]);

        $view->assertSee('href="/qr-menuvilla/" lang="tr" hreflang="tr"', false)
            ->assertSee('aria-current="page"', false)
            ->assertSee('href="https://github.com/yusuferdemyamali/qr-menuvilla/blob/main/README.md#quick-start"', false)
            ->assertDontSee(route('register'))
            ->assertDontSee(route('find-business'))
            ->assertDontSee(__('landing.gallery.cta_demo'))
            ->assertDontSee('/demo/')
            ->assertDontSee('<form', false)
            ->assertDontSee('fiyatlandirma');
    }

    public function test_platform_footer_links_to_the_repository_documentation_and_maintainer_in_both_locales(): void
    {
        $this->withoutVite();

        foreach ([
            'en' => ['GitHub repository (access required)', 'Documentation (access required)', 'Maintainer on GitHub'],
            'tr' => ['GitHub deposu (erişim gerekli)', 'Dokümantasyon (erişim gerekli)', 'Geliştiricinin GitHub profili'],
        ] as $locale => [$repository, $documentation, $maintainer]) {
            $this->withCookie('menuvilla_locale', $locale)->get(route('home'))->assertOk()
                ->assertSeeInOrder([
                    '<footer class="mv-footer">',
                    'href="https://github.com/yusuferdemyamali/qr-menu">'.$repository.'</a>',
                    'href="https://github.com/yusuferdemyamali/qr-menu/blob/main/README.md">'.$documentation.'</a>',
                    'href="https://github.com/yusuferdemyamali">'.$maintainer.'</a>',
                    '</footer>',
                ], false);
        }
    }

    public function test_platform_showcase_links_resolve_to_rendered_sections(): void
    {
        $this->withoutVite();

        $response = $this->get(route('home'))->assertOk();

        foreach (['nasil-calisir', 'temalar', 'tema-ornekleri', 'ozellikler'] as $anchor) {
            $response->assertSee('href="#'.$anchor.'"', false)
                ->assertSee('id="'.$anchor.'"', false);
        }

        $response->assertSeeTextInOrder([
            'Register your business.',
            'Build your menu.',
            'Share your QR code.',
            'Your menu is under your control.',
            'Canvas',
            'Espresso',
            'Noir',
            'Bistro',
            'Take your menu digital today.',
        ]);
    }

    public function test_platform_home_references_local_demo_assets(): void
    {
        $this->withoutVite();

        $response = $this->get(route('home'))->assertOk()
            ->assertSee('Sample layout')
            ->assertSee('does not link to a live menu');

        foreach ([
            'approved/hero.webp',
            'approved/hero-small.webp',
            'approved/food.webp',
            'real/step-kayit.webp',
            'real/step-kayit-small.webp',
            'real/step-menu.webp',
            'real/step-menu-small.webp',
            'real/step-qr.webp',
            'real/step-qr-small.webp',
            'real/showcase-panel.webp',
            'real/showcase-panel-small.webp',
            'real/product-details-panel.webp',
            'real/product-details-menu.webp',
            'real/flat-white.webp',
        ] as $image) {
            $response->assertSee('/landing/'.$image);
            $this->assertFileExists(public_path('landing/'.$image));
        }
    }

    public function test_theme_showcase_renders_the_registry_collection_and_real_local_images_without_javascript(): void
    {
        $this->withoutVite();

        $response = $this->get(route('home'))->assertOk();
        $themes = ThemeRegistry::themes();

        $response->assertSeeTextInOrder(array_column($themes, 'label'))
            ->assertSeeText('Choose from '.count($themes))
            ->assertDontSeeText('üç ayrı görünüm')
            ->assertDontSee('/landing/real/theme-')
            ->assertDontSee('<iframe', false);

        foreach ($themes as $theme) {
            foreach (['.webp', '-thumb.webp'] as $suffix) {
                $image = 'landing/themes/'.$theme['variant'].$suffix;

                $response->assertSee('/'.$image);
                $this->assertFileExists(public_path($image));
            }
        }
    }

    public function test_platform_home_explains_product_information_without_javascript(): void
    {
        $this->withoutVite();

        $response = $this->get(route('home'))->assertOk()
            ->assertSee('aria-labelledby="mv-h2-seffaf"', false)
            ->assertSeeTextInOrder([
                'What is inside is visible on the menu.',
                'ingredient info',
                'allergen info',
                'calorie info',
                'appears on your digital menu instantly',
                'Oven Toast',
                '420 kcal',
                'Take your menu digital today.',
            ])
            ->assertSeeText('regulatory compliance')
            ->assertDontSee('<script', false);

        $this->assertSame(3, substr_count((string) $response->getContent(), 'type="radio" name="mv-clarity"'));
    }

    public function test_platform_product_demos_render_a_static_example_without_a_submission_form(): void
    {
        $this->withoutVite();

        $response = $this->get(route('home'))->assertOk()
            ->assertSee('data-mv-live', false)
            ->assertSee('data-mv-themes', false)
            ->assertSeeText('Flat White')
            // The only form on the page is the Blade locale switcher.
            ->assertSee('action="'.route('locale.update').'"', false)
            ->assertDontSee('avlu-demo.qr-menu.test')
            ->assertDontSee('<script', false);

        $text = html_entity_decode(strip_tags((string) $response->getContent()), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $this->assertStringContainsString('140.00 ₺', str_replace("\u{00A0}", ' ', $text));
    }
}
