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
            ->assertSee('QR menü')
            ->assertSee('Yeni nesil menü')
            ->assertSee('href="#icerik"', false)
            ->assertSee('id="icerik"', false)
            ->assertSee('href="'.route('register').'"', false)
            ->assertSee('href="'.route('find-business').'"', false)
            ->assertSee('/logo/favicon.svg')
            ->assertDontSee('<script', false);
    }

    public function test_platform_home_shows_demonstration_assets_for_all_three_themes(): void
    {
        $this->withoutVite();

        $response = $this->get(route('home'));

        $response->assertOk()
            ->assertSee('id="temalar"', false)
            ->assertSee('Örnek')
            ->assertSee('/landing/demo-qr.svg')
            ->assertSee('/landing/themes/minimal.webp')
            ->assertSee('/landing/themes/premium.webp')
            ->assertSee('/landing/themes/cafe.webp');
    }
}
