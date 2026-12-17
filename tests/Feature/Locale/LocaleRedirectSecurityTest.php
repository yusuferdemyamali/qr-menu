<?php

declare(strict_types=1);

namespace Tests\Feature\Locale;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;

/**
 * SEC-004: /locale must never redirect off-host.
 *
 * The previous-URL candidate (Referer) is attacker-influenced: protocol-
 * relative ('//evil…'), backslash ('/\evil…'), encoded ('%2f%2fevil…'),
 * non-http(s) scheme and cross-host/userinfo forms all fall back to '/'
 * on the SAME host. A genuine same-host return (with query) still works.
 */
class LocaleRedirectSecurityTest extends TestCase
{
    use MakesTenantRequests;

    /**
     * @return array<string, array{0: string}>
     */
    public static function hostileReferers(): array
    {
        return [
            'protocol-relative' => ['//evil.example/path'],
            'protocol-relative-triple-slash' => ['///evil.example/path'],
            'backslash-relative' => ['/\\evil.example/path'],
            'encoded-protocol-relative' => ['%2f%2fevil.example/path'],
            'encoded-backslash' => ['%5cevil.example/path'],
            'cross-host absolute' => ['https://evil.example/path'],
            // Literal host: data providers run before the app boots; the
            // test environment forces BASE_DOMAIN=qrmenu.localhost.
            'userinfo trick' => ['https://acme.qrmenu.localhost@evil.example/path'],
            'non-http scheme' => ['javascript:alert(1)'],
            'data scheme' => ['data:text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg=='],
            'vbscript scheme' => ['vbscript:msgbox(1)'],
            'sibling tenant host' => ['https://evil.qrmenu.localhost/path'],
        ];
    }

    #[DataProvider('hostileReferers')]
    public function test_hostile_referer_falls_back_to_same_host_root(string $referer): void
    {
        $this->makeBusiness('acme');

        $response = $this->from($referer)
            ->post($this->tenantHost('acme', '/locale'), ['locale' => 'tr']);

        $response->assertRedirect($this->tenantHost('acme', '/'));
        $response->assertCookie('menuvilla_locale', 'tr');

        $location = (string) $response->headers->get('Location');
        $this->assertStringNotContainsString('evil.example', $location);
        $this->assertSame('acme.'.config('app.base_domain'), parse_url($location, PHP_URL_HOST));
    }

    public function test_same_host_absolute_referer_with_query_is_preserved_as_path_and_query(): void
    {
        $this->makeBusiness('acme');

        $response = $this->from($this->tenantHost('acme', '/?secim=2'))
            ->post($this->tenantHost('acme', '/locale'), ['locale' => 'en']);

        $response->assertRedirect($this->tenantHost('acme', '/?secim=2'));
    }

    public function test_same_host_referer_on_wrong_port_falls_back(): void
    {
        $this->makeBusiness('acme');

        $response = $this->from('http://acme.qrmenu.localhost:9999/path')
            ->post($this->tenantHost('acme', '/locale'), ['locale' => 'tr']);

        $response->assertRedirect($this->tenantHost('acme', '/'));
    }

    public function test_uppercase_same_host_scheme_and_host_are_preserved(): void
    {
        $this->makeBusiness('acme');

        $response = $this->from('HTTP://ACME.QRMENU.LOCALHOST/?x=1')
            ->post($this->tenantHost('acme', '/locale'), ['locale' => 'tr']);

        $response->assertRedirect($this->tenantHost('acme', '/?x=1'));
    }

    public function test_relative_same_host_referer_is_preserved(): void
    {
        $response = $this->from('/')
            ->post($this->baseHost().'/locale', ['locale' => 'tr']);

        $response->assertRedirect($this->baseHost().'/');
    }
}
