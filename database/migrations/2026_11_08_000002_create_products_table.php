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
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('category_id');
            $table->string('name', 160);
            $table->text('description')->nullable();
            $table->decimal('price', 12, 2);
            $table->string('image_path')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_visible')->default(true);
            $table->boolean('is_available')->default(true);
            $table->timestamps();

            // Same-tenant category rule at the DB level: a product can only
            // reference a category carrying the identical tenant_id. Category
            // deletion is RESTRICTed while products reference it.
            $table->foreign(['tenant_id', 'category_id'], 'products_tenant_category_fk')
                ->references(['tenant_id', 'id'])
                ->on('categories')
                ->restrictOnDelete();

            $table->index(['tenant_id']);
            $table->index(['tenant_id', 'category_id']);
            $table->index(['tenant_id', 'sort_order']);
        });

        DB::statement(
            'ALTER TABLE products ADD CONSTRAINT products_price_nonnegative CHECK (price >= 0)'
        );

        DB::statement(
            'ALTER TABLE products ADD CONSTRAINT products_sort_order_nonnegative CHECK (sort_order >= 0)'
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
