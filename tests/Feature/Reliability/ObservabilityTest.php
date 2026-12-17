<?php

declare(strict_types=1);

namespace Tests\Feature\Reliability;

use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Log;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;

/**
 * WS-E / REL-001: correlation IDs and bounded slow-request/security-event
 * logging — with a hard guarantee that secrets (passwords, reset tokens,
 * credentials) never reach the log context.
 */
class ObservabilityTest extends TestCase
{
    use MakesTenantRequests {
        setUp as private setUpTenantRequests;
    }

    protected function setUp(): void
    {
        $this->setUpTenantRequests();
    }

    private function baseUrl(string $path): string
    {
        return 'http://'.config('app.base_domain').$path;
    }

    public function test_every_response_carries_a_generated_request_id(): void
    {
        $response = $this->get($this->baseUrl('/up'));

        $response->assertStatus(200);
        $this->assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/',
            (string) $response->headers->get('X-Request-Id'),
        );
    }

    public function test_valid_inbound_request_id_is_correlated_and_invalid_is_regenerated(): void
    {
        $this->get($this->baseUrl('/up'), ['X-Request-Id' => 'ws-e-correlation-123'])
            ->assertHeader('X-Request-Id', 'ws-e-correlation-123');

        $regenerated = $this->get($this->baseUrl('/up'), ['X-Request-Id' => 'not valid !!'])
            ->headers->get('X-Request-Id');

        $this->assertNotSame('not valid !!', $regenerated);
        $this->assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/',
            (string) $regenerated,
        );
    }

    /**
     * Point a Monolog stream channel at a temp file and return its path.
     * (Laravel 13 has no Log::fake(); the file contents are the evidence.)
     */
    private function captureChannelToFile(string $channel, array $overrides): string
    {
        $file = sys_get_temp_dir().'/ws-e-log-'.uniqid('', true).'.log';

        $base = array_merge(
            (array) config("logging.channels.{$channel}"),
            $overrides,
            ['handler_with' => array_merge(
                (array) config("logging.channels.{$channel}.handler_with", []),
                ['stream' => $file],
            ), 'level' => 'debug'],
        );

        if ($channel === 'single') {
            $base['path'] = $file;
        }

        config(["logging.channels.{$channel}" => $base]);

        return $file;
    }

    private function readAndDelete(string $file): string
    {
        $content = is_file($file) ? (string) file_get_contents($file) : '';

        if (is_file($file)) {
            unlink($file);
        }

        return $content;
    }

    public function test_slow_request_is_logged_with_route_pattern_and_never_with_path_secrets(): void
    {
        config(['observability.slow_request_ms' => 1]);
        $file = $this->captureChannelToFile('single', []);
        Log::setDefaultDriver('single');

        $this->makeBusiness('acme');

        // The reset-token segment is part of the raw path; only the route
        // pattern ("...{token}") may ever reach the log.
        $this->get($this->tenantHost('acme', '/yonetim/sifre-sifirla/gizli-reset-token-123'));

        $content = $this->readAndDelete($file);

        $this->assertStringContainsString('http.slow_request', $content);
        $this->assertStringContainsString('{token}', $content);
        $this->assertStringNotContainsString('gizli-reset-token-123', $content);
        $this->assertMatchesRegularExpression('/"duration_ms":\d+/', $content);
    }

    public function test_health_probes_are_excluded_from_slow_request_logging(): void
    {
        config(['observability.slow_request_ms' => 1]);
        $file = $this->captureChannelToFile('single', []);
        Log::setDefaultDriver('single');

        $this->get($this->baseUrl('/up'));
        $this->getJson($this->baseUrl('/ready'));

        $content = $this->readAndDelete($file);

        $this->assertStringNotContainsString('http.slow_request', $content);
    }

    public function test_security_events_are_logged_without_credentials_or_passwords(): void
    {
        $made = $this->businessWithPassword('acme');
        $file = $this->captureChannelToFile('security', []);

        event(new Login('web', $made['owner'], false));
        event(new Failed('web', null, [
            'email' => $made['owner']->email,
            'password' => 'PLAINTEXT-SECRET-DO-NOT-LOG',
        ]));

        $content = $this->readAndDelete($file);

        $this->assertStringContainsString('auth.login', $content);
        $this->assertSame(1, substr_count($content, 'auth.login'), 'Listener must be registered exactly once.');
        $this->assertStringContainsString('"user_id":'.$made['owner']->id, $content);
        $this->assertStringContainsString('auth.failed', $content);
        // Hard rule: no credentials, passwords or emails in the trail.
        $this->assertStringNotContainsString('PLAINTEXT-SECRET-DO-NOT-LOG', $content);
        $this->assertStringNotContainsString($made['owner']->email, $content);
        $this->assertStringNotContainsString('password', $content);
    }
}
