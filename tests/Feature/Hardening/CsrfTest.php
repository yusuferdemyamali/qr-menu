<?php

declare(strict_types=1);

namespace Tests\Feature\Hardening;

use Tests\TestCase;

/**
 * Phase 09 hardening lane: CSRF enforcement through the real middleware.
 *
 * Laravel bypasses CSRF for in-process unit tests (runningUnitTests), so
 * faking a 419 inside the test process would prove nothing. Instead this
 * test boots the real kernel in an isolated NON-testing process (real
 * middleware, real session, disposable qrmenu_test database only) and:
 *   - GET /kayit passes (reading verbs are unaffected),
 *   - POST /kayit without a token is rejected with 419,
 *   - POST /kayit with the real session token passes CSRF (422 from
 *     validation, never 419).
 */
class CsrfTest extends TestCase
{
    public function test_state_changing_requests_require_a_real_csrf_token(): void
    {
        $result = $this->runCsrfProbe();

        $this->assertSame(200, $result['get'], 'GET /kayit must pass CSRF (reading verb). Probe: '.$result['detail']);
        $this->assertSame(419, $result['bare_post'], 'POST /kayit without a token must be rejected with 419. Probe: '.$result['detail']);
        $this->assertNotSame(419, $result['token_post'], 'POST /kayit with a valid session token must pass CSRF. Probe: '.$result['detail']);
        $this->assertSame(422, $result['token_post'], 'Token POST with an empty payload must reach validation (422). Probe: '.$result['detail']);
    }

    /**
     * @return array{get: int, bare_post: int, token_post: int, detail: string}
     */
    private function runCsrfProbe(): array
    {
        $script = <<<'PHP'
<?php
declare(strict_types=1);
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

$fail = static function (string $reason) use (&$detail): never {
    echo json_encode(['get' => -1, 'bare_post' => -1, 'token_post' => -1, 'detail' => $reason]);
    exit(0);
};

$detail = '';
$basePath = getenv('HARDENING_BASE_PATH');
if (! is_string($basePath) || $basePath === '' || ! is_dir($basePath)) {
    $fail('missing HARDENING_BASE_PATH');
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
    $fail("refusing probe: database resolves to [{$connection}.{$dbName}], expected [pgsql.qrmenu_test]");
}
try {
    $actual = $app['db']->select('select current_database() as db');
    $actualDb = isset($actual[0]->db) ? (string) $actual[0]->db : '';
    if ($actualDb !== 'qrmenu_test') {
        $fail("refusing probe: current_database is [{$actualDb}]");
    }
} catch (Throwable $e) {
    $fail('refusing probe: could not confirm current_database ('.get_class($e).')');
}

$base = 'http://qrmenu.localhost:8000';

// 1. Reading verb passes through CSRF.
$get = Request::create($base.'/kayit', 'GET');
$res1 = $kernel->handle($get);
$getStatus = $res1->getStatusCode();

// Real session token + the ACTUAL encrypted session cookie value.
$token = null;
try {
    $token = $app['session']->token();
} catch (Throwable) {
    $token = null;
}
$cookieName = (string) $config->get('session.cookie');
$rawCookie = null;
foreach ($res1->headers->getCookies() as $cookie) {
    if ($cookie->getName() === $cookieName) {
        $rawCookie = $cookie->getValue();
    }
}
if (! is_string($rawCookie) || $rawCookie === '') {
    try {
        $rawCookie = $app['session']->getId();
    } catch (Throwable) {
        $rawCookie = null;
    }
}
$kernel->terminate($get, $res1);

// 2. State-changing verb without a token must 419. Fresh in-memory state
// first: the verdict must come from the middleware, never from a leaked
// previous session.
$app['auth']->forgetGuards();
$app['session']->flush();
$post = Request::create($base.'/kayit', 'POST');
$post->headers->set('Accept', 'application/json');
$res2 = $kernel->handle($post);
$bareStatus = $res2->getStatusCode();
$kernel->terminate($post, $res2);

// 3. Same verb with the real token + cookie must pass CSRF. The cookie
// travels in the real cookie bag (what StartSession reads) after the same
// state reset, so the session genuinely resumes instead of leaking.
$app['auth']->forgetGuards();
$app['session']->flush();
$jar = [];
if (is_string($rawCookie) && $rawCookie !== '') {
    $jar[$cookieName] = $rawCookie;
}
$post2 = Request::create($base.'/kayit', 'POST', ['_token' => is_string($token) ? $token : 'missing'], $jar);
$post2->headers->set('Accept', 'application/json');
if ($jar !== []) {
    $post2->headers->set('Cookie', $cookieName.'='.$rawCookie);
}
$res3 = $kernel->handle($post2);
$tokenStatus = $res3->getStatusCode();
$kernel->terminate($post2, $res3);

echo json_encode(['get' => $getStatus, 'bare_post' => $bareStatus, 'token_post' => $tokenStatus, 'detail' => 'ok']);
PHP;

        $dir = sys_get_temp_dir().'/opencode/hardening-csrf-'.bin2hex(random_bytes(6));
        mkdir($dir, 0777, true);

        try {
            file_put_contents($dir.'/probe.php', $script);

            $path = getenv('PATH');
            $env = [
                'PATH' => is_string($path) && $path !== '' ? $path : '/usr/bin:/bin',
                // NON-testing on purpose: only outside unit tests does the
                // real CSRF middleware enforce tokens.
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
                'HARDENING_BASE_PATH' => base_path(),
            ];

            $pipes = [];
            $proc = proc_open([PHP_BINARY, $dir.'/probe.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
            $this->assertIsResource($proc, 'Could not spawn the CSRF probe.');

            $stdout = is_resource($pipes[1]) ? stream_get_contents($pipes[1]) : false;
            $stderr = is_resource($pipes[2]) ? stream_get_contents($pipes[2]) : false;

            foreach ($pipes as $pipe) {
                if (is_resource($pipe)) {
                    fclose($pipe);
                }
            }

            $exit = proc_close($proc);
            $this->assertSame(0, $exit, 'CSRF probe process failed: '.(string) $stderr.' '.(string) $stdout);

            /** @var mixed $decoded */
            $decoded = json_decode((string) $stdout, true);
            $this->assertIsArray($decoded, 'CSRF probe returned no JSON: '.(string) $stdout.' '.(string) $stderr);

            foreach (['get', 'bare_post', 'token_post'] as $key) {
                $this->assertArrayHasKey($key, $decoded);
                $this->assertIsInt($decoded[$key], 'CSRF probe key '.$key.' is not an int.');
            }
            $this->assertArrayHasKey('detail', $decoded);
            $this->assertIsString($decoded['detail']);

            return [
                'get' => $decoded['get'],
                'bare_post' => $decoded['bare_post'],
                'token_post' => $decoded['token_post'],
                'detail' => $decoded['detail'],
            ];
        } finally {
            @unlink($dir.'/probe.php');
            @rmdir($dir);
        }
    }
}
