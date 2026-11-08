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
        Schema::create('tenants', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug', 40)->unique();
            $table->text('description')->nullable();
            $table->string('logo_path')->nullable();
            $table->string('cover_path')->nullable();
            $table->string('theme_key', 20)->default('minimal');
            $table->jsonb('theme_settings')->default(DB::raw("'{}'::jsonb"));
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Slug contract (§4): ASCII lowercase/digits/hyphens, 3–40 chars, no edge hyphens.
        DB::statement(
            "ALTER TABLE tenants ADD CONSTRAINT tenants_slug_format CHECK (slug ~ '^[a-z0-9]([a-z0-9-]{1,38}[a-z0-9])$')"
        );

        // Slug immutability: printed QR codes must never break.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION prevent_tenant_slug_update()
            RETURNS trigger AS $$
            BEGIN
                IF NEW.slug IS DISTINCT FROM OLD.slug THEN
                    RAISE EXCEPTION 'tenant slug is immutable';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql
            SQL);

        DB::statement(
            'CREATE TRIGGER tenants_slug_immutable BEFORE UPDATE ON tenants '.
            'FOR EACH ROW EXECUTE FUNCTION prevent_tenant_slug_update()'
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS tenants_slug_immutable ON tenants');
        DB::statement('DROP FUNCTION IF EXISTS prevent_tenant_slug_update()');
        Schema::dropIfExists('tenants');
    }
};
