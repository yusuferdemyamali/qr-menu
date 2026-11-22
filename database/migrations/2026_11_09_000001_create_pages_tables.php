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
        Schema::create('pages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('title', 160);
            $table->string('slug', 60);
            $table->boolean('is_published')->default(false);
            $table->boolean('show_in_navigation')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            // Slug contract (main_spec §7.5): unique per tenant. The composite
            // identity backs the page_blocks (tenant_id, page_id) foreign key.
            $table->unique(['tenant_id', 'slug']);
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id']);
            $table->index(['tenant_id', 'sort_order']);
        });

        DB::statement(
            'ALTER TABLE pages ADD CONSTRAINT pages_sort_order_nonnegative CHECK (sort_order >= 0)'
        );

        Schema::create('page_blocks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('page_id');
            $table->string('type', 20);
            $table->jsonb('data')->default(DB::raw("'{}'::jsonb"));
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            // Same-tenant page rule at the DB level: a block can only
            // reference a page carrying the identical tenant_id. Page deletion
            // cascades to its blocks.
            $table->foreign(['tenant_id', 'page_id'], 'page_blocks_tenant_page_fk')
                ->references(['tenant_id', 'id'])
                ->on('pages')
                ->cascadeOnDelete();

            $table->index(['tenant_id']);
            $table->index(['tenant_id', 'page_id']);
            $table->index(['tenant_id', 'sort_order']);
        });

        DB::statement(
            'ALTER TABLE page_blocks ADD CONSTRAINT page_blocks_sort_order_nonnegative CHECK (sort_order >= 0)'
        );

        DB::statement(
            "ALTER TABLE page_blocks ADD CONSTRAINT page_blocks_type_check CHECK (type IN ('heading', 'text', 'image', 'gallery'))"
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('page_blocks');
        Schema::dropIfExists('pages');
    }
};
