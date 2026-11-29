<?php

declare(strict_types=1);

namespace Tests\Feature\Hardening;

use Tests\TestCase;

/**
 * Phase 09 hardening lane: trusted-proxy kernel plumbing.
 *
 * Boots the real kernel in an isolated NON-testing process with
 * TRUSTED_PROXIES set, REMOTE_ADDR controlled per request, and
 * X-Forwarded-Host / X-Forwarded-Proto headers present. The probe creates
 * its own disposable tenant (visible to itself outside the parent
 * RefreshDatabase transaction) and cleans it up before exiting.
 *
 * - Behind the trusted proxy, the forwarded host is authoritative: the
 *   tenant resolves, the menu and login routes agree on it, and the
 *   forwarded proto marks the request secure.
 * - From an untrusted address the same headers are ignored (unknown
 *   direct host 404s; a spoofed host never hijacks the real tenant).
 *
 * This exercises the real middleware order (TrustProxies must precede
 * ResolveTenantHost — see bootstrap/app.php), not just Symfony statics.
 */
class TrustedProxyKernelTest extends TestCase
{
    public function test_forwarded_headers_are_honored_only_from_the_trusted_proxy(): void
    {
        $token = strtolower(substr(bin2hex(random_bytes(6)), 0, 12));
        $slug = 'hpx-'.$token;
        $name = 'Hardening Proxy '.$token;
        $host = $slug.'.qrmenu.localhost';

        $data = $this->runProxyProbe($slug, $name);

        $this->assertTrue($data['ok'], 'Proxy probe setup failed: '.$data['detail']);
        $this->assertTrue($data['cleanup'], 'Proxy probe did not clean up its tenant: '.$data['detail']);

        $trusted = $this->probeCase($data, 'trusted');
        $this->assertSame(200, $trusted['menu'], 'Trusted proxy: menu must resolve the forwarded tenant. '.$data['detail']);
        $this->assertSame($host, $trusted['host'], 'Trusted proxy: forwarded host must be authoritative. '.$data['detail']);
        $this->assertTrue($trusted['secure'], 'Trusted proxy: forwarded proto https must mark the request secure. '.$data['detail']);
        $this->assertTrue($trusted['body'], 'Trusted proxy: menu body must belong to the forwarded tenant. '.$data['detail']);
        $this->assertSame(200, $trusted['login'], 'Trusted proxy: login route must agree on the forwarded tenant. '.$data['detail']);

        $untrusted = $this->probeCase($data, 'untrusted');
        $this->assertSame(404, $untrusted['menu'], 'Untrusted source: forwarded host must be ignored (unknown direct host 404s). '.$data['detail']);
        $this->assertSame('origin.internal', $untrusted['host'], 'Untrusted source: direct host must stay authoritative. '.$data['detail']);
        $this->assertFalse($untrusted['secure'], 'Untrusted source: forwarded proto must be ignored. '.$data['detail']);

        $spoof = $this->probeCase($data, 'spoof');
        $this->assertSame(200, $spoof['menu'], 'Spoofed host from untrusted source must not break the real tenant. '.$data['detail']);
        $this->assertSame($host, $spoof['host'], 'Spoofed host from untrusted source must be ignored. '.$data['detail']);
        $this->assertFalse($spoof['secure'], 'Spoofed proto from untrusted source must be ignored. '.$data['detail']);
        $this->assertTrue($spoof['body'], 'Spoofed request must still serve the real tenant content. '.$data['detail']);
    }

    /**
     * @return array{ok: bool, cleanup: bool, detail: string, trusted: mixed, untrusted: mixed, spoof: mixed}
     */
    private function runProxyProbe(string $slug, string $name): array
    {
        $script = <<<'PHP'
<?php
declare(strict_types=1);
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

$out = ['ok' => false, 'cleanup' => false, 'detail' => '', 'trusted' => null, 'untrusted' => null, 'spoof' => null];
$done = static function (array $out): never {
    echo json_encode($out);
    exit(0);
};

$basePath = getenv('HARDENING_BASE_PATH');
$slug = getenv('HARDENING_SLUG');
$tenantName = getenv('HARDENING_NAME');
if (! is_string($basePath) || $basePath === '' || ! is_dir($basePath)
    || ! is_string($slug) || $slug === '' || ! str_starts_with($slug, 'hpx-')
    || ! is_string($tenantName) || $tenantName === '') {
    $out['detail'] = 'missing probe env';
    $done($out);
}
require $basePath.'/vendor/autoload.php';
$app = require $basePath.'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
if (method_exists($kernel, 'bootstrap')) {
    $kernel->bootstrap();
}

// Guard: this probe must only ever resolve the disposable test database.
$config = $app['config'];
$connection = (string) $config->get('database.default');
$dbName = (string) $config->get("database.connections.{$connection}.database");
if ($connection !== 'pgsql' || $dbName !== 'qrmenu_test') {
    $out['detail'] = "refusing probe: database resolves to [{$connection}.{$dbName}]";
    $done($out);
}
try {
    $actual = $app['db']->select('select current_database() as db');
    $actualDb = isset($actual[0]->db) ? (string) $actual[0]->db : '';
    if ($actualDb !== 'qrmenu_test') {
        $out['detail'] = "refusing probe: current_database is [{$actualDb}]";
        $done($out);
    }
} catch (Throwable $e) {
    $out['detail'] = 'refusing probe: could not confirm current_database ('.get_class($e).')';
    $done($out);
}

try {
    $tenant = Tenant::factory()->create(['slug' => $slug, 'name' => $tenantName]);
} catch (Throwable $e) {
    $out['detail'] = 'fixture failed: '.get_class($e).': '.mb_substr($e->getMessage(), 0, 200);
    $done($out);
}

$tenantHost = $slug.'.qrmenu.localhost';
$trustedRemote = '10.9.9.9';
$untrustedRemote = '203.0.113.7';

$make = static function (string $host, string $remote, ?string $xfh, ?string $xfp, string $uri = '/'): Request {
    $server = ['REMOTE_ADDR' => $remote, 'HTTP_HOST' => $host];
    if ($xfh !== null) {
        $server['HTTP_X_FORWARDED_HOST'] = $xfh;
    }
    if ($xfp !== null) {
        $server['HTTP_X_FORWARDED_PROTO'] = $xfp;
    }

    return Request::create('http://'.$host.$uri, 'GET', [], [], [], $server);
};

$run = static function (Request $request) use ($kernel, $tenantName): array {
    $response = $kernel->handle($request);
    $result = [
        'menu' => $response->getStatusCode(),
        'host' => $request->getHost(),
        'secure' => $request->isSecure(),
        'body' => str_contains((string) $response->getContent(), $tenantName),
        'login' => -1,
    ];
    $kernel->terminate($request, $response);

    return $result;
};

try {
    // Behind the operator-trusted proxy: forwarded host + proto win.
    $trusted = $run($make('origin.internal', $trustedRemote, $tenantHost, 'https', '/'));
    $loginRequest = $make('origin.internal', $trustedRemote, $tenantHost, 'https', '/yonetim/giris');
    $loginResponse = $kernel->handle($loginRequest);
    $trusted['login'] = $loginResponse->getStatusCode();
    $kernel->terminate($loginRequest, $loginResponse);

    // Same headers from an untrusted address: ignored, unknown host 404s.
    $untrusted = $run($make('origin.internal', $untrustedRemote, $tenantHost, 'https', '/'));

    // Spoofed host+proto from an untrusted address: real tenant unaffected.
    $spoof = $run($make($tenantHost, $untrustedRemote, 'evil.qrmenu.localhost', 'http', '/'));

    $out['trusted'] = $trusted;
    $out['untrusted'] = $untrusted;
    $out['spoof'] = $spoof;
    $out['ok'] = true;
} catch (Throwable $e) {
    $out['detail'] = 'request failed: '.get_class($e).': '.mb_substr($e->getMessage(), 0, 300);
} finally {
    try {
        $deleted = Tenant::query()->where('slug', $slug)->where('slug', 'like', 'hpx-%')->delete();
        $out['cleanup'] = $deleted > 0 && Tenant::query()->where('slug', $slug)->count() === 0;
        if (! $out['cleanup'] && $out['detail'] === '') {
            $out['detail'] = 'cleanup failed';
        }
    } catch (Throwable $e) {
        if ($out['detail'] === '') {
            $out['detail'] = 'cleanup failed: '.get_class($e);
        }
    }
}
$done($out);
PHP;

        $dir = sys_get_temp_dir().'/opencode/hardening-proxy-'.bin2hex(random_bytes(6));
        mkdir($dir, 0777, true);

        try {
            file_put_contents($dir.'/probe.php', $script);

            $path = getenv('PATH');
            $env = [
                'PATH' => is_string($path) && $path !== '' ? $path : '/usr/bin:/bin',
                // NON-testing on purpose: the real middleware stack (trust,
                // tenant resolution, routing) only runs outside unit tests.
                'APP_ENV' => 'local',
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
                'PULSE_ENABLED' => 'false',
                'TELESCOPE_ENABLED' => 'false',
                'NIGHTWATCH_ENABLED' => 'false',
                // The only trusted proxy: the probe's trusted REMOTE_ADDR.
                'TRUSTED_PROXIES' => '10.9.9.9',
                'HARDENING_BASE_PATH' => base_path(),
                'HARDENING_SLUG' => $slug,
                'HARDENING_NAME' => $name,
            ];

            $pipes = [];
            $proc = proc_open([PHP_BINARY, $dir.'/probe.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
            $this->assertIsResource($proc, 'Could not spawn the proxy probe.');

            $stdout = is_resource($pipes[1]) ? stream_get_contents($pipes[1]) : false;
            $stderr = is_resource($pipes[2]) ? stream_get_contents($pipes[2]) : false;

            foreach ($pipes as $pipe) {
                if (is_resource($pipe)) {
                    fclose($pipe);
                }
            }

            $exit = proc_close($proc);
            $this->assertSame(0, $exit, 'Proxy probe process failed: '.(string) $stderr.' '.(string) $stdout);

            /** @var mixed $decoded */
            $decoded = json_decode((string) $stdout, true);
            $this->assertIsArray($decoded, 'Proxy probe returned no JSON: '.(string) $stdout.' '.(string) $stderr);

            foreach (['ok', 'cleanup'] as $flag) {
                $this->assertArrayHasKey($flag, $decoded);
                $this->assertIsBool($decoded[$flag]);
            }
            $this->assertArrayHasKey('detail', $decoded);
            $this->assertIsString($decoded['detail']);

            return [
                'ok' => $decoded['ok'],
                'cleanup' => $decoded['cleanup'],
                'detail' => $decoded['detail'],
                'trusted' => $decoded['trusted'] ?? null,
                'untrusted' => $decoded['untrusted'] ?? null,
                'spoof' => $decoded['spoof'] ?? null,
            ];
        } finally {
            @unlink($dir.'/probe.php');
            @rmdir($dir);
        }
    }

    /**
     * @param  array{ok: bool, cleanup: bool, detail: string, trusted: mixed, untrusted: mixed, spoof: mixed}  $data
     * @return array{menu: int, host: string, secure: bool, body: bool, login: int}
     */
    private function probeCase(array $data, string $key): array
    {
        $case = $data[$key] ?? null;
        $this->assertIsArray($case, "Proxy probe case [{$key}] is missing.");

        $this->assertArrayHasKey('menu', $case);
        $this->assertIsInt($case['menu']);
        $this->assertArrayHasKey('host', $case);
        $this->assertIsString($case['host']);
        $this->assertArrayHasKey('secure', $case);
        $this->assertIsBool($case['secure']);
        $this->assertArrayHasKey('body', $case);
        $this->assertIsBool($case['body']);

        $login = $case['login'] ?? -1;
        $this->assertIsInt($login);

        return [
            'menu' => $case['menu'],
            'host' => $case['host'],
            'secure' => $case['secure'],
            'body' => $case['body'],
            'login' => $login,
        ];
    }
}
