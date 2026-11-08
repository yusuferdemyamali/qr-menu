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
        Schema::create('categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name', 120);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_visible')->default(true);
            $table->timestamps();

            // Composite identity backing the products (tenant_id, category_id)
            // foreign key. No uniqueness on names: two tenants (or one tenant)
            // may reuse the same category name.
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id']);
            $table->index(['tenant_id', 'sort_order']);
        });

        DB::statement(
            'ALTER TABLE categories ADD CONSTRAINT categories_sort_order_nonnegative CHECK (sort_order >= 0)'
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
