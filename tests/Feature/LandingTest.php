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
            ->assertSee('İşletmenize özel QR menü')
            ->assertSee('Yeni nesil menü')
            ->assertSee('href="'.route('register').'"', false)
            ->assertSee('href="'.route('find-business').'"', false)
            ->assertSee('/logo/favicon.svg')
            ->assertDontSee('<script', false);
    }
}
