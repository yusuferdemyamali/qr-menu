<?php

namespace Tests\Feature;

use Tests\TestCase;

class LandingTest extends TestCase
{
    public function test_platform_home_renders_brand_and_existing_auth_links_without_javascript(): void
    {
        $this->withoutVite();

        $response = $this->get(route('home'));

        $response->assertOk()
            ->assertViewIs('platform.landing')
            ->assertSee('lang="tr"', false)
            ->assertSeeTextInOrder(['Masadan', 'ekrana.', 'Menünüzü oluşturun'])
            ->assertSee('Yeni nesil menü')
            ->assertSee('href="'.route('register').'"', false)
            ->assertSee('href="'.route('find-business').'"', false)
            ->assertSee('/logo/favicon.svg')
            ->assertDontSee('<script', false);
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
            'İşletmenizi kaydedin.',
            'Menünüzü oluşturun.',
            'QR kodunuzu paylaşın.',
            'Menünüz sizin kontrolünüzde.',
            'İşletmenizin tarzına uygun tema.',
            'Minimal',
            'Premium',
            'Cafe',
            'Menünüzü bugün dijitale taşıyın.',
        ]);
    }

    public function test_platform_home_references_local_demo_assets(): void
    {
        $this->withoutVite();

        $response = $this->get(route('home'))->assertOk()
            ->assertSee('Örnek')
            ->assertSee('canlı menüye yönlendirmez');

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
            'real/flat-white.webp',
            'real/theme-minimal.webp',
            'real/theme-minimal-small.webp',
            'real/theme-premium.webp',
            'real/theme-premium-small.webp',
            'real/theme-cafe.webp',
            'real/theme-cafe-small.webp',
        ] as $image) {
            $response->assertSee('/landing/'.$image);
            $this->assertFileExists(public_path('landing/'.$image));
        }
    }

    public function test_platform_product_demos_render_a_static_example_without_a_submission_form(): void
    {
        $this->withoutVite();

        $response = $this->get(route('home'))->assertOk()
            ->assertSee('data-mv-live', false)
            ->assertSee('data-mv-themes', false)
            ->assertSeeText('Flat White')
            ->assertDontSee('<form', false)
            ->assertDontSee('avlu-demo.qr-menu.test')
            ->assertDontSee('<script', false);

        $text = html_entity_decode(strip_tags((string) $response->getContent()), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $this->assertStringContainsString('140,00 ₺', str_replace("\u{00A0}", ' ', $text));
    }
}
