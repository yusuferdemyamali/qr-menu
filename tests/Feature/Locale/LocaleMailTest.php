<?php

namespace Tests\Feature\Locale;

use App\Modules\Auth\Notifications\TenantResetPasswordNotification;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;

/**
 * i18n Phase 01: reset mail renders in the RECIPIENT's locale.
 *
 * users.locale wins, then the request's host-only locale cookie, then 'en'.
 * The notification carries an explicit per-recipient locale so one
 * recipient's language can never leak into another's mail.
 */
class LocaleMailTest extends TestCase
{
    use MakesTenantRequests;

    public function test_notification_carries_recipient_stored_locale(): void
    {
        Notification::fake();

        $made = $this->makeBusiness('acme', 'owner@acme.test');
        $made['owner']->forceFill(['locale' => 'tr'])->save();

        $this->postTenant($this->tenantHost('acme', '/yonetim/sifremi-unuttum'), [
            'email' => 'owner@acme.test',
        ])->assertSessionHas('status');

        Notification::assertSentTo(
            $made['owner'],
            TenantResetPasswordNotification::class,
            function (TenantResetPasswordNotification $notification): bool {
                return $notification->locale === 'tr';
            }
        );
    }

    public function test_cookie_locale_used_when_user_has_none(): void
    {
        Notification::fake();

        $made = $this->makeBusiness('acme', 'owner@acme.test');

        // Guest cookie tr, user row unset: cookie wins.
        $this->withCookie('menuvilla_locale', 'tr')
            ->postTenant($this->tenantHost('acme', '/yonetim/sifremi-unuttum'), [
                'email' => 'owner@acme.test',
            ])
            ->assertSessionHas('status');

        Notification::assertSentTo(
            $made['owner'],
            TenantResetPasswordNotification::class,
            function (TenantResetPasswordNotification $notification): bool {
                return $notification->locale === 'tr';
            }
        );
    }

    public function test_default_en_when_no_user_locale_and_no_cookie(): void
    {
        Notification::fake();

        $made = $this->makeBusiness('acme', 'owner@acme.test');

        $this->postTenant($this->tenantHost('acme', '/yonetim/sifremi-unuttum'), [
            'email' => 'owner@acme.test',
        ])->assertSessionHas('status');

        Notification::assertSentTo(
            $made['owner'],
            TenantResetPasswordNotification::class,
            function (TenantResetPasswordNotification $notification): bool {
                return $notification->locale === 'en';
            }
        );
    }

    public function test_stored_locale_wins_over_cookie_and_renders_own_subject(): void
    {
        $made = $this->makeBusiness('acme', 'owner@acme.test');
        $made['owner']->forceFill(['locale' => 'en'])->save();

        // Even with a tr cookie present, the stored en locale is used.
        Notification::fake();
        $this->withCookie('menuvilla_locale', 'tr')
            ->postTenant($this->tenantHost('acme', '/yonetim/sifremi-unuttum'), [
                'email' => 'owner@acme.test',
            ]);

        Notification::assertSentTo(
            $made['owner'],
            TenantResetPasswordNotification::class,
            function (TenantResetPasswordNotification $notification): bool {
                return $notification->locale === 'en';
            }
        );

        // Rendered mail resolves its copy via translation keys under the
        // sender-applied notification locale (withLocale). Direct toMail
        // calls below mirror that by setting the app locale first; each
        // recipient's subject stays in their own language.
        app()->setLocale('tr');
        $trSubject = (new TenantResetPasswordNotification('tok-tr'))->toMail($made['owner'])->subject;

        app()->setLocale('en');
        $enSubject = (new TenantResetPasswordNotification('tok-en'))->toMail($made['owner'])->subject;

        $this->assertSame('Şifre sıfırlama bağlantınız', $trSubject);
        $this->assertSame('Your password reset link', $enSubject);
        $this->assertSame('en', app()->getLocale());
    }

    public function test_preferred_locale_falls_back_to_en(): void
    {
        $made = $this->makeBusiness('acme');

        $this->assertSame('en', $made['owner']->preferredLocale());

        $made['owner']->forceFill(['locale' => 'tr'])->save();

        $this->assertSame('tr', $made['owner']->fresh()->preferredLocale());
    }
}
