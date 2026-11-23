<?php

declare(strict_types=1);

namespace Tests\Feature\PlatformAdmin;

use App\Console\Commands\CreatePlatformAdmin;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\TestCase;

class PlatformAdminCommandTest extends TestCase
{
    use MakesTenantRequests;

    public function test_command_creates_verified_platform_admin_with_null_tenant(): void
    {
        $this->mockArtisan('platform:admin:create', [
            'email' => '  Yonetici@Test.INVALID  ',
            '--name' => 'Platform Yöneticisi',
        ])
            ->expectsQuestion('Şifre (en az 12 karakter)', 'guclu-sifre-1234')
            ->expectsQuestion('Şifre (tekrar)', 'guclu-sifre-1234')
            ->doesntExpectOutputToContain('guclu-sifre-1234')
            ->assertExitCode(0);

        $admin = User::query()->where('email', 'yonetici@test.invalid')->first();
        $this->assertNotNull($admin);
        $this->assertSame(User::ROLE_PLATFORM_ADMIN, $admin->role);
        $this->assertNull($admin->tenant_id);
        $this->assertNotNull($admin->email_verified_at);
        $this->assertSame('Platform Yöneticisi', $admin->name);
        $this->assertNotSame('guclu-sifre-1234', $admin->password);
        $this->assertTrue(Hash::check('guclu-sifre-1234', $admin->password));
    }

    public function test_command_refuses_existing_email_of_any_role_without_promotion(): void
    {
        $made = $this->makeBusiness('acme');

        $this->mockArtisan('platform:admin:create', [
            'email' => 'owner@acme.test',
            '--name' => 'Sızma Yönetici',
        ])
            ->expectsQuestion('Şifre (en az 12 karakter)', 'guclu-sifre-1234')
            ->expectsQuestion('Şifre (tekrar)', 'guclu-sifre-1234')
            ->assertExitCode(1);

        $this->assertSame(User::ROLE_TENANT_OWNER, $made['owner']->fresh()->role);
        $this->assertSame($made['tenant']->getKey(), $made['owner']->fresh()->tenant_id);
        $this->assertSame(0, User::query()->where('role', User::ROLE_PLATFORM_ADMIN)->count());
    }

    public function test_command_refuses_existing_admin_email(): void
    {
        User::factory()->platformAdmin()->create(['email' => 'admin@test.invalid']);

        $this->mockArtisan('platform:admin:create', [
            'email' => 'admin@test.invalid',
            '--name' => 'İkinci Yönetici',
        ])
            ->expectsQuestion('Şifre (en az 12 karakter)', 'guclu-sifre-1234')
            ->expectsQuestion('Şifre (tekrar)', 'guclu-sifre-1234')
            ->assertExitCode(1);

        $this->assertSame(1, User::query()->where('email', 'admin@test.invalid')->count());
    }

    public function test_command_refuses_short_and_mismatched_passwords(): void
    {
        $this->mockArtisan('platform:admin:create', [
            'email' => 'kisa@test.invalid',
            '--name' => 'Kısa Şifre',
        ])
            ->expectsQuestion('Şifre (en az 12 karakter)', 'kisa123')
            ->expectsQuestion('Şifre (tekrar)', 'kisa123')
            ->assertExitCode(1);

        $this->assertNull(User::query()->where('email', 'kisa@test.invalid')->first());

        $this->mockArtisan('platform:admin:create', [
            'email' => 'uyusmaz@test.invalid',
            '--name' => 'Uyuşmaz Şifre',
        ])
            ->expectsQuestion('Şifre (en az 12 karakter)', 'guclu-sifre-1234')
            ->expectsQuestion('Şifre (tekrar)', 'baska-sifre-5678')
            ->assertExitCode(1);

        $this->assertNull(User::query()->where('email', 'uyusmaz@test.invalid')->first());
    }

    public function test_command_refuses_invalid_email_and_name(): void
    {
        $this->mockArtisan('platform:admin:create', [
            'email' => 'not-an-email',
            '--name' => 'Geçersiz Eposta',
        ])->assertExitCode(1);

        $this->assertNull(User::query()->where('name', 'Geçersiz Eposta')->first());

        $this->mockArtisan('platform:admin:create', [
            'email' => 'bos-isim@test.invalid',
            '--name' => '   ',
        ])
            ->expectsQuestion('Ad Soyad', '   ')
            ->assertExitCode(1);

        $this->assertNull(User::query()->where('email', 'bos-isim@test.invalid')->first());
        $this->assertSame(0, User::query()->where('role', User::ROLE_PLATFORM_ADMIN)->count());
    }

    public function test_command_has_no_password_option_and_refuses_non_interactive(): void
    {
        $command = new CreatePlatformAdmin;

        $this->assertFalse($command->getDefinition()->hasOption('password'));

        $exit = $this->realArtisan('platform:admin:create', [
            'email' => 'etkilesimsiz@test.invalid',
            '--name' => 'Etkileşimsiz',
            '--no-interaction' => true,
        ]);

        $this->assertSame(1, $exit);
        $this->assertNull(User::query()->where('email', 'etkilesimsiz@test.invalid')->first());
    }
}
