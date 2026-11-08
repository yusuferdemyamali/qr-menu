<?php

namespace Tests\Feature\Tenancy;

use App\Models\User;
use App\Modules\Auth\Notifications\TenantResetPasswordNotification;
use App\Modules\Tenancy\TenantUrl;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TenantUrlPortTest extends TestCase
{
    use MakesTenantRequests;

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function configuredUrls(): iterable
    {
        foreach ([
            'http://configured.invalid:8000' => 'http://%s:8000',
            'https://configured.invalid:8443' => 'https://%s:8443',
            'http://configured.invalid:80' => 'http://%s',
            'https://configured.invalid:443' => 'https://%s',
            'http://configured.invalid' => 'http://%s',
            'https://configured.invalid' => 'https://%s',
        ] as $appUrl => $authority) {
            foreach ([false, true] as $inertia) {
                yield $appUrl.($inertia ? ' Inertia' : ' HTML') => [$appUrl, $authority, $inertia];
            }
        }
    }

    #[DataProvider('configuredUrls')]
    public function test_configured_port_is_preserved_through_auth_flows(string $appUrl, string $authority, bool $inertia): void
    {
        config(['app.url' => $appUrl]);
        Notification::fake();

        $root = sprintf($authority, config('app.base_domain'));
        $tenant = sprintf($authority, 'acme.'.config('app.base_domain'));
        $headers = $inertia ? ['X-Inertia' => 'true'] : [];

        $this->assertSame($root.'/', TenantUrl::root());
        $this->assertSame($root.'/giris', TenantUrl::root('/giris'));
        $this->assertSame($tenant.'/', TenantUrl::to('acme'));
        $this->assertSame($tenant.'/yonetim/giris', TenantUrl::to('acme', '/yonetim/giris'));

        $registration = $this->post($root.'/kayit', [
            'business_name' => 'Acme Cafe',
            'slug' => 'acme',
            'name' => 'Ayşe Yılmaz',
            'email' => 'owner@acme.test',
            'password' => 'gizli-sifre-123',
            'password_confirmation' => 'gizli-sifre-123',
        ], $headers);
        $lookup = $this->post($root.'/giris', ['slug' => 'acme'], $headers);

        foreach ([$registration, $lookup] as $response) {
            if ($inertia) {
                $response->assertStatus(409)->assertHeader('X-Inertia-Location', $tenant.'/yonetim/giris');
            } else {
                $response->assertRedirect($tenant.'/yonetim/giris');
            }
        }

        $owner = User::query()->where('email', 'owner@acme.test')->firstOrFail();
        $this->assertSame($tenant.'/', TenantUrl::to($owner->tenant));

        $this->get($tenant.'/yonetim')->assertRedirect($tenant.'/yonetim/giris');
        $this->post($tenant.'/yonetim/giris', [
            'email' => $owner->email,
            'password' => 'gizli-sifre-123',
        ])->assertRedirect($tenant.'/yonetim');
        $this->get($tenant.'/yonetim/giris')->assertRedirect($tenant.'/yonetim');
        $this->post($tenant.'/yonetim/cikis')->assertRedirect($tenant.'/yonetim/giris');
        $this->assertGuest();

        $this->from($tenant.'/yonetim/sifremi-unuttum')
            ->post($tenant.'/yonetim/sifremi-unuttum', ['email' => $owner->email])
            ->assertRedirect($tenant.'/yonetim/sifremi-unuttum');

        Notification::assertSentTo($owner, TenantResetPasswordNotification::class,
            function (TenantResetPasswordNotification $notification) use ($owner, $tenant): bool {
                $url = $notification->toMail($owner)->actionUrl;
                $this->assertStringStartsWith($tenant.'/yonetim/sifre-sifirla/', $url);
                $this->assertStringEndsWith('?email='.urlencode($owner->email), $url);

                return true;
            });

        $this->post($tenant.'/yonetim/sifre-sifirla', [
            'email' => $owner->email,
            'token' => Password::createToken($owner),
            'password' => 'yepyeni-sifre-456',
            'password_confirmation' => 'yepyeni-sifre-456',
        ])->assertRedirect($tenant.'/yonetim/giris');
        $this->assertGuest();
    }
}
