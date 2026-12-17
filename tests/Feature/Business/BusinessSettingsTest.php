<?php

namespace Tests\Feature\Business;

use App\Models\User;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\Support\ActivatesSubscriptions;
use Tests\TestCase;

class BusinessSettingsTest extends TestCase
{
    use ActivatesSubscriptions;
    use MakesTenantRequests {
        setUp as protected traitSetUp;
    }

    protected function setUp(): void
    {
        $this->traitSetUp();

        config(['business.media_disk' => 'local']);
        Storage::fake('local');
    }

    /**
     * @return TestResponse<SymfonyResponse>
     */
    private function loginAsOwner(Tenant $tenant, User $owner): TestResponse
    {
        return $this->postTenant(
            $this->tenantHost($tenant, '/yonetim/giris'),
            ['email' => $owner->email, 'password' => 'dogru-sifre-123'],
        );
    }

    private function png(string $name = 'logo.png', int $width = 100, int $height = 100): UploadedFile
    {
        return UploadedFile::fake()->image($name, $width, $height);
    }

    private function oversizedPng(string $name, int $kilobytes): UploadedFile
    {
        $file = UploadedFile::fake()->image($name, 100, 100);
        $path = $file->getRealPath();
        $this->assertNotFalse($path);
        file_put_contents($path, str_repeat('0', $kilobytes * 1024), FILE_APPEND);
        clearstatcache(true, $path);

        return $file;
    }

    public function test_guest_cannot_open_or_update_settings(): void
    {
        $this->makeBusiness('acme');
        $this->activateTenant('acme');

        $this->get($this->tenantHost('acme', '/yonetim/isletme-ayarlari'))
            ->assertRedirect('http://acme.'.config('app.base_domain').'/yonetim/giris');

        $this->patch($this->tenantHost('acme', '/yonetim/isletme-ayarlari'), ['name' => 'X'])
            ->assertRedirect('http://acme.'.config('app.base_domain').'/yonetim/giris');
    }

    public function test_settings_page_renders_contract_props(): void
    {
        $made = $this->businessWithPassword('acme');
        $this->activateTenant('acme');
        $this->loginAsOwner($made['tenant'], $made['owner'])->assertRedirect();

        $this->get($this->tenantHost('acme', '/yonetim/isletme-ayarlari'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('business/settings')
                ->where('tenant.slug', 'acme')
                ->where('owner.email', 'owner@acme.test')
                ->where('profile.slug', 'acme')
                ->where('profile.description', null)
                ->where('profile.logo_url', null)
                ->where('profile.cover_url', null));
    }

    public function test_owner_updates_name_and_description_with_303_and_flash(): void
    {
        $made = $this->businessWithPassword('acme');
        $this->activateTenant('acme');
        $other = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');
        $this->loginAsOwner($made['tenant'], $made['owner'])->assertRedirect();

        // Multipart POST with _method spoof, exactly like the frontend sends.
        $response = $this->post($this->tenantHost('acme', '/yonetim/isletme-ayarlari'), [
            '_method' => 'PATCH',
            'name' => '  Yeni Kafe Adı  ',
            'description' => 'Sade menü, sıcak servis.',
        ]);

        $response->assertStatus(303);
        $response->assertRedirect('/yonetim/isletme-ayarlari');
        $response->assertSessionHas('status', 'Business details saved.');

        $fresh = $made['tenant']->fresh();
        $this->assertSame('Yeni Kafe Adı', $fresh->name);
        $this->assertSame('Sade menü, sıcak servis.', $fresh->description);

        // Other business untouched.
        $this->assertSame('bcafe', $other['tenant']->fresh()->slug);
        $this->assertNotSame('Yeni Kafe Adı', $other['tenant']->fresh()->name);
    }

    public function test_blank_name_and_long_description_are_rejected(): void
    {
        $made = $this->businessWithPassword('acme');
        $this->activateTenant('acme');
        $this->loginAsOwner($made['tenant'], $made['owner'])->assertRedirect();

        $this->patch($this->tenantHost('acme', '/yonetim/isletme-ayarlari'), [
            'name' => '   ',
            'description' => str_repeat('a', 1001),
        ])->assertSessionHasErrors(['name', 'description']);

        $fresh = $made['tenant']->fresh();
        $this->assertSame($made['tenant']->name, $fresh->name);
    }

    public function test_slug_and_server_fields_are_rejected_and_nothing_persists(): void
    {
        $made = $this->businessWithPassword('acme');
        $this->activateTenant('acme');
        $this->loginAsOwner($made['tenant'], $made['owner'])->assertRedirect();

        $this->patch($this->tenantHost('acme', '/yonetim/isletme-ayarlari'), [
            'name' => 'Hacked Name',
            'slug' => 'hacked',
            'tenant_id' => 999,
            'logo_path' => 'tenants/999/branding/evil.png',
            'theme_key' => 'premium',
            'is_active' => false,
        ])->assertSessionHasErrors(['slug', 'tenant_id', 'logo_path', 'theme_key', 'is_active']);

        $fresh = $made['tenant']->fresh();
        $this->assertSame('acme', $fresh->slug);
        $this->assertSame($made['tenant']->name, $fresh->name);
        $this->assertNull($fresh->logo_path);
        $this->assertTrue($fresh->is_active);
    }

    public function test_logo_upload_stores_private_uuid_path_and_public_url(): void
    {
        $made = $this->businessWithPassword('acme');
        $this->activateTenant('acme');
        $this->loginAsOwner($made['tenant'], $made['owner'])->assertRedirect();

        $this->patch($this->tenantHost('acme', '/yonetim/isletme-ayarlari'), [
            'name' => $made['tenant']->name,
            'logo' => $this->png(),
        ])->assertStatus(303);

        $path = (string) $made['tenant']->fresh()->logo_path;
        $this->assertMatchesRegularExpression(
            '#\Atenants/'.$made['tenant']->getKey().'/branding/[0-9a-f-]{36}\.png\z#',
            $path
        );
        Storage::disk('local')->assertExists($path);

        $expectedUrl = '/medya/logo?v='.sha1($path);
        $this->get($this->tenantHost('acme', '/yonetim/isletme-ayarlari'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('profile.logo_url', $expectedUrl));
    }

    public function test_public_media_serves_current_reference_without_auth(): void
    {
        $made = $this->businessWithPassword('acme');
        $this->activateTenant('acme');
        $this->loginAsOwner($made['tenant'], $made['owner'])->assertRedirect();

        $this->patch($this->tenantHost('acme', '/yonetim/isletme-ayarlari'), [
            'name' => $made['tenant']->name,
            'logo' => $this->png(),
        ])->assertStatus(303);

        // v is ignored for lookup; no auth needed because these are public visuals.
        $media = $this->get($this->tenantHost('acme', '/medya/logo?v=stale'));
        $media
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Disposition', 'inline');

        // WS-C: public branding revalidates on every reuse (private ETag),
        // never no-store and never a long-lived public/immutable cache.
        $brandingCache = (string) $media->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $brandingCache, 'Public branding must be private.');
        $this->assertStringContainsString('max-age=0', $brandingCache, 'Public branding must revalidate.');
        $this->assertStringContainsString('must-revalidate', $brandingCache, 'Public branding must revalidate.');
        $this->assertStringNotContainsString('no-store', $brandingCache, 'Public branding should be revalidation-cacheable.');
        $this->assertStringNotContainsString('immutable', $brandingCache, 'Public branding must not be immutable.');
        $this->assertNotEmpty($media->headers->get('ETag'), 'Public branding must carry an ETag.');

        // Cross-tenant host never serves another tenant's file.
        $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');
        $this->get($this->tenantHost('bcafe', '/medya/logo'))->assertNotFound();
    }

    public function test_missing_wrong_kind_and_root_media_are_404(): void
    {
        $this->makeBusiness('acme');
        $this->activateTenant('acme');

        $this->get($this->tenantHost('acme', '/medya/logo'))->assertNotFound();
        $this->get($this->tenantHost('acme', '/medya/cover'))->assertNotFound();
        $this->get($this->tenantHost('acme', '/medya/avatar'))->assertNotFound();
        $this->get($this->baseHost().'/medya/logo')->assertNotFound();
    }

    public function test_poisoned_and_malformed_references_are_404(): void
    {
        $madeA = $this->businessWithPassword('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');

        // Foreign reference in the exact valid shape.
        $foreign = 'tenants/'.$madeB['tenant']->getKey().'/branding/'.'123e4567-e89b-12d3-a456-426614174000.png';
        $madeA['tenant']->update(['logo_path' => $foreign]);

        $this->get($this->tenantHost('acme', '/medya/logo'))->assertNotFound();

        foreach (['https://evil.test/x.png', '../secret.png', '/absolute.png', 'tenants\\1\\branding\\x.png'] as $bad) {
            $madeA['tenant']->update(['logo_path' => $bad]);
            $this->get($this->tenantHost('acme', '/medya/logo'))->assertNotFound();
        }
    }

    public function test_logo_replace_deletes_only_the_superseded_file(): void
    {
        $made = $this->businessWithPassword('acme');
        $this->activateTenant('acme');
        $this->loginAsOwner($made['tenant'], $made['owner'])->assertRedirect();
        $url = $this->tenantHost('acme', '/yonetim/isletme-ayarlari');

        $this->patch($url, ['name' => $made['tenant']->name, 'logo' => $this->png('one.png')])->assertStatus(303);
        $first = (string) $made['tenant']->fresh()->logo_path;
        Storage::disk('local')->assertExists($first);

        $this->patch($url, ['name' => $made['tenant']->name, 'logo' => $this->png('two.png')])->assertStatus(303);
        $second = (string) $made['tenant']->fresh()->logo_path;

        $this->assertNotSame($first, $second);
        Storage::disk('local')->assertMissing($first);
        Storage::disk('local')->assertExists($second);
    }

    public function test_logo_remove_clears_reference_and_file(): void
    {
        $made = $this->businessWithPassword('acme');
        $this->activateTenant('acme');
        $this->loginAsOwner($made['tenant'], $made['owner'])->assertRedirect();
        $url = $this->tenantHost('acme', '/yonetim/isletme-ayarlari');

        $this->patch($url, ['name' => $made['tenant']->name, 'logo' => $this->png()])->assertStatus(303);
        $path = (string) $made['tenant']->fresh()->logo_path;
        Storage::disk('local')->assertExists($path);

        $this->patch($url, ['name' => $made['tenant']->name, 'remove_logo' => true])->assertStatus(303);

        $this->assertNull($made['tenant']->fresh()->logo_path);
        Storage::disk('local')->assertMissing($path);

        $this->get($url)->assertOk()
            ->assertInertia(fn ($page) => $page->where('profile.logo_url', null));
    }

    public function test_upload_plus_remove_on_same_field_is_rejected_without_io(): void
    {
        $made = $this->businessWithPassword('acme');
        $this->activateTenant('acme');
        $this->loginAsOwner($made['tenant'], $made['owner'])->assertRedirect();

        $this->patch($this->tenantHost('acme', '/yonetim/isletme-ayarlari'), [
            'name' => $made['tenant']->name,
            'logo' => $this->png(),
            'remove_logo' => true,
        ])->assertSessionHasErrors(['logo']);

        $this->assertNull($made['tenant']->fresh()->logo_path);
        $this->assertEmpty(Storage::disk('local')->allFiles('tenants'));
    }

    public function test_svg_script_and_oversized_files_are_rejected(): void
    {
        $made = $this->businessWithPassword('acme');
        $this->activateTenant('acme');
        $this->loginAsOwner($made['tenant'], $made['owner'])->assertRedirect();
        $url = $this->tenantHost('acme', '/yonetim/isletme-ayarlari');

        $svg = UploadedFile::fake()->createWithContent(
            'logo.svg',
            '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'
        );

        $this->patch($url, ['name' => $made['tenant']->name, 'logo' => $svg])
            ->assertSessionHasErrors(['logo']);

        $script = UploadedFile::fake()->createWithContent('shell.php', '<?php echo "x";');
        $this->patch($url, ['name' => $made['tenant']->name, 'logo' => $script])
            ->assertSessionHasErrors(['logo']);

        $huge = $this->oversizedPng('big.png', 3000);
        $this->patch($url, ['name' => $made['tenant']->name, 'logo' => $huge])
            ->assertSessionHasErrors(['logo']);

        $this->assertNull($made['tenant']->fresh()->logo_path);
        $this->assertEmpty(Storage::disk('local')->allFiles('tenants'));
    }

    public function test_owner_cannot_touch_another_tenants_settings_or_media(): void
    {
        $madeA = $this->businessWithPassword('acme');
        $this->activateTenant('acme');
        $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');
        $this->loginAsOwner($madeA['tenant'], $madeA['owner'])->assertRedirect();

        // A session replayed on B's host is rejected before any mutation.
        $this->patch($this->tenantHost('bcafe', '/yonetim/isletme-ayarlari'), [
            'name' => 'Hijacked',
        ])->assertRedirect('http://bcafe.'.config('app.base_domain').'/yonetim/giris');

        $this->get($this->tenantHost('bcafe', '/yonetim/isletme-ayarlari'))
            ->assertRedirect('http://bcafe.'.config('app.base_domain').'/yonetim/giris');
    }

    public function test_inactive_tenant_settings_and_media_are_503(): void
    {
        $made = $this->businessWithPassword('acme');
        $this->activateTenant('acme');
        $this->loginAsOwner($made['tenant'], $made['owner'])->assertRedirect();
        $made['tenant']->update(['is_active' => false]);

        $this->get($this->tenantHost('acme', '/yonetim/isletme-ayarlari'))->assertServiceUnavailable();
        $this->get($this->tenantHost('acme', '/medya/logo'))->assertServiceUnavailable();
    }
}
