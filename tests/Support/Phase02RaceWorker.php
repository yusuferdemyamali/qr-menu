#!/usr/bin/env php
<?php

declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

/*
 * Phase 02 adversarial race worker (TEST-ONLY).
 *
 * Boots the real application kernel in an isolated OS process, then registers
 * a test-only Tenant::creating barrier so both racers pass validation BEFORE
 * either row is inserted, then POSTs one registration payload through the
 * full HTTP kernel. Result is written as JSON into the barrier directory for
 * the parent PHPUnit process to collect.
 *
 * Boot order matters: resolve the kernel and call bootstrap() FIRST, only
 * then register model listeners. Registering listeners on an unbootstrapped
 * app resolves container services too early.
 *
 * Environment (all set by the parent test via proc_open):
 *   PHASE02_BASE_PATH    absolute path to the Laravel application root
 *   PHASE02_BARRIER_DIR  shared barrier/result directory for this race
 *   PHASE02_WORKER_ID    "a" or "b" (also argv[1])
 *   PHASE02_PAYLOAD_JSON JSON object with the registration fields
 *   PHASE02_URL          absolute registration URL (root host + /kayit)
 * plus the standard non-secret testing defaults (APP_ENV=testing,
 * pgsql qrmenu_test on 127.0.0.1:55432, array mail/cache/session, sync queue).
 *
 * APP_ENV=testing keeps Laravel's own VerifyCsrfToken bypass for unit tests
 * active, so this synthetic kernel request needs no production CSRF change.
 *
 * Credential hygiene: the result file never carries request bodies. JSON
 * validation error messages are included (no passwords in those); anything
 * else is summarized as content-type + length only.
 */

$abort = static function (string $reason, int $code = 2): never {
    fwrite(STDERR, '[phase02-race-worker] '.$reason.PHP_EOL);
    exit($code);
};

$basePath = getenv('PHASE02_BASE_PATH');
$barrierDir = getenv('PHASE02_BARRIER_DIR');
$workerId = isset($argv[1]) && $argv[1] !== '' ? $argv[1] : getenv('PHASE02_WORKER_ID');
$payloadJson = getenv('PHASE02_PAYLOAD_JSON');
$url = getenv('PHASE02_URL');

if (! is_string($basePath) || $basePath === '' || ! is_dir($basePath)) {
    $abort('missing PHASE02_BASE_PATH');
}
if (! is_string($barrierDir) || $barrierDir === '' || ! is_dir($barrierDir)) {
    $abort('missing PHASE02_BARRIER_DIR');
}
if (! is_string($workerId) || ($workerId !== 'a' && $workerId !== 'b')) {
    $abort('missing PHASE02_WORKER_ID (expected "a" or "b")');
}
if (! is_string($payloadJson) || $payloadJson === '') {
    $abort('missing PHASE02_PAYLOAD_JSON');
}
if (! is_string($url) || $url === '') {
    $abort('missing PHASE02_URL');
}

/** @var mixed $decoded */
$decoded = json_decode($payloadJson, true);
if (! is_array($decoded)) {
    $abort('PHASE02_PAYLOAD_JSON is not a JSON object');
}
/** @var array<string, mixed> $payload */
$payload = $decoded;

$resultFile = rtrim($barrierDir, '/').'/result-'.$workerId.'.json';
$writeResult = static function (array $result) use ($resultFile): void {
    file_put_contents($resultFile, json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
};

require $basePath.'/vendor/autoload.php';

/** @var Application $app */
$app = require $basePath.'/bootstrap/app.php';

// Bootstrap the kernel FIRST so the container, config and connections are
// fully resolved before any model listener touches them.
$kernel = $app->make(Kernel::class);
if (method_exists($kernel, 'bootstrap')) {
    $kernel->bootstrap();
}

// Worker-side guard: never touch the database unless this process really
// resolved testing / pgsql / qrmenu_test with an empty DB_URL, confirmed by
// the server itself (current_database), not just config values.
$guardReason = null;
if ($app->environment() !== 'testing') {
    $guardReason = 'APP_ENV is ['.$app->environment().'], expected [testing]';
}
$config = $app['config'];
$connection = is_object($config) ? (string) $config->get('database.default') : '';
$dbName = is_object($config) ? (string) $config->get("database.connections.{$connection}.database") : '';
$dbUrl = is_object($config) ? $config->get('database.connections.pgsql.url') : null;
if ($guardReason === null && $connection !== 'pgsql') {
    $guardReason = "database.default is [{$connection}], expected [pgsql]";
}
if ($guardReason === null && $dbName !== 'qrmenu_test') {
    $guardReason = "resolved database is [{$dbName}], expected [qrmenu_test]";
}
if ($guardReason === null && $dbUrl !== null && $dbUrl !== '' && $dbUrl !== false) {
    $guardReason = 'DB_URL is set and may resolve another database';
}
if ($guardReason === null) {
    try {
        $actual = $app['db']->select('select current_database() as db');
        $actualDb = isset($actual[0]->db) ? (string) $actual[0]->db : '';
        if ($actualDb !== 'qrmenu_test') {
            $guardReason = "current_database is [{$actualDb}], expected [qrmenu_test]";
        }
    } catch (Throwable $e) {
        $guardReason = 'could not confirm current_database ('.get_class($e).')';
    }
}
if ($guardReason !== null) {
    $writeResult(['outcome' => 'guard-failed', 'reason' => $guardReason]);
    exit(4);
}

$tenantClass = 'App\\Modules\\Tenancy\\Models\\Tenant';
if (! class_exists($tenantClass)) {
    $writeResult(['outcome' => 'no-tenant-model']);
    exit(3);
}

/*
 * Test-only barrier: signal readiness, then wait (bounded 20s) until BOTH
 * racers have passed validation and reached the creating event. This forces
 * a genuine DB-level unique race instead of a sequential duplicate check.
 * A timeout is a hard failure, never a silent pass-through: proceeding alone
 * would turn the race into a sequential check and fake the result.
 */
/** @var class-string<Model> $tenantClass */
$tenantClass::creating(static function () use ($barrierDir, $workerId): void {
    @file_put_contents(rtrim($barrierDir, '/').'/ready-'.$workerId, $workerId);
    $deadline = microtime(true) + 20.0;
    while (microtime(true) < $deadline) {
        if (file_exists(rtrim($barrierDir, '/').'/ready-a') && file_exists(rtrim($barrierDir, '/').'/ready-b')) {
            return;
        }
        usleep(50000);
    }
    throw new RuntimeException('phase02-barrier-timeout: both racers never reached Tenant::creating together');
});

$request = Request::create($url, 'POST', $payload);
$request->headers->set('Accept', 'application/json');

try {
    $response = $kernel->handle($request);
    $status = $response->getStatusCode();
    $contentType = (string) $response->headers->get('Content-Type', '');
    $rawBody = (string) $response->getContent();
    $kernel->terminate($request, $response);

    $result = [
        'outcome' => 'responded',
        'status' => $status,
        'location' => $response->headers->get('Location'),
        'content_type' => mb_substr($contentType, 0, 120),
        'body_length' => strlen($rawBody),
    ];
    if (str_contains(strtolower($contentType), 'json')) {
        /** @var mixed $bodyDecoded */
        $bodyDecoded = json_decode($rawBody, true);
        if (is_array($bodyDecoded)) {
            /** @var mixed $errors */
            $errors = $bodyDecoded['errors'] ?? null;
            $result['error_keys'] = is_array($errors) ? array_keys($errors) : [];
            $messages = [];
            if (is_array($errors)) {
                foreach (array_slice($errors, 0, 10) as $field => $fieldErrors) {
                    $messages[(string) $field] = mb_substr(is_array($fieldErrors) ? implode(' ', $fieldErrors) : (string) $fieldErrors, 0, 300);
                }
            }
            $result['error_messages'] = $messages;
        }
    }
    $writeResult($result);
} catch (Throwable $e) {
    $writeResult(['outcome' => 'exception', 'exception' => get_class($e), 'message' => mb_substr($e->getMessage(), 0, 200)]);
}

exit(0);
