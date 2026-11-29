<?php

declare(strict_types=1);

namespace Tests\Feature\Hardening;

use App\Modules\Tenancy\TenantFinder\HostTenantFinder;
use App\Shared\Http\TrustedProxyParser;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;

/**
 * Phase 09 hardening lane: trusted-proxy parsing + forwarded-host handling.
 *
 * - Only valid explicit IPs/CIDRs are trusted; '*', blanks and invalid
 *   values are dropped fail-closed (default: trust none).
 * - Without trusted proxies, X-Forwarded-Host / X-Forwarded-Proto spoofing
 *   can never hijack tenant resolution: the direct Host stays authoritative
 *   and unknown hosts 404.
 * - When the operator does trust a proxy, the forwarded host becomes
 *   authoritative (proving the explicit-IP path is the only way in), and
 *   tenant resolution still rejects hosts outside BASE_DOMAIN.
 */
class TrustedProxyTest extends TestCase
{
    use MakesTenantRequests {
        setUp as private setUpTenantRequests;
    }

    protected function setUp(): void
    {
        $this->setUpTenantRequests();
    }

    /**
     * @return array<string, array{mixed, list<string>}>
     */
    public static function proxyCases(): array
    {
        return [
            'null trusts none' => [null, []],
            'false trusts none' => [false, []],
            'blank trusts none' => ['', []],
            'whitespace trusts none' => ['   ', []],
            'wildcard is never trusted' => ['*', []],
            'spaced wildcard is never trusted' => ['  *  ', []],
            'wildcard beside a valid IP keeps only the IP' => ['*, 10.0.0.1', ['10.0.0.1']],
            'ipv4 zero-prefix is trust-all and rejected' => ['0.0.0.0/0', []],
            'ipv6 zero-prefix is trust-all and rejected' => ['::/0', []],
            'zero-prefix beside a valid IP keeps only the IP' => ['0.0.0.0/0, ::/0, 10.0.0.1', ['10.0.0.1']],
            'single IPv4' => ['10.0.0.1', ['10.0.0.1']],
            'IPv4 CIDR range' => ['10.0.0.0/8', ['10.0.0.0/8']],
            'list with blanks and duplicates' => [' 10.0.0.1 ,, 10.0.0.1 , 192.168.0.0/16 ', ['10.0.0.1', '192.168.0.0/16']],
            'IPv6 loopback and CIDR' => ['::1, fe80::/10', ['::1', 'fe80::/10']],
            'hostnames are rejected' => ['proxy.internal', []],
            'octet overflow is rejected' => ['999.1.1.1', []],
            'oversized masks are rejected' => ['10.0.0.0/33, 2001:db8::/129, 10.0.0.0/8', ['10.0.0.0/8']],
            'non-numeric mask is rejected' => ['10.0.0.0/abc', []],
            'missing mask is rejected' => ['10.0.0.1/', []],
            'URL and path tricks are rejected' => ['https://10.0.0.1, /etc/passwd', []],
            'non-string scalars fail closed' => [['10.0.0.1'], []],
        ];
    }

    /**
     * @param  list<string>  $expected
     */
    #[DataProvider('proxyCases')]
    public function test_only_valid_explicit_ips_and_cidrs_are_trusted(mixed $raw, array $expected): void
    {
        $this->assertSame($expected, TrustedProxyParser::parse($raw));
    }

    public function test_server_environment_reads_real_os_env_only(): void
    {
        $hadServer = array_key_exists('TRUSTED_PROXIES', $_SERVER);
        $hadEnv = array_key_exists('TRUSTED_PROXIES', $_ENV);
        $oldServer = $hadServer ? $_SERVER['TRUSTED_PROXIES'] : null;
        $oldEnv = $hadEnv ? $_ENV['TRUSTED_PROXIES'] : null;
        $oldGetenv = getenv('TRUSTED_PROXIES');

        try {
            unset($_SERVER['TRUSTED_PROXIES'], $_ENV['TRUSTED_PROXIES']);
            putenv('TRUSTED_PROXIES');

            $this->assertSame([], TrustedProxyParser::fromServerEnvironment(), 'Default must be trust none.');

            // getenv() fallback works when the superglobals are empty.
            putenv('TRUSTED_PROXIES=9.9.9.9');
            $this->assertSame(['9.9.9.9'], TrustedProxyParser::fromServerEnvironment());

            // $_SERVER wins and invalid values still fail closed.
            $_SERVER['TRUSTED_PROXIES'] = '*, 10.9.9.9';
            $this->assertSame(['10.9.9.9'], TrustedProxyParser::fromServerEnvironment());
        } finally {
            if ($hadServer) {
                $_SERVER['TRUSTED_PROXIES'] = $oldServer;
            } else {
                unset($_SERVER['TRUSTED_PROXIES']);
            }

            if ($hadEnv) {
                $_ENV['TRUSTED_PROXIES'] = $oldEnv;
            } else {
                unset($_ENV['TRUSTED_PROXIES']);
            }

            if (is_string($oldGetenv)) {
                putenv('TRUSTED_PROXIES='.$oldGetenv);
            } else {
                putenv('TRUSTED_PROXIES');
            }
        }
    }

    public function test_untrusted_forwarded_host_spoof_cannot_hijack_tenant_resolution(): void
    {
        $this->makeBusiness('acme');
        $this->makeBusiness('bcafe');

        // Spoofed X-Forwarded-Host is ignored: the direct Host (acme) wins.
        $response = $this->get(
            $this->tenantHost('acme', '/'),
            ['X-Forwarded-Host' => 'bcafe.'.config('app.base_domain')]
        );
        $response->assertOk();
        $response->assertViewHas('menu', function (array $menu): bool {
            /** @var array<string, mixed> $business */
            $business = $menu['business'] ?? [];
            $this->assertSame('acme', $business['slug'] ?? null);

            return true;
        });

        // A host outside BASE_DOMAIN never resolves, forwarded or not.
        $this->get('http://unknown.'.config('app.base_domain').'/')->assertNotFound();
    }

    public function test_explicitly_trusted_proxy_makes_forwarded_host_authoritative(): void
    {
        $request = Request::create(
            'http://acme.'.config('app.base_domain').'/',
            'GET',
            [],
            [],
            [],
            ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_HOST' => 'evil.'.config('app.base_domain')]
        );

        // Default (trust none): the direct Host wins even with the spoof header present.
        $this->assertSame('acme.'.config('app.base_domain'), $request->getHost());
        $this->assertSame(['slug' => 'acme'], HostTenantFinder::parse($request));

        Request::setTrustedProxies(['127.0.0.1'], Request::HEADER_X_FORWARDED_HOST);

        try {
            // Operator-trusted proxy: the forwarded host is honored — which is
            // exactly why only explicit IPs/CIDRs may ever be trusted.
            $this->assertSame('evil.'.config('app.base_domain'), $request->getHost());
            $this->assertSame(['slug' => 'evil'], HostTenantFinder::parse($request));
        } finally {
            Request::setTrustedProxies([], Request::HEADER_X_FORWARDED_HOST);
        }

        $this->assertSame('acme.'.config('app.base_domain'), $request->getHost());
    }
}
