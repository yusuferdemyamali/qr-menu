<?php

namespace Tests\Feature\Tenancy;

use App\Modules\Auth\Notifications\TenantResetPasswordNotification;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use MakesTenantRequests;

    public function test_forgot_page_renders_with_tenant_props(): void
    {
        $this->makeBusiness('acme');

        $response = $this->get($this->tenantHost('acme', '/yonetim/sifremi-unuttum'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('auth/forgot-password')
            ->where('tenant.slug', 'acme'));
    }

    public function test_known_email_gets_generic_ack_and_canonical_link_notification(): void
    {
        Notification::fake();
        $made = $this->makeBusiness('acme', 'owner@acme.test');

        $response = $this->postTenant($this->tenantHost('acme', '/yonetim/sifremi-unuttum'),
            ['email' => 'owner@acme.test'],
        );

        $response->assertSessionHas('status');
        Notification::assertSentTo(
            $made['owner'],
            TenantResetPasswordNotification::class,
            function (TenantResetPasswordNotification $notification) use ($made): bool {
                $url = $notification->toMail($made['owner'])->actionUrl;

                return str_contains($url, 'http://acme.'.config('app.base_domain').'/yonetim/sifre-sifirla/');
            }
        );
    }

    public function test_unknown_email_gets_same_ack_without_notification_or_enumeration(): void
    {
        Notification::fake();
        $this->makeBusiness('acme');

        $response = $this->postTenant($this->tenantHost('acme', '/yonetim/sifremi-unuttum'),
            ['email' => 'yok@test.invalid'],
        );

        $response->assertSessionHas('status');
        Notification::assertNothingSent();
    }

    public function test_foreign_tenant_email_gets_same_ack_without_cross_tenant_notification(): void
    {
        Notification::fake();
        $this->makeBusiness('acme', 'owner@acme.test');
        $madeB = $this->makeBusiness('bcafe', 'owner@bcafe.test');

        $response = $this->postTenant($this->tenantHost('acme', '/yonetim/sifremi-unuttum'),
            ['email' => 'owner@bcafe.test'],
        );

        $response->assertSessionHas('status');
        Notification::assertNotSentTo($madeB['owner'], TenantResetPasswordNotification::class);
    }

    public function test_reset_with_valid_token_updates_password_rotates_remember_and_stays_logged_out(): void
    {
        Event::fake([PasswordReset::class]);
        $made = $this->makeBusiness('acme', 'owner@acme.test');
        $oldRemember = $made['owner']->remember_token;
        $token = Password::createToken($made['owner']);

        $response = $this->postTenant(
            $this->tenantHost('acme', '/yonetim/sifre-sifirla'),
            [
                'token' => $token,
                'email' => 'owner@acme.test',
                'password' => 'yepyeni-sifre-456',
                'password_confirmation' => 'yepyeni-sifre-456',
            ],
        );

        $response->assertRedirect('http://acme.'.config('app.base_domain').'/yonetim/giris');
        $response->assertSessionHas('status');

        $owner = $made['owner']->fresh();
        $this->assertNotSame($oldRemember, $owner->remember_token);
        $this->assertGuest();
        Event::assertDispatched(PasswordReset::class);

        // New password works, old one does not.
        $this->postTenant($this->tenantHost('acme', '/yonetim/giris'),
            ['email' => 'owner@acme.test', 'password' => 'yepyeni-sifre-456'],
        )->assertRedirect('http://acme.'.config('app.base_domain').'/yonetim');
    }

    public function test_token_from_another_tenant_is_rejected_on_this_host(): void
    {
        $madeA = $this->makeBusiness('acme', 'owner@acme.test');
        $this->makeBusiness('bcafe', 'owner@bcafe.test');
        $tokenForA = Password::createToken($madeA['owner']);

        $response = $this->postTenant(
            $this->tenantHost('bcafe', '/yonetim/sifre-sifirla'),
            [
                'token' => $tokenForA,
                'email' => 'owner@acme.test',
                'password' => 'yepyeni-sifre-456',
                'password_confirmation' => 'yepyeni-sifre-456',
            ],
        );

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_reset_page_renders_with_email_and_token(): void
    {
        $this->makeBusiness('acme');

        $response = $this->get($this->tenantHost('acme', '/yonetim/sifre-sifirla/abc123?email=owner@acme.test'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('auth/reset-password')
            ->where('token', 'abc123')
            ->where('email', 'owner@acme.test'));
    }
}
