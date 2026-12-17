<?php

declare(strict_types=1);

namespace Tests\Feature\Hardening;

use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;

/**
 * SEC-003: a password reset revokes pre-reset sessions.
 *
 * Mirrors reality with the database session driver (the production
 * driver): device 1 logs in and its session cookie is captured from the
 * login response (decrypted to the plain session id, replayed through
 * withCookie like a browser would). Guards are forgotten between phases
 * so authentication re-resolves from the persisted session — exactly
 * like a fresh PHP request — instead of the test-process guard cache.
 * The password is then reset through the guest flow (device 2);
 * presenting device 1's cookie afterwards must redirect to the tenant
 * login (AuthenticateSession hash mismatch), never reach /yonetim.
 */
class SessionRevocationTest extends TestCase
{
    use MakesTenantRequests;

    public function test_pre_reset_session_is_revoked_after_password_reset(): void
    {
        // Persisted sessions are the point of the exercise.
        config(['session.driver' => 'database']);

        $made = $this->businessWithPassword('acme');

        $login = $this->post($this->tenantHost('acme', '/yonetim/giris'), [
            'email' => $made['owner']->email,
            'password' => 'dogru-sifre-123',
        ]);

        $login->assertRedirect($this->tenantHost('acme', '/yonetim'));

        $cookieName = (string) config('session.cookie');
        $sessionId = $this->plainSessionIdFrom($login, $cookieName);

        // Device 1, fresh-request semantics: replay its cookie only.
        $this->freshClientState([$cookieName => $sessionId]);

        $this->get($this->tenantHost('acme', '/yonetim'))->assertOk();

        // Device 2 (guest): reset the password via the real token flow.
        $this->freshClientState();

        $token = Password::createToken($made['owner']->fresh());

        $this->post($this->tenantHost('acme', '/yonetim/sifre-sifirla'), [
            'token' => $token,
            'email' => $made['owner']->email,
            'password' => 'yepyeni-sifre-456',
            'password_confirmation' => 'yepyeni-sifre-456',
        ])->assertRedirect($this->tenantHost('acme', '/yonetim/giris'));

        // Device 1 returns with its pre-reset cookie: revoked.
        $this->freshClientState([$cookieName => $sessionId]);

        $this->get($this->tenantHost('acme', '/yonetim'))
            ->assertRedirect($this->tenantHost('acme', '/yonetim/giris'));

        // Review fix: the stale cookie must NOT lock the owner out of
        // their own PUBLIC menu (AuthenticateSession is management-only).
        $this->get($this->tenantHost('acme', '/'))->assertOk();

        // And the new password still works from a clean state.
        $this->freshClientState();

        $this->post($this->tenantHost('acme', '/yonetim/giris'), [
            'email' => $made['owner']->email,
            'password' => 'yepyeni-sifre-456',
        ])->assertRedirect($this->tenantHost('acme', '/yonetim'));
    }

    public function test_pre_reset_session_without_password_fingerprint_is_revoked_after_password_reset(): void
    {
        config(['session.driver' => 'database']);

        $made = $this->businessWithPassword('acme');

        $login = $this->post($this->tenantHost('acme', '/yonetim/giris'), [
            'email' => $made['owner']->email,
            'password' => 'dogru-sifre-123',
        ]);

        $login->assertRedirect($this->tenantHost('acme', '/yonetim'));

        $cookieName = (string) config('session.cookie');
        $sessionId = $this->plainSessionIdFrom($login, $cookieName);

        // A session persisted before AuthenticateSession's fingerprint
        // existed (older deploy / unbound legacy row): the middleware would
        // otherwise seed the hash from the NEW password on the first
        // management request and keep the session alive.
        $table = (string) config('session.table', 'sessions');
        $stored = (string) DB::table($table)->where('id', $sessionId)->value('payload');
        /** @var array<string, mixed> $payload */
        $payload = json_decode((string) base64_decode($stored), true);
        unset($payload['password_hash_web']);
        DB::table($table)->where('id', $sessionId)->update([
            'payload' => base64_encode((string) json_encode($payload)),
        ]);

        $this->freshClientState();

        $token = Password::createToken($made['owner']->fresh());

        $this->post($this->tenantHost('acme', '/yonetim/sifre-sifirla'), [
            'token' => $token,
            'email' => $made['owner']->email,
            'password' => 'yepyeni-sifre-456',
            'password_confirmation' => 'yepyeni-sifre-456',
        ])->assertRedirect($this->tenantHost('acme', '/yonetim/giris'));

        $this->freshClientState([$cookieName => $sessionId]);

        $this->get($this->tenantHost('acme', '/yonetim'))
            ->assertRedirect($this->tenantHost('acme', '/yonetim/giris'));
    }

    public function test_old_password_no_longer_authenticates_after_reset(): void
    {
        $made = $this->businessWithPassword('acme');
        $token = Password::createToken($made['owner']);

        $this->post($this->tenantHost('acme', '/yonetim/sifre-sifirla'), [
            'token' => $token,
            'email' => $made['owner']->email,
            'password' => 'yepyeni-sifre-456',
            'password_confirmation' => 'yepyeni-sifre-456',
        ])->assertRedirect($this->tenantHost('acme', '/yonetim/giris'));

        $this->post($this->tenantHost('acme', '/yonetim/giris'), [
            'email' => $made['owner']->email,
            'password' => 'dogru-sifre-123',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    /**
     * Reset in-process client state between phases: forget cached guards,
     * flush the singleton session store (its attributes survive handler
     * misses within one test process) and set the cookies to replay.
     *
     * @param  array<string, string>  $cookies
     */
    private function freshClientState(array $cookies = []): void
    {
        Auth::forgetGuards();
        session()->flush();
        $this->defaultCookies = $cookies;
    }

    /**
     * Extract the plain session id from a response's (encrypted) session
     * cookie, mirroring EncryptCookies' decrypt + prefix validation.
     */
    private function plainSessionIdFrom(mixed $response, string $cookieName): string
    {
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getName() === $cookieName) {
                $decrypted = decrypt((string) $cookie->getValue(), false);
                $plain = CookieValuePrefix::validate(
                    $cookieName,
                    $decrypted,
                    app('encrypter')->getAllKeys()
                );

                $this->assertNotEmpty($plain);

                return (string) $plain;
            }
        }

        $this->fail("Session cookie [{$cookieName}] not found on the login response.");
    }
}
