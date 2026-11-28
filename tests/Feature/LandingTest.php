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
            'approved/coffee.webp',
            'approved/qr-step.webp',
            'approved/qr-step-small.webp',
            'approved/panel.webp',
            'approved/panel-small.webp',
            'approved/food.webp',
            'approved/theme-minimal-small.webp',
            'approved/theme-premium-small.webp',
            'approved/theme-cafe-small.webp',
            'themes/minimal.webp',
            'themes/premium.webp',
            'themes/cafe.webp',
        ] as $image) {
            $response->assertSee('/landing/'.$image);
            $this->assertFileExists(public_path('landing/'.$image));
        }
    }
}
