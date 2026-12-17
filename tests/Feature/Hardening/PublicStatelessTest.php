<?php

declare(strict_types=1);

namespace Tests\Feature\Hardening;

use App\Http\Middleware\IssuePublicFormToken;
use App\Http\Middleware\PreventRequestForgery;
use App\Http\Middleware\PurgeForeignRootSessionOnPublic;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetPublicLocale;
use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\Product;
use App\Modules\Pages\Models\Page;
use App\Modules\Pages\Models\PageBlock;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery as FrameworkPreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\Support\ActivatesSubscriptions;
use Tests\TestCase;

/**
 * WS-B: anonymous read-only public stack is stateless.
 *
 * Landing, /demo, tenant menu/page and public media run under the `public`
 * middleware group: no StartSession, no database session rows and no
 * session/XSRF cookies. Locale switches from those pages use the narrow
 * double-submit public form token while /locale stays in the web stack with
 * session + CSRF. Management/auth routes keep StartSession + CSRF.
 */
class PublicStatelessTest extends TestCase
{
    use ActivatesSubscriptions;
    use MakesTenantRequests;

    /**
     * @return array{tenant: Tenant, category: Category, visible: Product, hidden: Product, page: Page}
     */
    private function seedTenantContent(string $slug): array
    {
        $made = $this->makeBusiness($slug);
        $tenant = $made['tenant'];
        $this->activateTenant($tenant);

        $tenant->makeCurrent();

        try {
            /** @var Category $category */
            $category = Category::query()->create([
                'name' => 'Kahveler',
                'sort_order' => 0,
                'is_visible' => true,
            ]);

            /** @var Product $visible */
            $visible = Product::query()->create([
                'category_id' => $category->getKey(),
                'name' => 'Menemen',
                'description' => null,
                'price' => '25.00',
                'sort_order' => 0,
                'is_visible' => true,
                'is_available' => true,
            ]);

            /** @var Product $hidden */
            $hidden = Product::query()->create([
                'category_id' => $category->getKey(),
                'name' => 'Gizli Ürün',
                'description' => null,
                'price' => '99.00',
                'sort_order' => 1,
                'is_visible' => false,
                'is_available' => true,
            ]);

            /** @var Page $page */
            $page = Page::query()->create([
                'title' => 'Hakkımızda',
                'slug' => 'hakkimizda',
                'is_published' => true,
                'show_in_navigation' => true,
                'sort_order' => 0,
            ]);

            PageBlock::query()->create([
                'page_id' => $page->getKey(),
                'type' => 'text',
                'data' => ['text' => 'Merhaba dünya.'],
                'sort_order' => 0,
            ]);

            Page::query()->create([
                'title' => 'Taslak Sayfa',
                'slug' => 'taslak',
                'is_published' => false,
                'show_in_navigation' => true,
                'sort_order' => 1,
            ]);
        } finally {
            Tenant::forgetCurrent();
        }

        return compact('tenant', 'category', 'visible', 'hidden', 'page');
    }

    /**
     * @param  TestResponse<SymfonyResponse>  $response
     */
    private function assertNoSessionCookies(TestResponse $response): void
    {
        $names = array_map(
            static fn ($cookie): string => (string) $cookie->getName(),
            $response->headers->getCookies(),
        );

        $this->assertNotContains((string) config('session.cookie'), $names, 'Public response must not set a session cookie.');
        $this->assertNotContains('XSRF-TOKEN', $names, 'Public response must not set the session XSRF cookie.');
    }

    /**
     * @param  TestResponse<SymfonyResponse>  $response
     */
    private function hiddenToken(TestResponse $response): string
    {
        $html = (string) $response->getContent();
        $matched = preg_match('/<input type="hidden" name="_token" value="([A-Za-z0-9]{40})">/', $html, $matches);

        $this->assertSame(1, $matched, 'Public HTML must render a stateless locale form token.');

        return $matches[1];
    }

    public function test_public_middleware_group_is_stateless_and_management_keeps_web_stack(): void
    {
        // Resolve the HTTP kernel so its middleware configuration is synced
        // onto the router before inspecting groups.
        app(HttpKernel::class);
        $groups = app('router')->getMiddlewareGroups();

        /** @var list<string> $public */
        $public = $groups['public'] ?? [];
        $this->assertContains(EncryptCookies::class, $public);
        // SEC-001 headers are global middleware (they must also cover
        // error responses rendered inside the route pipeline).
        $this->assertNotContains(SecurityHeaders::class, $public);
        $this->assertContains(SetPublicLocale::class, $public);
        $this->assertContains(IssuePublicFormToken::class, $public);
        $this->assertContains(PurgeForeignRootSessionOnPublic::class, $public);
        $this->assertNotContains(StartSession::class, $public);
        $this->assertNotContains(FrameworkPreventRequestForgery::class, $public);
        $this->assertNotContains(PreventRequestForgery::class, $public);

        /** @var list<string> $web */
        $web = $groups['web'] ?? [];
        $this->assertContains(StartSession::class, $web);
        $this->assertContains(PreventRequestForgery::class, $web);
        $this->assertNotContains(FrameworkPreventRequestForgery::class, $web);

        foreach (['home', 'demo', 'tenant.menu', 'tenant.page', 'tenant.media', 'tenant.product-media', 'tenant.page-media'] as $name) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, "Route [{$name}] must exist.");
            $this->assertContains('public', $route->gatherMiddleware(), "Route [{$name}] must be in the stateless public group.");
        }

        foreach (['register', 'find-business', 'admin.login', 'locale.update', 'tenant.login', 'tenant.dashboard', 'tenant.theme.preview'] as $name) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, "Route [{$name}] must exist.");
            $this->assertContains('web', $route->gatherMiddleware(), "Route [{$name}] must keep the stateful web stack.");
        }
    }

    public function test_malformed_session_cookie_never_starts_a_session_on_public_pages(): void
    {
        $sessionCookie = (string) config('session.cookie');
        $table = (string) config('session.table', 'sessions');
        $before = DB::table($table)->count();

        // EncryptCookies turns an undecryptable cookie into a NULL entry:
        // mere key presence must not be treated as a session.
        $response = $this->withUnencryptedCookie($sessionCookie, 'garbage-not-a-payload')
            ->get($this->baseHost().'/');

        $response->assertOk();
        $response->assertCookieMissing($sessionCookie);
        $this->assertSame($before, DB::table($table)->count());
    }

    public function test_public_pages_render_without_session_and_issue_matching_public_form_token(): void
    {
        $this->seedTenantContent('acme');

        $urls = [
            'landing' => $this->baseHost().'/',
            'demo' => $this->baseHost().'/demo',
            'menu' => $this->tenantHost('acme', '/'),
            'page' => $this->tenantHost('acme', '/hakkimizda'),
        ];

        foreach ($urls as $label => $url) {
            $response = $this->get($url);

            $response->assertOk();
            $this->assertNoSessionCookies($response);

            $token = $this->hiddenToken($response);
            $cookie = $response->getCookie(IssuePublicFormToken::COOKIE);
            $this->assertNotNull($cookie, "Public [{$label}] response must issue the public form cookie.");
            $this->assertSame($token, (string) $cookie->getValue(), "[{$label}] hidden token must match the public form cookie.");
            $this->assertTrue($cookie->isHttpOnly(), 'Public form cookie must be HttpOnly.');
            $this->assertSame('lax', strtolower((string) $cookie->getSameSite()));
            $this->assertNull($cookie->getDomain(), 'Public form cookie must be host-only.');
        }

        // Reusing the token avoids re-issuing the cookie and keeps the form stable.
        $first = $this->get($this->baseHost().'/');
        $rawCookie = $first->getCookie(IssuePublicFormToken::COOKIE, false);
        $this->assertNotNull($rawCookie);
        $token = $this->hiddenToken($first);

        $reused = $this->withUnencryptedCookie(IssuePublicFormToken::COOKIE, (string) $rawCookie->getValue())
            ->get($this->baseHost().'/');

        $reused->assertOk();
        $reused->assertCookieMissing(IssuePublicFormToken::COOKIE);
        $this->assertSame($token, $this->hiddenToken($reused));
    }

    public function test_stateless_public_routes_preserve_locale_visibility_and_tenant_separation(): void
    {
        $this->seedTenantContent('acme');
        $this->seedTenantContent('bcafe');

        $menu = $this->get($this->tenantHost('acme', '/'));
        $menu->assertOk()
            ->assertSee('Menemen')
            ->assertSee('lang="en"', false)
            ->assertDontSee('Gizli Ürün')
            ->assertDontSee('bcafe');

        $this->withCookie('menuvilla_locale', 'tr')
            ->get($this->tenantHost('acme', '/'))
            ->assertOk()
            ->assertSee('lang="tr"', false);

        $page = $this->get($this->tenantHost('acme', '/hakkimizda'));
        $page->assertOk()
            ->assertSee('Hakkımızda')
            ->assertSee('Merhaba dünya.');

        // Drafts stay 404 and never leak their content.
        $this->get($this->tenantHost('acme', '/taslak'))
            ->assertNotFound()
            ->assertDontSee('Taslak Sayfa');

        // Inactive tenants stay the neutral 503.
        $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();
        $tenant->update(['is_active' => false]);

        $this->get($this->tenantHost('acme', '/'))->assertServiceUnavailable();
        $this->get($this->tenantHost('acme', '/hakkimizda'))->assertServiceUnavailable();
    }

    public function test_replayed_tenant_session_is_purged_on_stateless_root_landing(): void
    {
        $made = $this->businessWithPassword('acme');

        $login = $this->postTenant($this->tenantHost('acme', '/yonetim/giris'), [
            'email' => $made['owner']->email,
            'password' => 'dogru-sifre-123',
        ]);
        $login->assertRedirect($this->tenantHost('acme', '/yonetim'));

        $cookieName = (string) config('session.cookie');
        $cookie = $login->getCookie($cookieName, false);
        $this->assertNotNull($cookie, 'Tenant login must issue a session cookie.');
        $rawCookie = (string) $cookie->getValue();

        $this->app['auth']->forgetGuards();

        // Land on root with the REAL encrypted session cookie replayed.
        $landing = $this->withUnencryptedCookie($cookieName, $rawCookie)->get($this->baseHost().'/');
        $landing->assertOk();
        $landing->assertViewIs('platform.landing');
        $landing->assertDontSee($made['owner']->email);
        $this->assertGuest();

        // The replayed tenant session no longer opens the owner dashboard.
        $this->app['auth']->forgetGuards();
        $this->withUnencryptedCookie($cookieName, $rawCookie)
            ->get($this->tenantHost('acme', '/yonetim'))
            ->assertRedirect($this->tenantHost('acme', '/yonetim/giris'));
    }

    /**
     * @return array{ok: bool, detail: string, checks: array<string, mixed>}
     */
    private function runStatelessProbe(): array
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
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

$result = ['ok' => false, 'detail' => '', 'checks' => []];
$finish = static function (array $result): never {
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit(0);
};
$fail = static function (string $reason) use (&$result, $finish): never {
    $result['detail'] = $reason;
    $finish($result);
};

$basePath = getenv('WSB_BASE_PATH');
$token = getenv('WSB_TOKEN');
if (! is_string($basePath) || $basePath === '' || ! is_dir($basePath)
    || ! is_string($token) || preg_match('/^[0-9a-f]{12}$/', $token) !== 1) {
    $fail('missing probe env');
}

require $basePath.'/vendor/autoload.php';
$app = require $basePath.'/bootstrap/app.php';
$app->instance('request', Request::create('http://qrmenu.localhost/'));
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

$config = $app['config'];
$connection = (string) $config->get('database.default');
$dbName = (string) $config->get("database.connections.{$connection}.database");
if ($connection !== 'pgsql' || ($dbName !== 'qrmenu_test' && ! str_starts_with($dbName, 'qrmenu_test_'))) {
    $fail("refusing probe: database resolves to [{$connection}.{$dbName}]");
}
$actual = $app['db']->select('select current_database() as db');
$actualDb = isset($actual[0]->db) ? (string) $actual[0]->db : '';
if ($actualDb !== $dbName) {
    $fail("refusing probe: current_database is [{$actualDb}], expected [{$dbName}]");
}
if ((string) $config->get('session.driver') !== 'database') {
    $fail('probe requires database session driver');
}

$baseDomain = (string) $config->get('app.base_domain', 'qrmenu.localhost');
$baseUrl = 'http://'.$baseDomain;
$tenantSlug = 'wsb-'.$token;
$tenantUrl = 'http://'.$tenantSlug.'.'.$baseDomain;
$sessionCookieName = (string) $config->get('session.cookie');

$sessionIdsBefore = DB::table('sessions')->pluck('id')->all();
$writes = [];
$recording = false;
DB::listen(static function ($query) use (&$writes, &$recording): void {
    if ($recording && preg_match('/^\s*(insert|update|delete)\b/i', $query->sql) === 1) {
        $writes[] = $query->sql;
    }
});

$handle = static function (string $method, string $url, array $payload = [], array $cookies = []) use ($kernel, $app, &$writes, &$recording): array {
    $app['auth']->forgetGuards();
    $app['session']->flush();
    $writes = [];
    $recording = true;
    $request = Request::create($url, $method, $payload, $cookies);
    $response = $kernel->handle($request);
    $recording = false;

    $cookieNames = [];
    $rawCookies = [];
    foreach ($response->headers->getCookies() as $cookie) {
        $cookieNames[] = (string) $cookie->getName();
        $rawCookies[(string) $cookie->getName()] = (string) $cookie->getValue();
    }

    $data = [
        'status' => $response->getStatusCode(),
        'body' => (string) $response->getContent(),
        'cookie_names' => $cookieNames,
        'raw_cookies' => $rawCookies,
        'writes' => $writes,
        'location' => (string) $response->headers->get('Location'),
    ];
    $kernel->terminate($request, $response);

    return $data;
};

$sessionCount = static fn (): int => (int) DB::table('sessions')->count();

$tenantId = null;
try {
    $tenant = Tenant::query()->create([
        'name' => 'WSB Probe',
        'slug' => $tenantSlug,
        'theme_key' => 'minimal',
        'theme_settings' => [],
        'is_active' => true,
    ]);
    $tenantId = (int) $tenant->getKey();

    $tenant->makeCurrent();
    try {
        $category = Category::query()->create(['name' => 'Kahveler', 'sort_order' => 0, 'is_visible' => true]);
        Product::query()->create([
            'category_id' => $category->getKey(),
            'name' => 'Menemen',
            'description' => null,
            'price' => '25.00',
            'sort_order' => 0,
            'is_visible' => true,
            'is_available' => true,
        ]);
        Product::query()->create([
            'category_id' => $category->getKey(),
            'name' => 'Gizli Ürün',
            'description' => null,
            'price' => '99.00',
            'sort_order' => 1,
            'is_visible' => false,
            'is_available' => true,
        ]);
        $page = Page::query()->create([
            'title' => 'Hakkımızda',
            'slug' => 'hakkimizda-'.$token,
            'is_published' => true,
            'show_in_navigation' => true,
            'sort_order' => 0,
        ]);
        PageBlock::query()->create([
            'page_id' => $page->getKey(),
            'type' => 'text',
            'data' => ['text' => 'Merhaba dünya.'],
            'sort_order' => 0,
        ]);
    } finally {
        Tenant::forgetCurrent();
    }

    // 1. Landing: 200, no session rows/writes/cookies, public form token issued.
    $before = $sessionCount();
    $landing = $handle('GET', $baseUrl.'/');
    if ($landing['status'] !== 200) {
        $fail('landing status '.$landing['status']);
    }
    if ($sessionCount() !== $before) {
        $fail('landing created a session row');
    }
    if ($landing['writes'] !== []) {
        $fail('landing performed DB writes: '.json_encode($landing['writes']));
    }
    if (in_array($sessionCookieName, $landing['cookie_names'], true) || in_array('XSRF-TOKEN', $landing['cookie_names'], true)) {
        $fail('landing set a session/XSRF cookie: '.json_encode($landing['cookie_names']));
    }
    if (preg_match('/<input type="hidden" name="_token" value="([A-Za-z0-9]{40})">/', $landing['body'], $matches) !== 1) {
        $fail('landing HTML missing public form token');
    }
    $publicToken = $matches[1];
    $publicCookie = $landing['raw_cookies']['menuvilla_public_token'] ?? '';
    if (! is_string($publicCookie) || $publicCookie === '') {
        $fail('landing missing menuvilla_public_token cookie');
    }

    // 2. Demo: 200, stateless.
    $before = $sessionCount();
    $demo = $handle('GET', $baseUrl.'/demo');
    if ($demo['status'] !== 200 || $sessionCount() !== $before || $demo['writes'] !== []) {
        $fail('demo broke stateless contract: status='.$demo['status'].' writes='.json_encode($demo['writes']));
    }
    if (in_array($sessionCookieName, $demo['cookie_names'], true)) {
        $fail('demo set the session cookie');
    }

    // 3. Tenant menu: 200, visible content only, stateless.
    $before = $sessionCount();
    $menu = $handle('GET', $tenantUrl.'/');
    if ($menu['status'] !== 200) {
        $fail('menu status '.$menu['status']);
    }
    if ($sessionCount() !== $before) {
        $fail('menu created a session row');
    }
    if ($menu['writes'] !== []) {
        $fail('menu performed DB writes: '.json_encode($menu['writes']));
    }
    if (in_array($sessionCookieName, $menu['cookie_names'], true) || in_array('XSRF-TOKEN', $menu['cookie_names'], true)) {
        $fail('menu set a session/XSRF cookie: '.json_encode($menu['cookie_names']));
    }
    if (! str_contains($menu['body'], 'Menemen') || str_contains($menu['body'], 'Gizli Ürün')) {
        $fail('menu visibility regression');
    }

    // 4. Public CMS page: 200, stateless.
    $before = $sessionCount();
    $pageRes = $handle('GET', $tenantUrl.'/hakkimizda-'.$token);
    if ($pageRes['status'] !== 200) {
        $fail('page status '.$pageRes['status']);
    }
    if ($sessionCount() !== $before || $pageRes['writes'] !== []) {
        $fail('page broke stateless contract: writes='.json_encode($pageRes['writes']));
    }
    if (in_array($sessionCookieName, $pageRes['cookie_names'], true)) {
        $fail('page set the session cookie');
    }
    if (! str_contains($pageRes['body'], 'Merhaba dünya.')) {
        $fail('page content missing');
    }

    // 5. Turkish locale cookie still resolves on the stateless stack.
    $localeValue = CookieValuePrefix::create('menuvilla_locale', $app['encrypter']->getKey()).'tr';
    $localeCookie = (string) $app['encrypter']->encrypt($localeValue, false);
    $before = $sessionCount();
    $tr = $handle('GET', $tenantUrl.'/', [], ['menuvilla_locale' => $localeCookie]);
    if ($tr['status'] !== 200 || ! str_contains($tr['body'], 'lang="tr"')) {
        $fail('TR locale regression');
    }
    if ($sessionCount() !== $before || $tr['writes'] !== []) {
        $fail('TR menu created session/writes');
    }

    // Public requests above must never create session rows. Record the
    // count before exercising the stateful /locale endpoint below.
    $publicSessionTotal = $sessionCount();

    // 6. /locale CSRF stays enforced: bare and mismatched posts are 419.
    $bare = $handle('POST', $baseUrl.'/locale', ['locale' => 'tr']);
    if ($bare['status'] !== 419) {
        $fail('bare /locale must be 419, got '.$bare['status']);
    }
    $mismatch = $handle('POST', $baseUrl.'/locale', ['locale' => 'tr', '_token' => str_repeat('a', 40)], [
        'menuvilla_public_token' => $publicCookie,
    ]);
    if ($mismatch['status'] !== 419) {
        $fail('mismatched public token must be 419, got '.$mismatch['status']);
    }

    // 7. Valid stateless public token bridge on /locale: 302 + locale cookie set,
    //    and the response still carries the normal session cookie (web stack kept).
    $good = $handle('POST', $baseUrl.'/locale', ['locale' => 'tr', '_token' => $publicToken], [
        'menuvilla_public_token' => $publicCookie,
    ]);
    if ($good['status'] !== 302) {
        $fail('valid /locale post failed with status '.$good['status']);
    }
    if (! isset($good['raw_cookies']['menuvilla_locale'])) {
        $fail('valid /locale post did not set menuvilla_locale');
    }
    if (! in_array($sessionCookieName, $good['cookie_names'], true)) {
        $fail('valid /locale post did not keep the session stack');
    }
    $hostParts = parse_url($good['location']);
    if (($hostParts['host'] ?? null) !== $baseDomain) {
        $fail('locale redirect left the same host: '.$good['location']);
    }

    $result['checks'] = [
        'landing' => 'stateless',
        'demo' => 'stateless',
        'menu' => 'stateless',
        'page' => 'stateless',
        'tr_locale' => 'ok',
        'bare_locale_csrf' => $bare['status'],
        'valid_locale_csrf' => $good['status'],
        'session_total_after_public_requests' => $publicSessionTotal,
        'session_total_after_locale' => $sessionCount(),
    ];
    $result['ok'] = true;
} catch (Throwable $e) {
    $result['detail'] = 'probe failed: '.$e::class.': '.mb_substr($e->getMessage(), 0, 300);
} finally {
    try {
        if (is_int($tenantId) && $tenantId > 0) {
            DB::table('page_blocks')->where('tenant_id', $tenantId)->delete();
            DB::table('pages')->where('tenant_id', $tenantId)->delete();
            DB::table('products')->where('tenant_id', $tenantId)->delete();
            DB::table('categories')->where('tenant_id', $tenantId)->delete();
            DB::table('tenants')->where('id', $tenantId)->delete();
        }
        $sessionIdsAfter = DB::table('sessions')->pluck('id')->all();
        $created = array_values(array_diff($sessionIdsAfter, $sessionIdsBefore));
        if ($created !== []) {
            DB::table('sessions')->whereIn('id', $created)->delete();
        }
    } catch (Throwable $e) {
        if ($result['detail'] === '') {
            $result['detail'] = 'cleanup failed: '.$e::class;
        }
    }
}
$finish($result);
PHP;

        $dir = sys_get_temp_dir().'/opencode/wsb-probe-'.bin2hex(random_bytes(6));
        mkdir($dir, 0777, true);

        try {
            file_put_contents($dir.'/probe.php', $script);

            $path = getenv('PATH');
            $dbConfig = (array) config('database.connections.'.config('database.default'));
            $env = [
                'PATH' => is_string($path) && $path !== '' ? $path : '/usr/bin:/bin',
                'APP_ENV' => 'local',
                'APP_DEBUG' => 'false',
                'APP_KEY' => (string) config('app.key'),
                'APP_URL' => 'http://'.(string) config('app.base_domain'),
                'BASE_DOMAIN' => (string) config('app.base_domain'),
                'APP_MAINTENANCE_DRIVER' => 'file',
                'BCRYPT_ROUNDS' => '4',
                'CACHE_STORE' => 'array',
                'CACHE_LIMITER_STORE' => 'array',
                'DB_CONNECTION' => 'pgsql',
                'DB_HOST' => (string) ($dbConfig['host'] ?? '127.0.0.1'),
                'DB_PORT' => (string) ($dbConfig['port'] ?? '55432'),
                'DB_DATABASE' => (string) ($dbConfig['database'] ?? ''),
                'DB_USERNAME' => (string) ($dbConfig['username'] ?? ''),
                'DB_PASSWORD' => (string) ($dbConfig['password'] ?? ''),
                'DB_URL' => '',
                'MAIL_MAILER' => 'array',
                'QUEUE_CONNECTION' => 'sync',
                'SESSION_DRIVER' => 'database',
                'SESSION_SECURE_COOKIE' => 'false',
                'SUBSCRIPTIONS_LEGACY_CUTOFF' => '2030-01-01 00:00:00',
                'PULSE_ENABLED' => 'false',
                'TELESCOPE_ENABLED' => 'false',
                'NIGHTWATCH_ENABLED' => 'false',
                'WSB_BASE_PATH' => base_path(),
                'WSB_TOKEN' => bin2hex(random_bytes(6)),
            ];

            $pipes = [];
            $proc = proc_open([PHP_BINARY, $dir.'/probe.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
            $this->assertIsResource($proc, 'Could not spawn the stateless probe.');

            $stdout = is_resource($pipes[1]) ? stream_get_contents($pipes[1]) : false;
            $stderr = is_resource($pipes[2]) ? stream_get_contents($pipes[2]) : false;
            foreach ($pipes as $pipe) {
                if (is_resource($pipe)) {
                    fclose($pipe);
                }
            }
            $exit = proc_close($proc);

            $this->assertSame(0, $exit, 'Probe failed: '.(string) $stderr.' '.(string) $stdout);
            /** @var mixed $decoded */
            $decoded = json_decode((string) $stdout, true);
            $this->assertIsArray($decoded, 'Probe returned no JSON: '.(string) $stdout.' '.(string) $stderr);
            $this->assertArrayHasKey('ok', $decoded);
            $this->assertIsBool($decoded['ok']);
            $detail = $decoded['detail'] ?? '';
            $this->assertIsString($detail);
            $checks = $decoded['checks'] ?? [];
            $this->assertIsArray($checks);

            return ['ok' => $decoded['ok'], 'detail' => $detail, 'checks' => $checks];
        } finally {
            @unlink($dir.'/probe.php');
            @rmdir($dir);
        }
    }

    public function test_real_kernel_stateless_requests_create_no_database_sessions_and_locale_csrf_bridge_works(): void
    {
        $result = $this->runStatelessProbe();

        $this->assertTrue($result['ok'], 'Stateless real-kernel probe failed: '.$result['detail']);
        $this->assertSame('stateless', $result['checks']['landing'] ?? null);
        $this->assertSame('stateless', $result['checks']['menu'] ?? null);
        $this->assertSame(419, $result['checks']['bare_locale_csrf'] ?? null);
        $this->assertSame(302, $result['checks']['valid_locale_csrf'] ?? null);
        $this->assertSame(0, $result['checks']['session_total_after_public_requests'] ?? null);
    }
}
