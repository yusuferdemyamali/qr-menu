<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Never silently reassign pre-existing accounts: if any user row
        // predates the role model, stop with an actionable explanation and
        // keep their data untouched instead of inventing an assignment.
        if (DB::table('users')->exists()) {
            throw new RuntimeException(
                'Migration blocked: the users table already contains rows without role/tenant data. '.
                'Assign each existing user an explicit role (tenant_owner with its tenant_id, or '.
                'platform_admin with NULL tenant_id) via a reviewed data-migration before re-running.'
            );
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->restrictOnDelete();
            $table->string('role', 20);
        });

        // Role contract (§7.2): owner requires a tenant, admin requires NULL.
        DB::statement(
            "ALTER TABLE users ADD CONSTRAINT users_role_valid CHECK (role IN ('tenant_owner', 'platform_admin'))"
        );
        DB::statement(
            'ALTER TABLE users ADD CONSTRAINT users_owner_requires_tenant CHECK (role <> \'tenant_owner\' OR tenant_id IS NOT NULL)'
        );
        DB::statement(
            'ALTER TABLE users ADD CONSTRAINT users_admin_requires_null CHECK (role <> \'platform_admin\' OR tenant_id IS NULL)'
        );

        // MVP: exactly one owner per tenant (partial unique index).
        DB::statement(
            "CREATE UNIQUE INDEX users_one_owner_per_tenant ON users (tenant_id) WHERE role = 'tenant_owner'"
        );

        // Global email uniqueness, case-insensitive (replaces the stock index).
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['email']);
        });
        DB::statement(
            'CREATE UNIQUE INDEX users_email_unique_lower ON users (lower(email))'
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS users_email_unique_lower');
        DB::statement('DROP INDEX IF EXISTS users_one_owner_per_tenant');
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_admin_requires_null');
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_owner_requires_tenant');
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_valid');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropForeign(['tenant_id']);
            $table->dropColumn(['tenant_id', 'role']);
            $table->unique('email');
        });
    }
};
