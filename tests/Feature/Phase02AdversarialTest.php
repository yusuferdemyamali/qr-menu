<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use PDO;
use PHPUnit\Framework\ExpectationFailedException;
use RuntimeException;
use Tests\TestCase;

/*
 * Phase 02 ADVERSARIAL lane (TEST-ONLY, no app/config/db/routes changes).
 *
 * Covers ONLY the hard cases the normal registration tests do not:
 *   1. Real concurrent same-slug registration through TWO independent PHP
 *      processes hitting the actual Laravel kernel. Exactly one 302 winner,
 *      one 422 errors.slug loser.
 *   2. Transaction rollback when owner creation fails AFTER tenant insert.
 *   3. Raw PostgreSQL constraint probes (tenant/role checks, global-unique
 *      email, slug immutability at model AND raw-SQL level).
 *
 * Fixed orchestrator contract (anything missing here is a FAILURE, never a
 * skip): POST /kayit on the root host {business_name, slug, name, email,
 * password, password_confirmation} -> 302 to the tenant login; duplicate
 * slug -> 422 JSON with errors.slug and no DB detail leak.
 * Tenant: App\Modules\Tenancy\Models\Tenant. Users: App\Models\User with
 * tenant_id / role columns, tenants with slug unique + immutable.
 *
 * Safety: everything runs against qrmenu_test only (Tests\TestCase guards).
 * Race-worker rows commit on separate connections outside the
 * RefreshDatabase parent transaction, so they are deleted explicitly via a
 * dedicated PDO connection scoped to this run's shared fixture token.
 */
class Phase02AdversarialTest extends TestCase
{
    use RefreshDatabase;

    private const HOST = 'qrmenu.localhost:8000';

    private const TENANT_CLASS = 'App\\Modules\\Tenancy\\Models\\Tenant';

    private const ROLLBACK_PROBE = 'phase02-adversarial-rollback-probe';

    private static bool $rollbackProbeArmed = false;

    // ------------------------------------------------------------------
    // 1. Real concurrent duplicate-slug registration race.
    // ------------------------------------------------------------------

    public function test_concurrent_duplicate_slug_registration_allows_exactly_one_winner(): void
    {
        $this->assertTrue(class_exists(self::TENANT_CLASS), 'Tenant model '.self::TENANT_CLASS.' is missing.');

        $token = strtolower(substr(bin2hex(random_bytes(6)), 0, 12));
        $slug = 'adv-'.$token;
        $emailA = 'adv-race-a-'.$token.'@example.com';
        $emailB = 'adv-race-b-'.$token.'@example.com';

        $barrierDir = sys_get_temp_dir().'/opencode/phase02-race-'.$token;
        if (! mkdir($barrierDir, 0777, true) && ! is_dir($barrierDir)) {
            $this->fail('Could not create race barrier directory: '.$barrierDir);
        }

        $passwordA = 'Adv-'.bin2hex(random_bytes(8)).'1a!';
        $passwordB = 'Adv-'.bin2hex(random_bytes(8)).'1b!';
        $payloads = [
            'a' => [
                'business_name' => 'Adversarial Cafe A '.$token,
                'slug' => $slug,
                'name' => 'Adv Owner A',
                'email' => $emailA,
                'password' => $passwordA,
                'password_confirmation' => $passwordA,
            ],
            'b' => [
                'business_name' => 'Adversarial Cafe B '.$token,
                'email' => $emailB,
                'slug' => $slug,
                'name' => 'Adv Owner B',
                'password' => $passwordB,
                'password_confirmation' => $passwordB,
            ],
        ];

        $workerScript = base_path('tests/Support/Phase02RaceWorker.php');
        if (! file_exists($workerScript)) {
            $this->removeDirectory($barrierDir, $token);
            $this->fail('Race worker missing: tests/Support/Phase02RaceWorker.php');
        }

        $procs = [];
        try {
            foreach (['a', 'b'] as $id) {
                $pipes = [];
                $proc = proc_open([PHP_BINARY, $workerScript, $id], [
                    0 => ['pipe', 'r'],
                    1 => ['pipe', 'w'],
                    2 => ['pipe', 'w'],
                ], $pipes, base_path(), $this->raceWorkerEnv($barrierDir, $id, $payloads[$id]));
                if (! is_resource($proc)) {
                    $this->fail('Could not spawn race worker '.$id);
                }
                fclose($pipes[0]);
                stream_set_blocking($pipes[1], false);
                stream_set_blocking($pipes[2], false);
                $procs[$id] = ['proc' => $proc, 'pipes' => $pipes];
            }

            // Both processes are started BEFORE waiting on either one.
            $deadline = microtime(true) + 75.0;
            while (microtime(true) < $deadline) {
                if (file_exists($barrierDir.'/result-a.json') && file_exists($barrierDir.'/result-b.json')) {
                    break;
                }
                usleep(100000);
            }

            $results = [];
            foreach (['a', 'b'] as $id) {
                $results[$id] = $this->collectWorkerResult($procs[$id], $barrierDir, $id);
            }

            // The barrier must have synchronized BOTH racers; a lone racer
            // would degrade into a sequential check and fake the result.
            $this->assertTrue(
                file_exists($barrierDir.'/ready-a') && file_exists($barrierDir.'/ready-b'),
                'Race barrier never synchronized both workers ('.$this->raceSummary($results).').'
            );

            foreach (['a', 'b'] as $id) {
                $this->assertSame(
                    'responded', $results[$id]['outcome'] ?? 'missing',
                    'Race worker '.$id.' did not complete a kernel request ('.$this->raceSummary($results).').'
                );
            }

            $statusA = (int) $results['a']['status'];
            $statusB = (int) $results['b']['status'];

            $this->assertFalse(
                $statusA === 404 && $statusB === 404,
                'POST /kayit is not registered on '.self::HOST.'.'
            );

            $winners = array_values(array_filter(['a', 'b'], fn ($id) => (int) $results[$id]['status'] === 302));
            $this->assertCount(1, $winners, 'Expected exactly one 302 winner, got ('.$this->raceSummary($results).').');

            $winnerId = $winners[0] ?? null;
            $this->assertNotNull($winnerId, 'Expected exactly one 302 winner, got ('.$this->raceSummary($results).').');
            $loserId = $winnerId === 'a' ? 'b' : 'a';
            $this->assertSame(
                422, (int) $results[$loserId]['status'],
                'Expected the loser to get 422, got ('.$this->raceSummary($results).').'
            );

            $loserKeys = $results[$loserId]['error_keys'] ?? null;
            $this->assertIsArray($loserKeys, 'Loser 422 carries no JSON validation envelope ('.$this->raceSummary($results).').');
            $this->assertContains('slug', $loserKeys, 'Loser 422 must carry a friendly slug error, got keys ['.implode(',', $loserKeys).'].');
            foreach (['SQLSTATE', '23505', 'duplicate key', 'Integrity constraint'] as $leak) {
                $encodedMessages = json_encode($results[$loserId]['error_messages'] ?? []);
                $this->assertIsString($encodedMessages, 'Loser error messages must JSON-encode.');
                $this->assertStringNotContainsString(
                    $leak, $encodedMessages,
                    'Loser response leaks DB detail ('.$leak.').'
                );
            }

            $location = (string) ($results[$winnerId]['location'] ?? '');
            $this->assertNotSame('', $location, 'Winner 302 redirect has no Location header.');

            // Winner state: exactly one tenant, exactly one owner; loser
            // left no orphan behind.
            /** @var class-string<Model> $tenantClass */
            $tenantClass = self::TENANT_CLASS;
            $this->assertSame(1, $tenantClass::query()->where('slug', $slug)->count(), 'Expected exactly one tenant with the raced slug.');
            $winnerTenant = $tenantClass::query()->where('slug', $slug)->first();
            $this->assertNotNull($winnerTenant);

            $winnerEmail = $winnerId === 'a' ? $emailA : $emailB;
            $loserEmail = $loserId === 'a' ? $emailA : $emailB;
            $owners = User::query()->whereIn('email', [$emailA, $emailB])->get();
            $this->assertSame(1, $owners->count(), 'Expected exactly one owner from the race; loser must leave no orphan.');
            $owner = $owners->first();
            $this->assertSame($winnerEmail, $owner->email);
            $this->assertSame('tenant_owner', $owner->role);
            $this->assertEquals($winnerTenant->getKey(), $owner->tenant_id);
            $this->assertSame(0, User::query()->where('email', $loserEmail)->count(), 'Loser email must not persist.');
        } finally {
            foreach ($procs as $entry) {
                if (is_resource($entry['proc'])) {
                    @proc_terminate($entry['proc']);
                    foreach ($entry['pipes'] as $pipe) {
                        if (is_resource($pipe)) {
                            fclose($pipe);
                        }
                    }
                    @proc_close($entry['proc']);
                }
            }
            $this->deleteRaceFixtures($slug, [$emailA, $emailB]);
            $this->removeDirectory($barrierDir, $token);
        }
    }

    // ------------------------------------------------------------------
    // 2. Rollback when owner creation fails after tenant insert.
    // ------------------------------------------------------------------

    public function test_failed_owner_creation_rolls_back_tenant_atomically(): void
    {
        $this->assertTrue(class_exists(self::TENANT_CLASS), 'Tenant model '.self::TENANT_CLASS.' is missing.');

        $token = strtolower(substr(bin2hex(random_bytes(6)), 0, 12));
        $slug = 'adv-rb-'.$token;
        $email = 'adv-rollback-'.$token.'@example.com';
        $password = 'Adv-'.bin2hex(random_bytes(8)).'1a!';

        User::creating(function (User $user): void {
            if (self::$rollbackProbeArmed) {
                throw new RuntimeException(self::ROLLBACK_PROBE);
            }
        });

        self::$rollbackProbeArmed = true;
        try {
            $this->withoutExceptionHandling();
            $probeBubbled = false;
            try {
                $response = $this->withServerVariables(['HTTP_HOST' => self::HOST])
                    ->postJson('http://'.self::HOST.'/kayit', [
                        'business_name' => 'Rollback Probe '.$token,
                        'slug' => $slug,
                        'name' => 'Rollback Owner',
                        'email' => $email,
                        'password' => $password,
                        'password_confirmation' => $password,
                    ]);
            } catch (RuntimeException $e) {
                $this->assertSame(self::ROLLBACK_PROBE, $e->getMessage());
                $probeBubbled = true;
                $response = null;
            }

            if (! $probeBubbled) {
                $this->assertNotSame(404, $response->getStatusCode(), 'POST /kayit is not registered on '.self::HOST.'.');
                // Backend swallowed the probe: must be a 500 with no orphan
                // and no submitted password in the output.
                $this->assertSame(500, $response->getStatusCode(), 'Registration returned '.$response->getStatusCode().' despite forced owner failure.');
                $this->assertStringNotContainsString($password, (string) $response->getContent(), 'Error output leaks the submitted password.');
            }

            $this->assertDatabaseMissing('tenants', ['slug' => $slug]);
            $this->assertDatabaseMissing('users', ['email' => $email]);
        } finally {
            // Disarm immediately; the inert closure stays registered but can
            // never fire again, so later tests are unaffected.
            self::$rollbackProbeArmed = false;
        }
    }

    // ------------------------------------------------------------------
    // 3. Raw PostgreSQL constraint + immutability probes.
    // ------------------------------------------------------------------

    public function test_database_constraints_reject_invalid_tenant_user_rows(): void
    {
        $this->assertTrue(class_exists(self::TENANT_CLASS), 'Tenant model '.self::TENANT_CLASS.' is missing.');
        $this->assertTrue(Schema::hasTable('tenants') && Schema::hasTable('users'), 'tenants/users tables are not migrated.');
        $this->assertTrue(Schema::hasColumn('users', 'tenant_id') && Schema::hasColumn('users', 'role'), 'users.tenant_id/role columns are missing.');

        /** @var class-string<Model> $tenantClass */
        $tenantClass = self::TENANT_CLASS;
        $token = strtolower(substr(bin2hex(random_bytes(6)), 0, 12));

        $tenant = $this->makeTenant($tenantClass, 'adv-c-'.$token, 'Constraint Tenant');
        $otherTenant = $this->makeTenant($tenantClass, 'adv-c2-'.$token, 'Constraint Tenant Two');

        $ownerEmail = 'adv-owner-'.$token.'@example.com';
        $this->makeUser((int) $tenant->getKey(), 'Constraint Owner', $ownerEmail, 'tenant_owner');

        $this->assertBlockedByDatabase(
            'tenant_owner with null tenant_id',
            fn () => $this->makeUser(null, 'Null Tenant Owner', 'adv-null-'.$token.'@example.com', 'tenant_owner'),
            fn () => $this->assertDatabaseMissing('users', ['email' => 'adv-null-'.$token.'@example.com'])
        );

        $this->assertBlockedByDatabase(
            'platform_admin with a tenant_id',
            fn () => $this->makeUser((int) $tenant->getKey(), 'Bad Admin', 'adv-admin-'.$token.'@example.com', 'platform_admin'),
            fn () => $this->assertDatabaseMissing('users', ['email' => 'adv-admin-'.$token.'@example.com'])
        );

        $this->assertBlockedByDatabase(
            'second owner for the same tenant',
            fn () => $this->makeUser((int) $tenant->getKey(), 'Second Owner', 'adv-second-'.$token.'@example.com', 'tenant_owner'),
            fn () => $this->assertDatabaseMissing('users', ['email' => 'adv-second-'.$token.'@example.com'])
        );

        $this->assertBlockedByDatabase(
            'invalid role value',
            fn () => $this->makeUser(null, 'Bad Role', 'adv-role-'.$token.'@example.com', 'not-a-role'),
            fn () => $this->assertDatabaseMissing('users', ['email' => 'adv-role-'.$token.'@example.com'])
        );

        $this->assertBlockedByDatabase(
            'duplicate global email',
            fn () => $this->makeUser((int) $otherTenant->getKey(), 'Email Twin', $ownerEmail, 'tenant_owner'),
            fn () => $this->assertSame(1, User::query()->where('email', $ownerEmail)->count())
        );
    }

    public function test_tenant_slug_is_immutable_at_model_and_sql_level(): void
    {
        $this->assertTrue(class_exists(self::TENANT_CLASS), 'Tenant model '.self::TENANT_CLASS.' is missing.');
        $this->assertTrue(Schema::hasTable('tenants') && Schema::hasColumn('tenants', 'slug'), 'tenants.slug is not migrated.');

        /** @var class-string<Model> $tenantClass */
        $tenantClass = self::TENANT_CLASS;
        $token = strtolower(substr(bin2hex(random_bytes(6)), 0, 12));
        $slug = 'adv-im-'.$token;
        $tenant = $this->makeTenant($tenantClass, $slug, 'Immutable Tenant');

        // Model layer: direct assignment + save must not change the slug.
        $modelBlocked = false;
        try {
            $tenant->setAttribute('slug', 'adv-changed-'.$token);
            $tenant->saveOrFail();
            $modelBlocked = $tenant->fresh()?->getAttribute('slug') === $slug;
        } catch (\Throwable $e) {
            $modelBlocked = true;
        }
        $this->assertTrue($modelBlocked, 'tenants.slug changed through the model; slug must be immutable.');

        // Raw SQL layer: a direct UPDATE with a fresh unique value must be
        // rejected by a DB-level guard (only immutability can block this,
        // the value itself is unique so no unique violation applies).
        $rawSlug = 'adv-raw-'.$token;
        $rawChanged = false;
        try {
            DB::transaction(fn () => DB::table('tenants')->where('id', $tenant->getKey())->update(['slug' => $rawSlug]));
            $rawChanged = $tenant->fresh()?->getAttribute('slug') === $rawSlug;
        } catch (QueryException $e) {
            $rawChanged = false;
        }

        if ($rawChanged) {
            DB::table('tenants')->where('id', $tenant->getKey())->update(['slug' => $slug]);
            $this->fail('tenants.slug changed via raw SQL; DB-level immutability guard is missing (slug restored).');
        }

        $this->assertSame($slug, $tenant->fresh()?->getAttribute('slug'));
    }

    // ------------------------------------------------------------------
    // Helpers (test-only, fixture-scoped, qrmenu_test only).
    // ------------------------------------------------------------------

    /**
     * @param  class-string<Model>  $tenantClass
     */
    private function makeTenant(string $tenantClass, string $slug, string $name): Model
    {
        /** @var Model $tenant */
        $tenant = new $tenantClass;
        $tenant->forceFill([
            'name' => $name,
            'slug' => $slug,
            'theme_key' => 'minimal',
            'is_active' => true,
        ]);
        $tenant->saveOrFail();

        return $tenant;
    }

    private function makeUser(?int $tenantId, string $name, string $email, string $role): User
    {
        $user = new User;
        $user->forceFill([
            'tenant_id' => $tenantId,
            'name' => $name,
            'email' => $email,
            'password' => Hash::make('Adv-'.bin2hex(random_bytes(8)).'1a!'),
            'role' => $role,
        ]);
        $user->saveOrFail();

        return $user;
    }

    /**
     * Each attempt runs in its own nested transaction (savepoint), caught
     * OUTSIDE the transaction so a 23505 abort cannot poison later attempts.
     */
    private function assertBlockedByDatabase(string $label, callable $attempt, callable $verifyAbsent): void
    {
        try {
            DB::transaction(function () use ($attempt): mixed {
                return $attempt();
            });
        } catch (ExpectationFailedException $e) {
            throw $e;
        } catch (QueryException $e) {
            $this->assertMatchesRegularExpression(
                '/^23/',
                (string) $e->getCode(),
                $label.': expected SQLSTATE 23xxx, got ['.$e->getCode().'].'
            );
            $verifyAbsent();

            return;
        } catch (\Throwable $e) {
            $this->fail($label.': blocked above the database layer ('.get_class($e).') — contract requires a DB constraint.');
        }

        $this->fail($label.': invalid row was persisted; missing DB constraint.');
    }

    /**
     * One-line per worker: outcome, status, error keys. Never bodies.
     *
     * @param  array<string, array<string, mixed>>  $results
     */
    private function raceSummary(array $results): string
    {
        $parts = [];
        foreach (['a', 'b'] as $id) {
            $r = $results[$id] ?? [];
            $keys = isset($r['error_keys']) && is_array($r['error_keys']) ? implode(',', $r['error_keys']) : '';
            $parts[] = $id.'='.($r['outcome'] ?? '?').'/'.($r['status'] ?? '?').'/keys['.$keys.']';
        }

        return implode(' ', $parts);
    }

    /**
     * @param  array<string, string>  $payload
     * @return array<string, string>
     */
    private function raceWorkerEnv(string $barrierDir, string $id, array $payload): array
    {
        $path = getenv('PATH');
        $encoded = json_encode($payload);

        return [
            'PATH' => is_string($path) && $path !== '' ? $path : '/usr/bin:/bin',
            'APP_ENV' => 'testing',
            'APP_DEBUG' => 'false',
            'APP_URL' => 'http://'.self::HOST,
            'BASE_DOMAIN' => 'qrmenu.localhost',
            'APP_MAINTENANCE_DRIVER' => 'file',
            'BCRYPT_ROUNDS' => '4',
            'CACHE_STORE' => 'array',
            'DB_CONNECTION' => 'pgsql',
            'DB_HOST' => '127.0.0.1',
            'DB_PORT' => '55432',
            'DB_DATABASE' => (string) ($_ENV['DB_DATABASE'] ?? $_SERVER['DB_DATABASE'] ?? getenv('DB_DATABASE') ?: 'qrmenu_test'),
            'DB_USERNAME' => 'qrmenu',
            'DB_PASSWORD' => 'qrmenu',
            'DB_URL' => '',
            'MAIL_MAILER' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'SESSION_DRIVER' => 'array',
            'PULSE_ENABLED' => 'false',
            'TELESCOPE_ENABLED' => 'false',
            'NIGHTWATCH_ENABLED' => 'false',
            'PHASE02_BASE_PATH' => base_path(),
            'PHASE02_BARRIER_DIR' => $barrierDir,
            'PHASE02_WORKER_ID' => $id,
            'PHASE02_PAYLOAD_JSON' => is_string($encoded) ? $encoded : '{}',
            'PHASE02_URL' => 'http://'.self::HOST.'/kayit',
        ];
    }

    /**
     * @param  array{proc: mixed, pipes: array<int, mixed>}  $entry
     * @return array<string, mixed>
     */
    private function collectWorkerResult(array $entry, string $barrierDir, string $id): array
    {
        if (is_resource($entry['proc'])) {
            $status = proc_get_status($entry['proc']);
            if (! empty($status['running'])) {
                @proc_terminate($entry['proc']);
            }
            foreach ($entry['pipes'] as $pipe) {
                if (is_resource($pipe)) {
                    fclose($pipe);
                }
            }
        }

        $file = $barrierDir.'/result-'.$id.'.json';
        if (! file_exists($file)) {
            return ['outcome' => 'no-result'];
        }

        /** @var mixed $decoded */
        $decoded = json_decode((string) file_get_contents($file), true);

        return is_array($decoded) ? $decoded : ['outcome' => 'bad-result'];
    }

    /**
     * Separate PDO connection OUTSIDE the RefreshDatabase parent transaction:
     * worker commits are invisible to its rollback, so fixtures are deleted
     * here with an explicit commit, scoped to this run's fixture token.
     *
     * @param  list<string>  $emails
     */
    private function deleteRaceFixtures(string $slug, array $emails): void
    {
        if (! str_starts_with($slug, 'adv-')) {
            throw new RuntimeException('Cleanup guard: refusing to delete non-fixture slug.');
        }
        foreach ($emails as $email) {
            if (! str_starts_with($email, 'adv-')) {
                throw new RuntimeException('Cleanup guard: refusing to delete non-fixture email.');
            }
        }

        $pdo = new PDO(
            'pgsql:host=127.0.0.1;port=55432;dbname=qrmenu_test',
            'qrmenu',
            'qrmenu',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
        $databaseStatement = $pdo->query('select current_database()');
        $this->assertNotFalse($databaseStatement, 'Cleanup guard: could not confirm current_database.');
        $current = $databaseStatement->fetchColumn();
        if ($current !== 'qrmenu_test') {
            throw new RuntimeException('Cleanup guard: refusing to delete outside qrmenu_test.');
        }

        $placeholders = implode(',', array_fill(0, count($emails), '?'));
        $stmt = $pdo->prepare("delete from users where email in ({$placeholders}) and email like 'adv-%'");
        $stmt->execute($emails);
        $stmt = $pdo->prepare("delete from tenants where slug = ? and slug like 'adv-%'");
        $stmt->execute([$slug]);
    }

    private function removeDirectory(string $dir, string $token): void
    {
        if (! str_contains($dir, 'phase02-race-'.$token)) {
            return;
        }
        foreach ((array) glob($dir.'/*') as $file) {
            if (! is_string($file)) {
                continue;
            }
            if (is_file($file)) {
                @unlink($file);
            }
        }
        @rmdir($dir);
    }
}
