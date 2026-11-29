<?php

declare(strict_types=1);

namespace Tests\Feature\Hardening;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;

/**
 * Phase 09 hardening lane: session cookie flags + production default.
 *
 * - A real tenant login page must set a host-only, HttpOnly, SameSite=Lax
 *   session cookie with no Domain attribute; the Secure flag follows the
 *   resolved session config.
 * - Blank (shipped) SESSION_SECURE_COOKIE resolves to Secure in production
 *   and to plain HTTP locally; production is ALWAYS Secure, even when the
 *   env explicitly says false (documented fail-closed choice: a
 *   misconfigured env must never leak session cookies over plaintext).
 *   The blank/production matrix is resolved by booting the REAL
 *   application config in an isolated process — never by re-implementing
 *   the config logic in the test.
 */
class SessionCookieTest extends TestCase
{
    use MakesTenantRequests {
        setUp as private setUpTenantRequests;
    }

    protected function setUp(): void
    {
        $this->setUpTenantRequests();
    }

    public function test_session_cookie_is_host_only_http_only_and_lax(): void
    {
        $this->makeBusiness('acme');

        $response = $this->get($this->tenantHost('acme', '/yonetim/giris'));
        $response->assertOk();

        $this->assertNull(config('session.domain'), 'Session cookies must stay host-only in every runtime.');

        $cookie = $this->sessionCookie($response->headers->getCookies());
        $this->assertNotNull($cookie, 'The tenant login page must set a session cookie.');

        $this->assertTrue($cookie->isHttpOnly(), 'Session cookie must be HttpOnly.');
        $this->assertSame('lax', strtolower((string) $cookie->getSameSite()), 'Session cookie must be SameSite=Lax.');
        $this->assertNull($cookie->getDomain(), 'Session cookie must not carry a Domain attribute.');
        $this->assertSame('/', $cookie->getPath());
        $this->assertSame(
            (bool) config('session.secure'),
            $cookie->isSecure(),
            'The Secure flag must follow the resolved session config.'
        );
    }

    public function test_session_cookie_secure_flag_follows_config_when_production_default_kicks_in(): void
    {
        $this->makeBusiness('acme');

        // Simulates the resolved production default (session.secure true):
        // the real response must then carry the Secure attribute.
        config(['session.secure' => true]);

        $response = $this->get($this->tenantHost('acme', '/yonetim/giris'));
        $response->assertOk();

        $cookie = $this->sessionCookie($response->headers->getCookies());
        $this->assertNotNull($cookie, 'The tenant login page must set a session cookie.');
        $this->assertTrue($cookie->isSecure(), 'Session cookie must be Secure when the resolved config says so.');
        $this->assertTrue($cookie->isHttpOnly(), 'Session cookie must stay HttpOnly.');
        $this->assertNull($cookie->getDomain(), 'Session cookie must not carry a Domain attribute.');
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function secureCookieCases(): array
    {
        return [
            // Shipped blank default: Secure in production, plain locally.
            'blank in production is Secure' => ['production', '', true],
            // Documented fail-closed choice: production stays Secure even
            // when the env explicitly disables it.
            'explicit false in production is still Secure' => ['production', 'false', true],
            'explicit 0 in production is still Secure' => ['production', '0', true],
            'blank locally is plain HTTP' => ['local', '', false],
            'explicit true locally is Secure' => ['local', 'true', true],
            'explicit false locally is plain HTTP' => ['local', 'false', false],
            'explicit 0 locally is plain HTTP' => ['local', '0', false],
        ];
    }

    #[DataProvider('secureCookieCases')]
    public function test_blank_secure_cookie_env_defaults_resolve_in_real_config(
        string $appEnv,
        string $secureEnv,
        bool $expectedSecure
    ): void {
        $resolved = $this->resolveSecureInIsolatedProcess($appEnv, $secureEnv);

        $this->assertSame($appEnv, $resolved['env']);
        $this->assertSame(
            $expectedSecure,
            $resolved['secure'],
            "APP_ENV={$appEnv} SESSION_SECURE_COOKIE=[{$secureEnv}] must resolve secure=".var_export($expectedSecure, true).'.'
        );
    }

    /**
     * @param  array<int, Cookie>  $cookies
     */
    private function sessionCookie(array $cookies): ?Cookie
    {
        $name = (string) config('session.cookie');

        foreach ($cookies as $cookie) {
            if ($cookie->getName() === $name) {
                return $cookie;
            }
        }

        return null;
    }

    /**
     * Boot the real application in an isolated process with the given env
     * and read back the resolved session.secure value.
     *
     * @return array{secure: bool, env: string}
     */
    private function resolveSecureInIsolatedProcess(string $appEnv, string $secureEnv): array
    {
        $script = <<<'PHP'
<?php
declare(strict_types=1);
$basePath = getenv('HARDENING_BASE_PATH');
if (! is_string($basePath) || $basePath === '' || ! is_dir($basePath)) {
    fwrite(STDERR, "missing HARDENING_BASE_PATH\n");
    exit(2);
}
require $basePath.'/vendor/autoload.php';
$app = require $basePath.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
if (method_exists($kernel, 'bootstrap')) {
    $kernel->bootstrap();
}
echo json_encode([
    'secure' => (bool) $app['config']->get('session.secure'),
    'env' => $app->environment(),
]);
PHP;

        $dir = sys_get_temp_dir().'/opencode/hardening-session-'.bin2hex(random_bytes(6));
        mkdir($dir, 0777, true);

        try {
            file_put_contents($dir.'/probe.php', $script);

            $path = getenv('PATH');
            $env = [
                'PATH' => is_string($path) && $path !== '' ? $path : '/usr/bin:/bin',
                'APP_ENV' => $appEnv,
                'APP_DEBUG' => 'false',
                'APP_URL' => 'http://qrmenu.localhost:8000',
                'BASE_DOMAIN' => 'qrmenu.localhost',
                'APP_MAINTENANCE_DRIVER' => 'file',
                'BCRYPT_ROUNDS' => '4',
                'CACHE_STORE' => 'array',
                'DB_CONNECTION' => 'pgsql',
                'DB_HOST' => '127.0.0.1',
                'DB_PORT' => '55432',
                'DB_DATABASE' => 'qrmenu_test',
                'DB_USERNAME' => 'qrmenu',
                'DB_PASSWORD' => 'qrmenu',
                'DB_URL' => '',
                'MAIL_MAILER' => 'array',
                'QUEUE_CONNECTION' => 'sync',
                'SESSION_DRIVER' => 'array',
                'SESSION_SECURE_COOKIE' => $secureEnv,
                'PULSE_ENABLED' => 'false',
                'TELESCOPE_ENABLED' => 'false',
                'NIGHTWATCH_ENABLED' => 'false',
                'HARDENING_BASE_PATH' => base_path(),
            ];

            $pipes = [];
            $proc = proc_open([PHP_BINARY, $dir.'/probe.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
            $this->assertIsResource($proc, 'Could not spawn the session config probe.');

            $stdout = is_resource($pipes[1]) ? stream_get_contents($pipes[1]) : false;
            $stderr = is_resource($pipes[2]) ? stream_get_contents($pipes[2]) : false;

            foreach ($pipes as $pipe) {
                if (is_resource($pipe)) {
                    fclose($pipe);
                }
            }

            $exit = proc_close($proc);
            $this->assertSame(0, $exit, 'Session config probe failed: '.(string) $stderr);

            /** @var mixed $decoded */
            $decoded = json_decode((string) $stdout, true);
            $this->assertIsArray($decoded, 'Session config probe returned no JSON.');
            $this->assertArrayHasKey('secure', $decoded);
            $this->assertArrayHasKey('env', $decoded);
            $this->assertIsBool($decoded['secure']);
            $this->assertIsString($decoded['env']);

            return ['secure' => $decoded['secure'], 'env' => $decoded['env']];
        } finally {
            @unlink($dir.'/probe.php');
            @rmdir($dir);
        }
    }
}
