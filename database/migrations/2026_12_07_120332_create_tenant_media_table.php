<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Code-owned storage ledger for the Faz 10.2 DbStorageUsage meter.
     *
     * One row per stored file: the tenant that owns it, the unique storage
     * path, and its byte size. A later storage lane writes/deletes these
     * rows on upload/delete; QuotaService only sums them. Idempotent guard
     * keeps re-runs (and parallel-lane migrates) safe.
     */
    public function up(): void
    {
        if (Schema::hasTable('tenant_media')) {
            return;
        }

        Schema::create('tenant_media', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('path', 512)->unique();
            $table->unsignedBigInteger('bytes')->default(0);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenant_media');
    }
};
