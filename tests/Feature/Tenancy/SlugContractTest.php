<?php

namespace Tests\Feature\Tenancy;

use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SlugContractTest extends TestCase
{
    use MakesTenantRequests;

    /**
     * @return array<string, mixed>
     */
    private function registrationPayload(): array
    {
        return [
            'business_name' => 'Cafe Ankara',
            'slug' => 'cafe-ankara',
            'name' => 'Ayşe Yılmaz',
            'email' => 'owner@cafe.test',
            'password' => 'gizli-sifre-123',
            'password_confirmation' => 'gizli-sifre-123',
        ];
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function normalizedSlugs(): iterable
    {
        yield 'mixed case with surrounding spaces' => [' Cafe-Ankara ', 'cafe-ankara'];
        yield 'mixed case without spaces' => ['Cafe', 'cafe'];
        yield 'normalized maximum length' => [' '.str_repeat('A', 40).' ', str_repeat('a', 40)];
    }

    #[DataProvider('normalizedSlugs')]
    public function test_registration_normalizes_slug_and_email_before_validation(string $input, string $normalized): void
    {
        $payload = array_replace($this->registrationPayload(), [
            'slug' => $input,
            'email' => ' OWNER@CAFE.TEST ',
        ]);

        $this->postJson($this->baseHost().'/kayit', $payload)
            ->assertRedirect($this->tenantHost($normalized, '/yonetim/giris'));

        $this->assertDatabaseHas('tenants', ['slug' => $normalized]);
        $this->assertDatabaseHas('users', ['email' => 'owner@cafe.test']);
        $this->assertGuest();
    }

    #[DataProvider('normalizedSlugs')]
    public function test_business_lookup_normalizes_slug_before_validation(string $input, string $normalized): void
    {
        $this->makeBusiness($normalized);

        $this->postJson($this->baseHost().'/giris', ['slug' => $input])
            ->assertRedirect($this->tenantHost($normalized, '/yonetim/giris'));
    }

    public function test_normalization_does_not_bypass_reserved_slugs_or_email_uniqueness(): void
    {
        $this->postJson($this->baseHost().'/kayit', array_replace($this->registrationPayload(), [
            'slug' => ' ADMIN ',
        ]))->assertRedirect()->assertSessionHasErrors('slug');

        $this->makeBusiness('existing', 'owner@cafe.test');

        $this->postJson($this->baseHost().'/kayit', array_replace($this->registrationPayload(), [
            'slug' => ' New-Shop ',
            'email' => ' OWNER@CAFE.TEST ',
        ]))->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->assertSame(1, Tenant::query()->count());
        $this->assertDatabaseMissing('tenants', ['slug' => 'new-shop']);
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function nonStringInputs(): iterable
    {
        foreach (['slug', 'email'] as $field) {
            foreach ([[], ['Cafe'], ['nested' => ['Cafe']], 123, true] as $index => $input) {
                yield $field.' '.$index => [$field, $input];
            }
        }
    }

    #[DataProvider('nonStringInputs')]
    public function test_non_string_inputs_remain_validation_errors(string $field, mixed $input): void
    {
        $this->postJson($this->baseHost().'/kayit', array_replace($this->registrationPayload(), [
            $field => $input,
        ]))->assertUnprocessable()->assertJsonValidationErrors($field);

        if ($field === 'slug') {
            $this->postJson($this->baseHost().'/giris', ['slug' => $input])
                ->assertUnprocessable()->assertJsonValidationErrors('slug');
        }

        $this->assertDatabaseCount('tenants', 0);
        $this->assertDatabaseCount('users', 0);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function databaseSlugs(): iterable
    {
        yield 'one character' => ['a', false];
        yield 'two characters' => ['ab', false];
        yield 'three characters' => ['abc', true];
        yield 'forty characters' => [str_repeat('a', 40), true];
        yield 'forty-one characters' => [str_repeat('a', 41), false];
        yield 'uppercase' => ['Cafe', false];
        yield 'leading hyphen' => ['-ab', false];
        yield 'trailing hyphen' => ['ab-', false];
        yield 'internal hyphen' => ['a-b', true];
        yield 'underscore' => ['a_b', false];
    }

    #[DataProvider('databaseSlugs')]
    public function test_database_enforces_slug_contract_on_raw_inserts(string $slug, bool $valid): void
    {
        try {
            // Use a savepoint so a rejected statement does not poison the
            // RefreshDatabase transaction used by this test.
            DB::transaction(fn () => DB::table('tenants')->insert([
                'name' => 'Raw database write',
                'slug' => $slug,
            ]));
        } catch (QueryException $exception) {
            if ($valid) {
                throw $exception;
            }

            $this->assertSame(strlen($slug) > 40 ? '22001' : '23514', $exception->getCode());
            $this->assertDatabaseMissing('tenants', ['slug' => $slug]);

            return;
        }

        $this->assertTrue($valid, 'Database accepted an invalid slug: '.$slug);
        $this->assertDatabaseHas('tenants', ['slug' => $slug]);
    }
}
