#!/usr/bin/env php
<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\Product;
use App\Modules\Subscriptions\Actions\ActivateSubscription;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/*
 * Menu quota race worker (TEST-ONLY, Faz 10.2 MENU lane).
 *
 * Boots the real application kernel in an isolated OS process. Worker "a"
 * builds the shared fixture (tenant + owner + standard subscription +
 * category + 74 products, all committed on its own connection), then both
 * workers synchronize on ready files and POST one product each through the
 * full HTTP kernel as the owner. At 74 existing rows exactly one create may
 * win (303); the loser must see 422 QUOTA_EXCEEDED.
 *
 * Environment (all set by the parent test via proc_open):
 *   MENU_QUOTA_BASE_PATH  absolute path to the Laravel application root
 *   MENU_QUOTA_BARRIER_DIR shared barrier/result directory for this race
 *   MENU_QUOTA_WORKER_ID   "a" or "b" (also argv[1])
 *   MENU_QUOTA_SLUG        shared tenant slug for this race
 * plus the standard non-secret testing defaults (APP_ENV=testing,
 * pgsql qrmenu_test on 127.0.0.1:55432, array mail/cache/session, sync queue).
 */

$abort = static function (string $reason, int $code = 2): never {
    fwrite(STDERR, '[menu-quota-race-worker] '.$reason.PHP_EOL);
    exit($code);
};

$basePath = getenv('MENU_QUOTA_BASE_PATH');
$barrierDir = getenv('MENU_QUOTA_BARRIER_DIR');
$workerId = isset($argv[1]) && $argv[1] !== '' ? $argv[1] : getenv('MENU_QUOTA_WORKER_ID');
$slug = getenv('MENU_QUOTA_SLUG');

if (! is_string($basePath) || $basePath === '' || ! is_dir($basePath)) {
    $abort('missing MENU_QUOTA_BASE_PATH');
}
if (! is_string($barrierDir) || $barrierDir === '' || ! is_dir($barrierDir)) {
    $abort('missing MENU_QUOTA_BARRIER_DIR');
}
if (! is_string($workerId) || ($workerId !== 'a' && $workerId !== 'b')) {
    $abort('missing MENU_QUOTA_WORKER_ID (expected "a" or "b")');
}
if (! is_string($slug) || $slug === '') {
    $abort('missing MENU_QUOTA_SLUG');
}

$setupFile = rtrim($barrierDir, '/').'/setup.json';
$resultFile = rtrim($barrierDir, '/').'/result-'.$workerId.'.json';
$writeResult = static function (array $result) use ($resultFile): void {
    file_put_contents($resultFile, json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
};

require $basePath.'/vendor/autoload.php';

/** @var Application $app */
$app = require $basePath.'/bootstrap/app.php';

// Bootstrap the kernel FIRST so the container, config and connections are
// fully resolved before any test request touches them.
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

// Worker-side guard: never touch the database unless this process really
// resolved testing / pgsql / qrmenu_test with an empty DB_URL, confirmed by
// the server itself (current_database), not just config values.
$guardReason = null;
if ($app->environment() !== 'testing') {
    $guardReason = 'APP_ENV is ['.$app->environment().'], expected [testing]';
}
$config = $app['config'];
$connection = (string) $config->get('database.default');
$dbName = (string) $config->get("database.connections.{$connection}.database");
$dbUrl = $config->get('database.connections.pgsql.url');
if ($guardReason === null && $connection !== 'pgsql') {
    $guardReason = "database.default is [{$connection}], expected [pgsql]";
}
if ($guardReason === null && $dbName !== 'qrmenu_test' && ! str_starts_with($dbName, 'qrmenu_test_')) {
    $guardReason = "resolved database is [{$dbName}], expected [qrmenu_test|qrmenu_test_*]";
}
if ($guardReason === null && $dbUrl !== null && $dbUrl !== '' && $dbUrl !== false) {
    $guardReason = 'DB_URL is set and may resolve another database';
}
if ($guardReason === null) {
    try {
        $actual = $app['db']->select('select current_database() as db');
        $actualDb = isset($actual[0]->db) ? (string) $actual[0]->db : '';
        if ($actualDb !== 'qrmenu_test' && ! str_starts_with($actualDb, 'qrmenu_test_')) {
            $guardReason = "current_database is [{$actualDb}], expected [qrmenu_test|qrmenu_test_*]";
        }
    } catch (Throwable $e) {
        $guardReason = 'could not confirm current_database ('.get_class($e).')';
    }
}
if ($guardReason !== null) {
    $writeResult(['outcome' => 'guard-failed', 'reason' => $guardReason]);
    exit(4);
}

if (! str_starts_with($slug, 'menuq-')) {
    $writeResult(['outcome' => 'guard-failed', 'reason' => 'slug is not a race fixture']);
    exit(4);
}

config(['subscription.activation_mode' => 'simulated']);
config(['subscriptions.legacy_cutoff' => null]);

$waitFor = static function (string $file, float $timeoutSeconds, string $label) use ($abort): void {
    $deadline = microtime(true) + $timeoutSeconds;
    while (microtime(true) < $deadline) {
        if (file_exists($file)) {
            return;
        }
        usleep(50000);
    }
    $abort('timeout waiting for '.$label);
};

try {
    if ($workerId === 'a') {
        $tenant = Tenant::factory()->create(['slug' => $slug]);
        $owner = User::factory()->create([
            'tenant_id' => $tenant->getKey(),
            'email' => 'owner@'.$slug.'.test',
        ]);
        app(ActivateSubscription::class)->handle($tenant->fresh(), 'standard-monthly');

        $tenant->fresh()->makeCurrent();
        try {
            $category = Category::query()->create(['name' => 'Yarış Kategorisi']);
            for ($i = 0; $i < 74; $i++) {
                Product::query()->create([
                    'category_id' => $category->getKey(),
                    'name' => 'Yarış Ürünü '.$i,
                    'price' => '10.00',
                ]);
            }
        } finally {
            Tenant::forgetCurrent();
        }

        file_put_contents($setupFile, json_encode([
            'tenant_id' => $tenant->getKey(),
            'owner_id' => $owner->getKey(),
            'category_id' => $category->getKey(),
        ]));
    } else {
        $waitFor($setupFile, 60.0, 'setup.json');
    }

    /** @var mixed $setupDecoded */
    $setupDecoded = json_decode((string) file_get_contents($setupFile), true);
    if (! is_array($setupDecoded)) {
        $abort('setup.json is not a JSON object');
    }
    /** @var array{tenant_id: int, owner_id: int, category_id: int} $setup */
    $setup = $setupDecoded;

    @file_put_contents(rtrim($barrierDir, '/').'/ready-'.$workerId, $workerId);

    // Both racers must be armed before either one fires; otherwise this
    // degrades into a sequential check and fakes the result.
    $waitFor(rtrim($barrierDir, '/').'/ready-a', 30.0, 'ready-a');
    $waitFor(rtrim($barrierDir, '/').'/ready-b', 30.0, 'ready-b');

    $owner = User::query()->findOrFail((int) $setup['owner_id']);

    $url = 'http://'.$slug.'.qrmenu.localhost/yonetim/menu/urunler';
    $request = Request::create($url, 'POST', [
        'category_id' => (int) $setup['category_id'],
        'name' => 'Yarış Kazananı '.$workerId,
        'price' => '10.00',
    ]);
    $request->headers->set('Accept', 'application/json');

    // Bind the request first: the session guard resolves its request from
    // the container, which is empty in this bare worker process.
    $app->instance('request', $request);
    Auth::guard('web')->setUser($owner);

    $response = $kernel->handle($request);
    $status = $response->getStatusCode();
    $rawBody = (string) $response->getContent();
    $kernel->terminate($request, $response);

    $result = [
        'outcome' => 'responded',
        'status' => $status,
        'location' => $response->headers->get('Location'),
        'body_length' => strlen($rawBody),
    ];

    /** @var mixed $bodyDecoded */
    $bodyDecoded = json_decode($rawBody, true);
    if (is_array($bodyDecoded)) {
        $result['code'] = $bodyDecoded['code'] ?? null;
        $result['message'] = isset($bodyDecoded['message']) && is_string($bodyDecoded['message'])
            ? mb_substr($bodyDecoded['message'], 0, 200)
            : null;
    }

    $writeResult($result);
} catch (Throwable $e) {
    $writeResult(['outcome' => 'exception', 'exception' => get_class($e), 'message' => mb_substr($e->getMessage(), 0, 200)]);
}

exit(0);
