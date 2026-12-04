<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Backward-compatible product details (ingredients, allergens, calories).
     *
     * All columns are nullable; existing rows are untouched and publish
     * status does not depend on the new fields. No backfill or inference.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->text('ingredients')->nullable()->after('description');
            $table->jsonb('allergens')->nullable()->after('ingredients');
            $table->decimal('calories', 8, 2)->nullable()->after('allergens');
        });

        // PostgreSQL numeric accepts NaN and `NaN >= 0` is true, so the
        // text comparison explicitly excludes it (defense in depth: the
        // application validator already rejects NaN/non-finite input).
        DB::statement(
            "ALTER TABLE products ADD CONSTRAINT products_calories_nonnegative CHECK (calories IS NULL OR (calories >= 0 AND calories::text <> 'NaN'))"
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE products DROP CONSTRAINT IF EXISTS products_calories_nonnegative');

        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn(['ingredients', 'allergens', 'calories']);
        });
    }
};
