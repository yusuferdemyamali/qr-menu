<?php

declare(strict_types=1);

namespace Tests\Feature\Business;

use App\Models\User;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Tests\Feature\Tenancy\MakesTenantRequests;
use Tests\Support\ActivatesSubscriptions;
use Tests\TestCase;

/* Phase 03 adversarial media/isolation lane (TEST-ONLY, negative focus).
 * Contract: PATCH/GET {slug}.BASE_DOMAIN/yonetim/isletme-ayarlari (owner
 * only), public GET {slug}.BASE_DOMAIN/medya/{logo|cover}, storage
 * tenants/{id}/branding/{uuid}.jpg|png|webp on config('business.media_disk').
 * Forbidden fields -> 422 with nothing applied. Missing pieces FAIL.
 * Mid-request second-write failure is covered via a partial proxy of the
 * fake adapter (see coverWriteFailures). */
class BusinessMediaIsolationTest extends TestCase
{
    use ActivatesSubscriptions;
    use MakesTenantRequests {
        setUp as private setUpTenantRequests;
    }

    private const SAVE_PROBE = 'phase03-save-probe';

    private static bool $saveProbeArmed = false;

    protected function setUp(): void
    {
        $this->setUpTenantRequests();
        config(['business.media_disk' => 'local']);
        Storage::fake('local');
    }

    private function settingsUrl(string $slug): string
    {
        return $this->tenantHost($slug, '/yonetim/isletme-ayarlari');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return TestResponse<SymfonyResponse>
     */
    private function patchSettings(User $owner, string $slug, array $payload): TestResponse
    {
        return $this->actingAs($owner)
            ->patch($this->settingsUrl($slug), $payload, ['Accept' => 'application/json']);
    }

    public function test_owner_can_view_settings_with_profile_props(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');

        $this->actingAs($made['owner'])->get($this->settingsUrl('acme'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('profile.name')->has('profile.description')->has('profile.slug')
                ->has('profile.logo_url')->has('profile.cover_url')
                ->where('profile.slug', 'acme')
                ->where('tenant.slug', 'acme')
                ->where('owner.email', $made['owner']->email));
    }

    public function test_guest_and_foreign_owner_cannot_open_settings(): void
    {
        $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');
        $login = 'http://acme.'.config('app.base_domain').'/yonetim/giris';

        $this->get($this->settingsUrl('acme'))->assertRedirect($login);
        $this->actingAs($madeB['owner'])->get($this->settingsUrl('acme'))->assertRedirect($login);
    }

    /**
     * @return array<string, array{string, mixed}>
     */
    public static function forbiddenFields(): array
    {
        return [
            'tenant_id' => ['tenant_id', 999],
            'slug' => ['slug', 'calinmis-slug'],
            'logo_path' => ['logo_path', 'tenants/999/branding/11111111-2222-3333-4444-555555555555.png'],
            'cover_path' => ['cover_path', 'tenants/999/branding/11111111-2222-3333-4444-555555555555.png'],
            'theme_key' => ['theme_key', 'premium'],
            'theme_settings' => ['theme_settings', ['primary_color' => '#000000']],
            'is_active' => ['is_active', false],
            'role' => ['role', 'platform_admin'],
            'disk' => ['disk', 'r2'],
        ];
    }

    #[DataProvider('forbiddenFields')]
    public function test_patch_forbidden_fields_rejected_and_unchanged(string $field, mixed $value): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $before = $made['tenant']->fresh();

        $this->patchSettings($made['owner'], 'acme', ['name' => 'Acme Caffe', $field => $value])
            ->assertStatus(422)->assertJsonValidationErrors($field);

        $after = $made['tenant']->fresh();
        $this->assertSame($before->name, $after->name);
        $this->assertSame('acme', $after->slug);
        $this->assertNull($after->logo_path);
        $this->assertNull($after->cover_path);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function invalidUploads(): array
    {
        return [
            'svg file' => ['logo', 'avatar.svg', 'svg'],
            'php filename with png bytes' => ['logo', 'shell.php', 'png-bytes'],
            'jpg filename with svg content' => ['logo', 'photo.jpg', 'svg-content'],
            'fake image bytes' => ['logo', 'fake.png', 'random'],
            'oversized logo' => ['logo', 'big.png', 'oversized-logo'],
            'oversized cover' => ['cover', 'big.png', 'oversized-cover'],
            'over-dimension image' => ['logo', 'wide.png', 'wide'],
        ];
    }

    #[DataProvider('invalidUploads')]
    public function test_invalid_uploads_rejected_without_storage_or_db_mutation(string $field, string $filename, string $kind): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');

        $this->patchSettings($made['owner'], 'acme', ['name' => 'Acme Caffe', $field => $this->attackFile($filename, $kind)])
            ->assertStatus(422)->assertJsonValidationErrors($field);

        $fresh = $made['tenant']->fresh();
        $this->assertNull($fresh->logo_path);
        $this->assertNull($fresh->cover_path);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_valid_upload_stores_uuid_branding_path_and_serves_public(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $bytes = $this->gdPngBytes(120, 80);
        $file = $this->attackFile('logo.png', 'png-bytes', $bytes);

        $response = $this->patchSettings($made['owner'], 'acme', ['name' => 'Acme Caffe', 'logo' => $file]);
        $this->assertLessThan(400, $response->status(), 'Valid logo upload must not error.');

        $path = $made['tenant']->fresh()->logo_path;
        $this->assertMatchesRegularExpression(
            '#\Atenants/'.$made['tenant']->getKey().'/branding/[0-9a-f-]{36}\.(jpg|png|webp)\z#',
            (string) $path, 'Stored path must be tenants/{id}/branding/{uuid}.{ext}.');
        $this->assertTrue(Str::isUuid(pathinfo((string) $path, PATHINFO_FILENAME)), 'Filename must be a UUID.');
        $this->assertTrue(Storage::disk('local')->exists((string) $path));

        $public = $this->get($this->tenantHost('acme', '/medya/logo'));
        $public->assertOk();
        $this->assertStringStartsWith('image/png', (string) $public->headers->get('Content-Type'));
        $public->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame($bytes, $public->streamedContent());
    }

    public function test_public_media_route_matrix_returns_404_or_503(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');
        $host = fn (string $slug, string $path): string => $this->tenantHost($slug, $path);
        foreach ([
            $host('acme', '/medya/logo'),
            $host('acme', '/medya/raw'),
            $host('bcafe', '/medya/logo'),
            'http://'.config('app.base_domain').'/medya/logo',
            'http://unknown.'.config('app.base_domain').'/medya/logo',
            $host('acme', '/tenants/1/branding/x.png'),
        ] as $url) {
            $this->get($url)->assertNotFound();
        }

        $made['tenant']->update(['is_active' => false]);
        $this->get($host('acme', '/medya/logo'))->assertServiceUnavailable();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function traversalPaths(): array
    {
        return [
            'parent escape' => ['../../etc/passwd'],
            'nested escape' => ['tenants/1/branding/../../../../etc/passwd'],
            'absolute path' => ['/etc/passwd'],
            'absolute storage path' => ['/tenants/1/branding/x.png'],
            'remote url' => ['https://evil.test/x.png'],
            'backslash' => ['tenants\\1\\branding\\x.png'],
            'foreign tenant dir' => ['tenants/999/branding/11111111-2222-3333-4444-555555555555.png'],
        ];
    }

    #[DataProvider('traversalPaths')]
    public function test_poisoned_db_paths_never_serve_and_preserve_unrelated_files(string $poison): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $control = 'tenants/'.$made['tenant']->getKey().'/branding/control.png';
        Storage::disk('local')->put($control, 'control-bytes');
        $made['tenant']->forceFill(['logo_path' => $poison])->save();

        $this->get($this->tenantHost('acme', '/medya/logo'))->assertNotFound();

        $response = $this->patchSettings($made['owner'], 'acme', ['name' => 'Acme Caffe', 'remove_logo' => true]);
        $this->assertLessThan(400, $response->status(), 'Removing a poisoned ref must stay graceful.');
        $this->assertNull($made['tenant']->fresh()->logo_path);
        $this->assertTrue(Storage::disk('local')->exists($control), 'Unrelated files must survive.');
    }

    public function test_owner_cannot_force_other_tenants_file_and_replace_never_deletes_it(): void
    {
        $madeA = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $madeB = $this->makeBusiness('bcafe');
        $this->activateTenant('bcafe');

        $this->patchSettings($madeB['owner'], 'bcafe', ['name' => 'B Caffe', 'logo' => $this->attackFile('b.png', 'png-bytes')]);
        $bPath = $madeB['tenant']->fresh()->logo_path;
        $this->assertNotNull($bPath);

        $this->patchSettings($madeA['owner'], 'acme', ['name' => 'Acme', 'logo_path' => $bPath])
            ->assertStatus(422)->assertJsonValidationErrors('logo_path');
        $this->assertNull($madeA['tenant']->fresh()->logo_path);
        $this->assertTrue(Storage::disk('local')->exists($bPath));

        $madeA['tenant']->forceFill(['logo_path' => $bPath])->save();
        $this->get($this->tenantHost('acme', '/medya/logo'))->assertNotFound();

        $replace = $this->patchSettings($madeA['owner'], 'acme', ['name' => 'Acme', 'logo' => $this->attackFile('a.png', 'png-bytes')]);
        $this->assertLessThan(400, $replace->status());
        $aPath = $madeA['tenant']->fresh()->logo_path;
        $this->assertNotSame($bPath, $aPath);
        $this->assertTrue(Storage::disk('local')->exists((string) $bPath), 'B file must survive A replace.');

        $remove = $this->patchSettings($madeA['owner'], 'acme', ['name' => 'Acme', 'remove_logo' => true]);
        $this->assertLessThan(400, $remove->status());
        $this->assertNull($madeA['tenant']->fresh()->logo_path);
        $this->assertFalse(Storage::disk('local')->exists((string) $aPath));
        $this->assertTrue(Storage::disk('local')->exists($bPath), 'B file must survive A remove.');

        // Sibling-prefix escape: tenants/{aid}0/... must not match tenants/{aid}/...
        $sibling = 'tenants/'.$madeA['tenant']->getKey().'0/branding/'.((string) Str::uuid()).'.png';
        Storage::disk('local')->put($sibling, 'sibling-bytes');
        $madeA['tenant']->forceFill(['logo_path' => $sibling])->save();
        $this->get($this->tenantHost('acme', '/medya/logo'))->assertNotFound();

        $siblingRemove = $this->patchSettings($madeA['owner'], 'acme', ['name' => 'Acme', 'remove_logo' => true]);
        $this->assertLessThan(400, $siblingRemove->status());
        $this->assertTrue(Storage::disk('local')->exists($sibling), 'Sibling-prefix file must survive.');
    }

    public function test_shared_logo_cover_file_survives_single_field_replace(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $this->patchSettings($made['owner'], 'acme', ['name' => 'Acme', 'logo' => $this->attackFile('logo.png', 'png-bytes')]);
        $shared = $made['tenant']->fresh()->logo_path;
        $this->assertNotNull($shared);
        $made['tenant']->forceFill(['cover_path' => $shared])->save();

        $replace = $this->patchSettings($made['owner'], 'acme', ['name' => 'Acme', 'logo' => $this->attackFile('logo2.png', 'png-bytes')]);
        $this->assertLessThan(400, $replace->status());

        $fresh = $made['tenant']->fresh();
        $this->assertNotSame($shared, $fresh->logo_path);
        $this->assertSame($shared, $fresh->cover_path);
        $this->assertTrue(Storage::disk('local')->exists($shared), 'Still-referenced file must not be deleted.');
    }

    public function test_db_save_failure_compensates_staged_file_and_keeps_old_refs(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $this->patchSettings($made['owner'], 'acme', ['name' => 'Acme', 'logo' => $this->attackFile('old.png', 'png-bytes')]);
        $old = $made['tenant']->fresh()->logo_path;
        $this->assertNotNull($old);
        $before = Storage::disk('local')->allFiles();
        sort($before);

        Tenant::updating(function (Tenant $tenant): void {
            if (self::$saveProbeArmed) {
                throw new RuntimeException(self::SAVE_PROBE);
            }
        });

        self::$saveProbeArmed = true;
        try {
            $this->withoutExceptionHandling();
            $bubbled = false;
            try {
                $this->patchSettings($made['owner'], 'acme', ['name' => 'Acme New', 'logo' => $this->attackFile('new.png', 'png-bytes')]);
            } catch (RuntimeException $e) {
                $this->assertSame(self::SAVE_PROBE, $e->getMessage());
                $bubbled = true;
            }
            if (! $bubbled) {
                $this->fail('Forced DB save failure neither bubbled nor errored; compensation is unverifiable.');
            }

            $this->assertSame($old, $made['tenant']->fresh()->logo_path);
            $after = Storage::disk('local')->allFiles();
            sort($after);
            $this->assertSame($before, $after, 'Staged file must be compensated; old files intact.');
        } finally {
            self::$saveProbeArmed = false;
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function coverWriteFailures(): array
    {
        return [
            'second write returns false' => ['false'],
            'second write throws IO error' => ['throw'],
        ];
    }

    #[DataProvider('coverWriteFailures')]
    public function test_cover_write_failure_cleans_staged_logo_and_keeps_old_refs(string $mode): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $this->patchSettings($made['owner'], 'acme', [
            'name' => 'Acme',
            'logo' => $this->attackFile('old-logo.png', 'png-bytes'),
            'cover' => $this->attackFile('old-cover.png', 'png-bytes'),
        ]);
        $old = $made['tenant']->fresh();
        $this->assertNotNull($old->logo_path);
        $this->assertNotNull($old->cover_path);
        $before = Storage::disk('local')->allFiles();
        sort($before);

        // Partial proxy of the fake adapter: first putFileAs really stages
        // (recorded), the second (cover) fails; everything else delegates.
        $real = Storage::disk('local');
        $calls = 0;
        $firstStored = null;
        $firstExistedBeforeFailure = false;
        $proxy = Mockery::mock($real)->makePartial();
        $proxy->shouldReceive('putFileAs')->twice()->andReturnUsing(
            function ($path, $file, $name = null, $options = []) use ($real, $mode, &$calls, &$firstStored, &$firstExistedBeforeFailure) {
                $calls++;
                if ($calls === 1) {
                    $stored = $real->putFileAs($path, $file, $name, $options);
                    if (is_string($stored)) {
                        $firstStored = $stored;
                    }

                    return $stored;
                }
                if (is_string($firstStored)) {
                    $firstExistedBeforeFailure = $real->exists($firstStored);
                }
                if ($mode === 'throw') {
                    throw new RuntimeException('phase03-cover-write-probe');
                }

                return false;
            });
        Storage::set('local', $proxy);
        try {
            $this->patchSettings($made['owner'], 'acme', [
                'name' => 'Acme New',
                'logo' => $this->attackFile('new-logo.png', 'png-bytes'),
                'cover' => $this->attackFile('new-cover.png', 'png-bytes'),
            ])->assertStatus(422)->assertJsonValidationErrors('cover');
        } finally {
            Storage::set('local', $real);
        }

        $this->assertSame(2, $calls, 'Both uploads must reach the disk (logo staged, cover attempted).');
        $this->assertNotNull($firstStored);
        $this->assertTrue($firstExistedBeforeFailure, 'Staged logo must exist before the cover failure.');
        $this->assertFalse(Storage::disk('local')->exists($firstStored), 'Staged logo must be cleaned.');

        $fresh = $made['tenant']->fresh();
        $this->assertSame('Acme', $fresh->name);
        $this->assertSame($old->logo_path, $fresh->logo_path);
        $this->assertSame($old->cover_path, $fresh->cover_path);
        $this->assertTrue(Storage::disk('local')->exists((string) $old->logo_path));
        $this->assertTrue(Storage::disk('local')->exists((string) $old->cover_path));
        $after = Storage::disk('local')->allFiles();
        sort($after);
        $this->assertSame($before, $after, 'No new files may orphan; old files intact.');
    }

    public function test_s3_configured_disk_upload_and_public_stream_work(): void
    {
        // Adapter selection only: Storage::fake('s3') is a local stand-in,
        // so no remote R2 is ever touched.
        config(['business.media_disk' => 's3']);
        Storage::fake('s3');

        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $bytes = $this->gdPngBytes(120, 80);

        $response = $this->patchSettings($made['owner'], 'acme', ['name' => 'Acme', 'logo' => $this->attackFile('logo.png', 'png-bytes', $bytes)]);
        $this->assertLessThan(400, $response->status(), 'Upload on the s3 fake disk must not error.');

        $path = $made['tenant']->fresh()->logo_path;
        $this->assertTrue(Storage::disk('s3')->exists((string) $path));

        $public = $this->get($this->tenantHost('acme', '/medya/logo'));
        $public->assertOk();
        $this->assertStringStartsWith('image/png', (string) $public->headers->get('Content-Type'));
        $this->assertSame($bytes, $public->streamedContent());
    }

    public function test_old_delete_failure_does_not_break_replace(): void
    {
        $made = $this->makeBusiness('acme');
        $this->activateTenant('acme');
        $stuck = 'tenants/'.$made['tenant']->getKey().'/branding/stuck.png';
        Storage::disk('local')->makeDirectory($stuck);
        $made['tenant']->forceFill(['logo_path' => $stuck])->save();

        $response = $this->patchSettings($made['owner'], 'acme', ['name' => 'Acme', 'logo' => $this->attackFile('new.png', 'png-bytes')]);
        $this->assertLessThan(400, $response->status(), 'Undeletable old file must not fail the replace.');

        $fresh = $made['tenant']->fresh();
        $this->assertNotSame($stuck, $fresh->logo_path);
        $this->assertTrue(Storage::disk('local')->exists((string) $fresh->logo_path));
        $this->get($this->tenantHost('acme', '/medya/logo'))->assertOk();
    }

    // ------------------------------------------------------------------
    // Fixture image crafting (GD only, no new packages).
    // ------------------------------------------------------------------

    private function attackFile(string $filename, string $kind, ?string $bytes = null): UploadedFile
    {
        $mime = match ($kind) {
            'svg' => 'image/svg+xml',
            'svg-content' => 'image/jpeg',
            default => 'image/png',
        };
        $bytes ??= match ($kind) {
            'svg', 'svg-content' => '<svg xmlns="http://www.w3.org/2000/svg"><rect width="10" height="10"/></svg>',
            'random' => random_bytes(512),
            'oversized-logo' => $this->gdPngBytes(100, 100, 3 * 1024 * 1024),
            'oversized-cover' => $this->gdPngBytes(100, 100, 6 * 1024 * 1024),
            'wide' => $this->gdPngBytes(5000, 10),
            default => $this->gdPngBytes(100, 100),
        };

        $dir = sys_get_temp_dir().'/opencode/phase03-'.bin2hex(random_bytes(4));
        mkdir($dir, 0777, true);
        $path = $dir.'/'.$filename;
        file_put_contents($path, $bytes);

        return new UploadedFile($path, $filename, $mime, null, true);
    }

    /**
     * @param  positive-int  $width
     * @param  positive-int  $height
     */
    private function gdPngBytes(int $width, int $height, int $padTo = 0): string
    {
        if (! function_exists('imagecreatetruecolor')) {
            $this->fail('GD extension is required to craft image fixtures.');
        }
        $image = imagecreatetruecolor($width, $height);
        $color = imagecolorallocate($image, 12, 34, 56);
        if ($color === false) {
            imagedestroy($image);
            $this->fail('GD failed to allocate the fixture color.');
        }
        imagefill($image, 0, 0, $color);
        ob_start();
        imagepng($image);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);
        if ($padTo > strlen($bytes)) {
            $bytes .= str_repeat("\0", $padTo - strlen($bytes));
        }

        return $bytes;
    }
}
