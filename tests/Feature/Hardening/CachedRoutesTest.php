<?php

declare(strict_types=1);

namespace Tests\Feature\Hardening;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * Phase 09 hardening lane: route-cache binding regression.
 *
 * Production showed cached routes 404 every tenant-bound endpoint while the
 * same requests 200'd uncached (and 404'd again after recaching): explicit
 * Route::bind closures registered in routes/tenant.php never execute when
 * the route table is cached, so controllers received the raw ID string and
 * aborted 404. Bindings now live in AppServiceProvider::boot, which always
 * runs.
 *
 * This test proves the fix through two isolated subprocesses sharing one
 * temporary APP_ROUTES_CACHE file (the repo default bootstrap/cache is
 * snapshotted and must stay untouched):
 *   1. seed+cache: creates committed hpc-* fixtures on the disposable TEST
 *      database only, then runs the real `route:cache` into the temp file.
 *   2. requests: boots a FRESH app against that cache file (route source
 *      never executes there — bindings can only come from the provider)
 *      and exercises public media, owner reads/mutations and foreign-ID
 *      denials through the real kernel.
 *
 * Storage isolation: NEITHER probe may touch the shared repo storage.
 * Both receive HARDENING_STORAGE_PATH (a per-run temp dir) and pin the
 * application storage root to it via Application::useStoragePath BEFORE
 * any bootstrap/config load, verifying the resolved local disk root
 * before any Storage operation. All fixture cleanup stays under that
 * temporary root; the parent removes the whole temp dir afterwards
 * through a narrowly guarded helper.
 */
class CachedRoutesTest extends TestCase
{
    public function test_tenant_bindings_survive_route_cache(): void
    {
        $token = strtolower(substr(bin2hex(random_bytes(6)), 0, 12));
        $dir = sys_get_temp_dir().'/opencode/hpc-'.$token;
        mkdir($dir, 0777, true);

        $cacheBefore = $this->bootstrapCacheListing();
        $storageBefore = $this->repoStorageTenantsListing();

        try {
            $cacheFile = $dir.'/routes.php';

            $seeded = $this->runSeedCacheProbe($dir, $token, $cacheFile);
            $this->assertTrue($seeded['ok'], 'Seed+cache probe failed: '.$seeded['detail']);
            $this->assertFileExists($cacheFile);

            $result = $this->runCachedRequestProbe($dir, $token, $cacheFile);
            $this->assertTrue($result['ok'], 'Cached request probe failed: '.$result['detail']);
            $this->assertTrue($result['cleanup'], 'Cached request probe did not clean up: '.$result['detail']);

            $cache = $this->probeCase($result, 'cache');
            $this->assertTrue($cache['cached'], 'Fresh boot must load the temp route cache: '.$result['detail']);
            $this->assertTrue($cache['path_match'], 'Route cache path must be the temp file: '.$result['detail']);

            $pub = $this->probeCase($result, 'pub');
            $this->assertSame(200, $pub['prodA'], 'Cached public product media must 200: '.$result['detail']);
            $this->assertTrue($pub['prodBytes'], 'Cached public product bytes must match the fixture: '.$result['detail']);
            $this->assertSame(404, $pub['foreignProd'], 'Foreign product media must 404 under cache: '.$result['detail']);
            $this->assertSame(200, $pub['blockPub'], 'Cached public block media must 200: '.$result['detail']);
            $this->assertTrue($pub['blockBytes'], 'Cached public block bytes must match the fixture: '.$result['detail']);
            $this->assertSame(404, $pub['foreignBlock'], 'Foreign block media must 404 under cache: '.$result['detail']);

            $owner = $this->probeCase($result, 'owner');
            $this->assertSame(302, $owner['loginA'], 'Cached tenant login must redirect: '.$result['detail']);
            foreach (['catRead', 'prodRead', 'pageRead', 'blockImg'] as $key) {
                $this->assertSame(200, $owner[$key], "Cached owner read [{$key}] must 200: ".$result['detail']);
            }
            $this->assertTrue($owner['blockImgBytes'], 'Cached owner block bytes must match: '.$result['detail']);
            foreach (['catPatch', 'prodPatch', 'pagePatch', 'blockPatch'] as $key) {
                $this->assertSame(303, $owner[$key], "Cached owner mutation [{$key}] must redirect: ".$result['detail']);
            }
            foreach (['catChanged', 'prodChanged', 'pageChanged', 'blockChanged'] as $key) {
                $this->assertTrue($owner[$key], "Cached owner mutation [{$key}] must persist: ".$result['detail']);
            }
            $this->assertSame(302, $owner['loginB'], 'Tenant B login must 302: '.$result['detail']);
            foreach (['foreignProdRead', 'foreignProdPatch', 'foreignPageRead', 'foreignBlockImg'] as $key) {
                $this->assertSame(404, $owner[$key], "Foreign ID [{$key}] must be denied under cache: ".$result['detail']);
            }
        } finally {
            $this->removeHardeningDir($dir);
            $this->assertSame($cacheBefore, $this->bootstrapCacheListing(), 'Repo bootstrap/cache must stay untouched.');
            $this->assertSame($storageBefore, $this->repoStorageTenantsListing(), 'Repo storage must stay untouched.');
        }
    }

    /**
     * Recursively remove ONLY a directory inside the isolated harness root
     * (sys temp + opencode/hpc- prefix). Anything else is a hard failure,
     * never a silent skip — this helper must never endanger repo storage.
     */
    private function removeHardeningDir(string $dir): void
    {
        $harnessRoot = rtrim((string) sys_get_temp_dir(), '/').'/opencode/hpc-';

        if (! str_starts_with($dir, $harnessRoot)) {
            $this->fail('Refusing to remove directory outside the isolated harness root.');
        }

        if (! is_dir($dir)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $file) {
            if ($file->isDir()) {
                @rmdir($file->getPathname());
            } else {
                @unlink($file->getPathname());
            }
        }

        @rmdir($dir);
    }

    /**
     * @return list<string>
     */
    private function bootstrapCacheListing(): array
    {
        $files = glob(base_path('bootstrap/cache').'/*');

        if (! is_array($files)) {
            return [];
        }

        $names = [];

        foreach ($files as $file) {
            $names[] = basename($file);
        }

        sort($names);

        return $names;
    }

    /**
     * Tenant directory names under the shared repo storage root — snapshotted
     * so the test can prove its fixture files never landed there.
     *
     * @return list<string>
     */
    private function repoStorageTenantsListing(): array
    {
        $files = glob(storage_path('app/private/tenants').'/*');

        if (! is_array($files)) {
            return [];
        }

        $names = [];

        foreach ($files as $file) {
            $names[] = basename($file);
        }

        sort($names);

        return $names;
    }

    /**
     * @return array{ok: bool, detail: string}
     */
    private function runSeedCacheProbe(string $dir, string $token, string $cacheFile): array
    {
        $script = <<<'PHP'
<?php
declare(strict_types=1);
use App\Models\User;
use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\Product;
use App\Modules\Pages\Models\Page;
use App\Modules\Pages\Models\PageBlock;
use App\Modules\Subscriptions\Actions\ActivateSubscription;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

$out = ['ok' => false, 'detail' => ''];
$done = static function (array $out): never {
    echo json_encode($out);
    exit(0);
};

$basePath = getenv('HARDENING_BASE_PATH');
$token = getenv('HARDENING_TOKEN');
if (! is_string($basePath) || $basePath === '' || ! is_dir($basePath)
    || ! is_string($token) || $token === '' || ! preg_match('/^[0-9a-f]{12}$/', $token)) {
    $out['detail'] = 'missing probe env';
    $done($out);
}
require $basePath.'/vendor/autoload.php';
$app = require $basePath.'/bootstrap/app.php';

// Storage isolation: pin the storage root to the per-run temp dir BEFORE
// any bootstrap/config load. Never the shared repo storage — a fixture
// cleanup on an overlapping tenant id must be unable to touch dev files.
$storageRoot = getenv('HARDENING_STORAGE_PATH');
$harnessRoot = rtrim(sys_get_temp_dir(), '/').'/opencode/hpc-';
if (! is_string($storageRoot) || $storageRoot === ''
    || ! str_starts_with($storageRoot, $harnessRoot)
    || str_starts_with($storageRoot, $basePath)) {
    $out['detail'] = 'refusing probe: unsafe storage root';
    $done($out);
}
foreach (['', '/app/private', '/framework/cache', '/framework/sessions', '/framework/views', '/logs'] as $sub) {
    if (! is_dir($storageRoot.$sub) && ! mkdir($storageRoot.$sub, 0777, true)) {
        $out['detail'] = 'refusing probe: cannot prepare isolated storage';
        $done($out);
    }
}
$app->useStoragePath($storageRoot);
$app->make(Kernel::class)->bootstrap();

// Verify the pin took effect before ANY Storage operation.
$localRoot = (string) $app['config']->get('filesystems.disks.local.root');
if (! str_starts_with($app->storagePath(), $storageRoot) || ! str_starts_with($localRoot, $storageRoot)) {
    $out['detail'] = 'refusing probe: local disk escapes the isolated storage root';
    $done($out);
}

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
    $makeTenant = static function (string $slug, string $name, string $email) use ($token): array {
        $tenant = Tenant::query()->create([
            'name' => $name,
            'slug' => $slug,
            'theme_key' => 'minimal',
            'theme_settings' => [],
            'is_active' => true,
        ]);
        $owner = new User;
        $owner->forceFill([
            'tenant_id' => $tenant->getKey(),
            'name' => 'Hpc Owner',
            'email' => $email,
            'password' => 'hpc-login-pass-1',
            'role' => User::ROLE_TENANT_OWNER,
        ]);
        $owner->saveOrFail();

        return [$tenant, $owner];
    };

    [$tenantA] = $makeTenant('hpc-a-'.$token, 'Hpc A '.$token, 'owner@hpc-a-'.$token.'.test');
    [$tenantB] = $makeTenant('hpc-b-'.$token, 'Hpc B '.$token, 'owner@hpc-b-'.$token.'.test');
    // Faz 10.2: cached owner mutations run through enforcement, so the
    // probe fixtures hold active premium subscriptions like every other
    // HTTP-write fixture. Model seeds below bypass enforcement as before.
    app(ActivateSubscription::class)->handle($tenantA->fresh(), 'premium-monthly');
    app(ActivateSubscription::class)->handle($tenantB->fresh(), 'premium-monthly');
    $idA = (int) $tenantA->getKey();

    $tenantA->makeCurrent();
    try {
        $category = Category::query()->create(['name' => 'Hpc Kat', 'sort_order' => 0, 'is_visible' => true]);
        $productBytes = random_bytes(2048);
        $productPath = 'tenants/'.$idA.'/products/'.Str::uuid()->toString().'.png';
        Storage::disk('local')->put($productPath, $productBytes);
        $product = Product::query()->create([
            'category_id' => $category->getKey(),
            'name' => 'Hpc Ürün',
            'price' => '10.00',
            'sort_order' => 0,
            'is_visible' => true,
            'is_available' => true,
        ]);
        // image_path is server-assigned, never mass-fillable (same as the
        // real seeders: forceFill after create).
        $product->forceFill(['image_path' => $productPath])->save();
        $page = Page::query()->create([
            'title' => 'Hpc Sayfa',
            'slug' => 'hpc-sayfa',
            'is_published' => true,
            'show_in_navigation' => true,
            'sort_order' => 0,
        ]);
        $blockBytes = random_bytes(1024);
        $blockPath = 'tenants/'.$idA.'/pages/'.Str::uuid()->toString().'.png';
        Storage::disk('local')->put($blockPath, $blockBytes);
        $block = PageBlock::query()->create([
            'page_id' => $page->getKey(),
            'type' => 'text',
            'data' => ['text' => 'Hpc metin'],
            'sort_order' => 0,
        ]);
        $imageBlock = PageBlock::query()->create([
            'page_id' => $page->getKey(),
            'type' => 'image',
            'data' => ['alt' => 'Hpc görsel', 'caption' => ''],
            'sort_order' => 1,
        ]);
        // Canonical image-block shape (path stored server-side).
        $imageBlock->forceFill(['data' => ['alt' => 'Hpc görsel', 'caption' => '', 'path' => $blockPath]])->save();
    } finally {
        Tenant::forgetCurrent();
    }

    Artisan::call('route:cache');
    $resolved = $app->getCachedRoutesPath();
    if (! is_string($resolved) || ! str_ends_with($resolved, 'hpc-'.$token.'/routes.php') || ! file_exists($resolved)) {
        $out['detail'] = 'route:cache did not write the isolated temp file';
        $done($out);
    }

    $out['ok'] = true;
    $out['detail'] = json_encode([
        'slugA' => 'hpc-a-'.$token,
        'slugB' => 'hpc-b-'.$token,
        'catA' => $category->getKey(),
        'prodA' => $product->getKey(),
        'pageA' => $page->getKey(),
        'blockA' => $imageBlock->getKey(),
        'productPath' => $productPath,
        'blockPath' => $blockPath,
    ]);
} catch (Throwable $e) {
    $out['detail'] = 'seed failed: '.get_class($e).': '.mb_substr($e->getMessage(), 0, 300);
}
$done($out);
PHP;

        return $this->runProbeScript($dir, 'seed', $script, $token, $cacheFile);
    }

    /**
     * @return array{ok: bool, detail: string, cleanup: bool, cache: mixed, pub: mixed, owner: mixed}
     */
    private function runCachedRequestProbe(string $dir, string $token, string $cacheFile): array
    {
        $script = <<<'PHP'
<?php
declare(strict_types=1);
use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\Product;
use App\Modules\Pages\Models\Page;
use App\Modules\Pages\Models\PageBlock;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

$out = ['ok' => false, 'detail' => '', 'cleanup' => false, 'cache' => null, 'pub' => null, 'owner' => null];
$done = static function (array $out): never {
    echo json_encode($out);
    exit(0);
};

$basePath = getenv('HARDENING_BASE_PATH');
$token = getenv('HARDENING_TOKEN');
if (! is_string($basePath) || $basePath === '' || ! is_dir($basePath)
    || ! is_string($token) || $token === '' || ! preg_match('/^[0-9a-f]{12}$/', $token)) {
    $out['detail'] = 'missing probe env';
    $done($out);
}
require $basePath.'/vendor/autoload.php';
$app = require $basePath.'/bootstrap/app.php';

// Storage isolation: pin the storage root to the per-run temp dir BEFORE
// any bootstrap/config load. Never the shared repo storage — a fixture
// cleanup on an overlapping tenant id must be unable to touch dev files.
$storageRoot = getenv('HARDENING_STORAGE_PATH');
$harnessRoot = rtrim(sys_get_temp_dir(), '/').'/opencode/hpc-';
if (! is_string($storageRoot) || $storageRoot === ''
    || ! str_starts_with($storageRoot, $harnessRoot)
    || str_starts_with($storageRoot, $basePath)) {
    $out['detail'] = 'refusing probe: unsafe storage root';
    $done($out);
}
foreach (['', '/app/private', '/framework/cache', '/framework/sessions', '/framework/views', '/logs'] as $sub) {
    if (! is_dir($storageRoot.$sub) && ! mkdir($storageRoot.$sub, 0777, true)) {
        $out['detail'] = 'refusing probe: cannot prepare isolated storage';
        $done($out);
    }
}
$app->useStoragePath($storageRoot);
$kernel = $app->make(Kernel::class);
if (method_exists($kernel, 'bootstrap')) {
    $kernel->bootstrap();
}

// Verify the pin took effect before ANY Storage operation.
$localRoot = (string) $app['config']->get('filesystems.disks.local.root');
if (! str_starts_with($app->storagePath(), $storageRoot) || ! str_starts_with($localRoot, $storageRoot)) {
    $out['detail'] = 'refusing probe: local disk escapes the isolated storage root';
    $done($out);
}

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

$slugA = 'hpc-a-'.$token;
$slugB = 'hpc-b-'.$token;
$tenantA = Tenant::query()->where('slug', $slugA)->first();
$tenantB = Tenant::query()->where('slug', $slugB)->first();
if (! $tenantA instanceof Tenant || ! $tenantB instanceof Tenant) {
    $out['detail'] = 'fixtures missing (seed probe did not commit?)';
    $done($out);
}
$tenantA->makeCurrent();
try {
    $catA = Category::query()->orderBy('id')->first();
    $prodA = Product::query()->orderBy('id')->first();
    $pageA = Page::query()->orderBy('id')->first();
    $blockA = PageBlock::query()->where('type', 'image')->orderBy('id')->first();
} finally {
    Tenant::forgetCurrent();
}
if (! $catA || ! $prodA || ! $pageA || ! $blockA) {
    $out['detail'] = 'fixture rows missing';
    $done($out);
}
$productPath = (string) $prodA->getAttribute('image_path');
$blockPath = (string) $blockA->getAttribute('data')['path'] ?? '';
$productBytes = Storage::disk('local')->exists($productPath) ? Storage::disk('local')->get($productPath) : null;
$blockBytes = Storage::disk('local')->exists($blockPath) ? Storage::disk('local')->get($blockPath) : null;

$out['cache'] = [
    'cached' => $app->routesAreCached(),
    'path_match' => str_ends_with($app->getCachedRoutesPath(), 'hpc-'.$token.'/routes.php'),
];

$jarA = [];
$jarB = [];
$handle = static function (string $method, string $host, string $uri, array $payload = [], array $jar = []) use ($kernel, $app): array {
    // Each kernel handle shares one process: drop the previous request's
    // in-memory auth/session state first, so the ONLY thing each request
    // resolves comes from its own cookie jar via the persistent handler —
    // exactly like separate HTTP requests sharing server-side storage.
    $app['auth']->forgetGuards();
    $app['session']->flush();
    $server = ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_HOST' => $host];
    if ($jar !== []) {
        $pairs = [];
        foreach ($jar as $name => $value) {
            $pairs[] = $name.'='.$value;
        }
        $server['HTTP_COOKIE'] = implode('; ', $pairs);
    }
    // Cookies travel in the real cookie bag (what StartSession reads), not
    // just the header: Request::create never parses HTTP_COOKIE into it.
    $request = Request::create('http://'.$host.$uri, $method, $payload, $jar, [], $server);
    $request->headers->set('Accept', 'application/json');
    $response = $kernel->handle($request);
    // Streamed media bodies are only rendered on send: capture exactly the
    // bytes the response would put on the wire.
    ob_start();
    try {
        $response->sendContent();
        $body = (string) ob_get_clean();
    } catch (Throwable $e) {
        ob_end_clean();
        throw $e;
    }
    $cookieJar = [];
    foreach ($response->headers->getCookies() as $cookie) {
        // getValue() is the RAW (decryptable) value; the string form is
        // URL-encoded for transport and would fail decryption server-side.
        $cookieJar[$cookie->getName()] = $cookie->getValue();
    }
    $result = ['status' => $response->getStatusCode(), 'body' => $body, 'cookies' => $cookieJar];
    $kernel->terminate($request, $response);

    return $result;
};
$login = static function (string $slug, string $email) use ($handle, $config): array {
    $res = $handle('POST', $slug.'.qrmenu.localhost', '/yonetim/giris', ['email' => $email, 'password' => 'hpc-login-pass-1']);
    $jar = [];
    $cookieName = (string) $config->get('session.cookie');
    $cookies = is_array($res['cookies']) ? $res['cookies'] : [];
    if (isset($cookies[$cookieName]) && is_string($cookies[$cookieName]) && $cookies[$cookieName] !== '') {
        $jar[$cookieName] = $cookies[$cookieName];
    }

    return [$res['status'], $jar];
};

try {
    $hostA = $slugA.'.qrmenu.localhost';
    $hostB = $slugB.'.qrmenu.localhost';

    $pubProd = $handle('GET', $hostA, '/medya/urun/'.$prodA->getKey());
    $foreignProd = $handle('GET', $hostB, '/medya/urun/'.$prodA->getKey());
    $pubBlock = $handle('GET', $hostA, '/medya/sayfa/'.$blockA->getKey().'/0');
    $foreignBlock = $handle('GET', $hostB, '/medya/sayfa/'.$blockA->getKey().'/0');

    [$loginA, $jarA] = $login($slugA, 'owner@'.$slugA.'.test');
    [$loginB, $jarB] = $login($slugB, 'owner@'.$slugB.'.test');

    $catRead = $handle('GET', $hostA, '/yonetim/menu/kategoriler/'.$catA->getKey(), [], $jarA);
    $prodRead = $handle('GET', $hostA, '/yonetim/menu/urunler/'.$prodA->getKey(), [], $jarA);
    $pageRead = $handle('GET', $hostA, '/yonetim/sayfalar/'.$pageA->getKey(), [], $jarA);
    $blockImg = $handle('GET', $hostA, '/yonetim/sayfalar/'.$pageA->getKey().'/bloklar/'.$blockA->getKey().'/gorsel/0', [], $jarA);

    $catPatch = $handle('PATCH', $hostA, '/yonetim/menu/kategoriler/'.$catA->getKey(), ['name' => 'Hpc Kat Yeni', 'sort_order' => 0, 'is_visible' => true], $jarA);
    $prodPatch = $handle('PATCH', $hostA, '/yonetim/menu/urunler/'.$prodA->getKey(), ['category_id' => $catA->getKey(), 'name' => 'Hpc Ürün Yeni', 'price' => '15.00', 'is_visible' => true, 'is_available' => true], $jarA);
    $pagePatch = $handle('PATCH', $hostA, '/yonetim/sayfalar/'.$pageA->getKey(), ['title' => 'Hpc Sayfa Yeni', 'slug' => 'hpc-sayfa', 'is_published' => true, 'show_in_navigation' => true, 'sort_order' => 0], $jarA);
    $blockPatch = $handle('PATCH', $hostA, '/yonetim/sayfalar/'.$pageA->getKey().'/bloklar/'.$blockA->getKey(), ['type' => 'image', 'data' => ['alt' => 'Hpc görsel yeni', 'caption' => 'Yeni']], $jarA);

    $foreignProdRead = $handle('GET', $hostB, '/yonetim/menu/urunler/'.$prodA->getKey(), [], $jarB);
    $foreignProdPatch = $handle('PATCH', $hostB, '/yonetim/menu/urunler/'.$prodA->getKey(), ['category_id' => 1, 'name' => 'X', 'price' => '1.00'], $jarB);
    $foreignPageRead = $handle('GET', $hostB, '/yonetim/sayfalar/'.$pageA->getKey(), [], $jarB);
    $foreignBlockImg = $handle('GET', $hostB, '/yonetim/sayfalar/'.$pageA->getKey().'/bloklar/'.$blockA->getKey().'/gorsel/0', [], $jarB);

    $tenantA->makeCurrent();
    try {
        $catChanged = Category::query()->whereKey($catA->getKey())->value('name') === 'Hpc Kat Yeni';
        $prodChanged = Product::query()->whereKey($prodA->getKey())->value('name') === 'Hpc Ürün Yeni';
        $pageChanged = Page::query()->whereKey($pageA->getKey())->value('title') === 'Hpc Sayfa Yeni';
        $blockData = PageBlock::query()->whereKey($blockA->getKey())->first()?->getAttribute('data');
        $blockChanged = is_array($blockData) && ($blockData['alt'] ?? null) === 'Hpc görsel yeni';
    } finally {
        Tenant::forgetCurrent();
    }

    $out['pub'] = [
        'prodA' => $pubProd['status'],
        'prodBytes' => is_string($productBytes) && $pubProd['body'] === $productBytes,
        'foreignProd' => $foreignProd['status'],
        'blockPub' => $pubBlock['status'],
        'blockBytes' => is_string($blockBytes) && $pubBlock['body'] === $blockBytes,
        'foreignBlock' => $foreignBlock['status'],
    ];
    $out['owner'] = [
        'loginA' => $loginA,
        'catRead' => $catRead['status'],
        'prodRead' => $prodRead['status'],
        'pageRead' => $pageRead['status'],
        'blockImg' => $blockImg['status'],
        'blockImgBytes' => is_string($blockBytes) && $blockImg['body'] === $blockBytes,
        'catPatch' => $catPatch['status'],
        'prodPatch' => $prodPatch['status'],
        'pagePatch' => $pagePatch['status'],
        'blockPatch' => $blockPatch['status'],
        'catChanged' => $catChanged,
        'prodChanged' => $prodChanged,
        'pageChanged' => $pageChanged,
        'blockChanged' => $blockChanged,
        'loginB' => $loginB,
        'foreignProdRead' => $foreignProdRead['status'],
        'foreignProdPatch' => $foreignProdPatch['status'],
        'foreignPageRead' => $foreignPageRead['status'],
        'foreignBlockImg' => $foreignBlockImg['status'],
    ];
    $out['ok'] = true;
} catch (Throwable $e) {
    $out['detail'] = 'request failed: '.get_class($e).': '.mb_substr($e->getMessage(), 0, 300);
} finally {
    try {
        // Re-verify the temp-root pin immediately before deleting: cleanup
        // must stay under the isolated storage root, never project storage.
        $cleanupRoot = (string) $app['config']->get('filesystems.disks.local.root');
        if (! str_starts_with($cleanupRoot, $storageRoot)) {
            $out['cleanup'] = false;
            $out['detail'] = 'refusing cleanup: local disk escapes the isolated storage root';
        } else {
            $ids = [$tenantA->getKey(), $tenantB->getKey()];
            foreach ($ids as $tenantId) {
                if ($tenantId > 0) {
                    Storage::disk('local')->deleteDirectory('tenants/'.$tenantId);
                }
            }
            // Dependents before parents (FK-restricted): users, blocks, pages,
            // products, categories, then the hpc-guarded tenants.
            App\Models\User::query()->whereIn('tenant_id', $ids)->delete();
            PageBlock::query()->whereIn('tenant_id', $ids)->delete();
            Page::query()->whereIn('tenant_id', $ids)->delete();
            Product::query()->whereIn('tenant_id', $ids)->delete();
            Category::query()->whereIn('tenant_id', $ids)->delete();
            $deleted = Tenant::query()->whereIn('slug', [$slugA, $slugB])->where('slug', 'like', 'hpc-%')->delete();
            $remaining = Tenant::query()->whereIn('slug', [$slugA, $slugB])->count();
            $filesGone = true;
            foreach ([$tenantA, $tenantB] as $tenant) {
                if (Storage::disk('local')->exists('tenants/'.$tenant->getKey())) {
                    $filesGone = false;
                }
            }
            $out['cleanup'] = $deleted >= 0 && $remaining === 0 && $filesGone;
            if (! $out['cleanup'] && $out['detail'] === '') {
                $out['detail'] = 'cleanup failed';
            }
        }
    } catch (Throwable $e) {
        if ($out['detail'] === '') {
            $out['detail'] = 'cleanup failed: '.get_class($e);
        }
    }
}
$done($out);
PHP;

        return $this->runProbeScript($dir, 'requests', $script, $token, $cacheFile);
    }

    /**
     * @return array{ok: bool, detail: string, cleanup: bool, cache: mixed, pub: mixed, owner: mixed}
     */
    private function runProbeScript(string $dir, string $name, string $script, string $token, string $cacheFile): array
    {
        file_put_contents($dir.'/'.$name.'.php', $script);

        $path = getenv('PATH');
        $env = [
            'PATH' => is_string($path) && $path !== '' ? $path : '/usr/bin:/bin',
            'APP_ENV' => 'testing',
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
            'APP_ROUTES_CACHE' => $cacheFile,
            'HARDENING_STORAGE_PATH' => $dir.'/storage',
            'HARDENING_BASE_PATH' => base_path(),
            'HARDENING_TOKEN' => $token,
        ];

        $pipes = [];

        try {
            $proc = proc_open([PHP_BINARY, $dir.'/'.$name.'.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
            $this->assertIsResource($proc, "Could not spawn the {$name} probe.");

            $stdout = is_resource($pipes[1]) ? stream_get_contents($pipes[1]) : false;
            $stderr = is_resource($pipes[2]) ? stream_get_contents($pipes[2]) : false;

            foreach ($pipes as $pipe) {
                if (is_resource($pipe)) {
                    fclose($pipe);
                }
            }

            $exit = proc_close($proc);
            $this->assertSame(0, $exit, "Probe [{$name}] process failed: ".(string) $stderr.' '.(string) $stdout);

            /** @var mixed $decoded */
            $decoded = json_decode((string) $stdout, true);
            $this->assertIsArray($decoded, "Probe [{$name}] returned no JSON: ".(string) $stdout.' '.(string) $stderr);
            $this->assertArrayHasKey('ok', $decoded);
            $this->assertIsBool($decoded['ok']);

            $detail = $decoded['detail'] ?? '';
            $this->assertIsString($detail);

            // Seed probe only reports ok/detail; request probe adds the rest.
            $cleanup = $decoded['cleanup'] ?? true;
            $this->assertIsBool($cleanup);

            return [
                'ok' => $decoded['ok'],
                'detail' => $detail,
                'cleanup' => $cleanup,
                'cache' => $decoded['cache'] ?? null,
                'pub' => $decoded['pub'] ?? null,
                'owner' => $decoded['owner'] ?? null,
            ];
        } finally {
            @unlink($dir.'/'.$name.'.php');
        }
    }

    /**
     * @param  array{ok: bool, detail: string, cleanup: bool, cache: mixed, pub: mixed, owner: mixed}  $data
     * @return array<string, int|bool>
     */
    private function probeCase(array $data, string $key): array
    {
        $case = $data[$key] ?? null;
        $this->assertIsArray($case, "Probe case [{$key}] is missing.");

        $expected = [
            'cache' => ['cached' => 'bool', 'path_match' => 'bool'],
            'pub' => ['prodA' => 'int', 'prodBytes' => 'bool', 'foreignProd' => 'int', 'blockPub' => 'int', 'blockBytes' => 'bool', 'foreignBlock' => 'int'],
            'owner' => ['loginA' => 'int', 'catRead' => 'int', 'prodRead' => 'int', 'pageRead' => 'int', 'blockImg' => 'int', 'blockImgBytes' => 'bool', 'catPatch' => 'int', 'prodPatch' => 'int', 'pagePatch' => 'int', 'blockPatch' => 'int', 'catChanged' => 'bool', 'prodChanged' => 'bool', 'pageChanged' => 'bool', 'blockChanged' => 'bool', 'loginB' => 'int', 'foreignProdRead' => 'int', 'foreignProdPatch' => 'int', 'foreignPageRead' => 'int', 'foreignBlockImg' => 'int'],
        ];

        $this->assertArrayHasKey($key, $expected);

        /** @var array<string, int|bool> $checked */
        $checked = [];

        foreach ($expected[$key] as $field => $type) {
            $this->assertArrayHasKey($field, $case, "Probe case [{$key}] misses [{$field}].");
            $value = $case[$field];

            if ($type === 'int') {
                $this->assertIsInt($value);
                $checked[$field] = $value;
            } else {
                $this->assertIsBool($value);
                $checked[$field] = $value;
            }
        }

        return $checked;
    }
}
