<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Faz 10.4 lifecycle tables.
     *
     * - subscription_scheduled_changes: at most ONE pending row per tenant
     *   (partial unique index). Downgrade / cycle changes take effect at the
     *   current period end; the active subscription keeps full rights until
     *   then. History rows are never deleted (status applied/cancelled kept).
     * - subscription_audits: append-only trail. No update/delete route.
     * - Helper indexes for the scheduler and admin list (no per-tenant DB).
     */
    public function up(): void
    {
        Schema::create('subscription_scheduled_changes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('subscription_id')->nullable();
            $table->string('kind', 32);
            $table->string('target_plan_slug', 64);
            $table->dateTime('effective_at');
            $table->string('status', 16)->default('pending');
            $table->string('actor', 16)->default('owner');
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->integer('price_kurus');
            $table->string('currency', 8)->default('TRY');
            $table->text('reason')->nullable();
            $table->timestamps();

            $table->index(['status', 'effective_at']);
            $table->index('tenant_id');
        });

        DB::statement(
            "CREATE UNIQUE INDEX subscription_scheduled_changes_one_pending_per_tenant
             ON subscription_scheduled_changes (tenant_id)
             WHERE status = 'pending'"
        );

        Schema::create('subscription_audits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('subscription_id')->nullable();
            $table->string('event', 64);
            $table->string('actor', 16);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('from_plan_slug', 64)->nullable();
            $table->string('to_plan_slug', 64)->nullable();
            $table->dateTime('from_ends_at')->nullable();
            $table->dateTime('to_ends_at')->nullable();
            $table->integer('price_kurus')->nullable();
            $table->string('currency', 8)->default('TRY');
            $table->string('source', 16)->default('simulated');
            $table->text('reason')->nullable();
            $table->string('idempotency_key', 64)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['tenant_id', 'created_at']);
            $table->index(['event', 'created_at']);
        });

        DB::statement(
            'CREATE UNIQUE INDEX subscription_audits_tenant_idempotency_unique
             ON subscription_audits (tenant_id, idempotency_key)
             WHERE idempotency_key IS NOT NULL'
        );

        $subscriptionTable = (string) config('laravel-subscriptions.tables.subscriptions', 'subscriptions');

        Schema::table($subscriptionTable, function (Blueprint $table): void {
            $table->index(['subscriber_type', 'subscriber_id', 'slug'], 'plan_subscriptions_subscriber_slug_idx');
            $table->index('ends_at', 'plan_subscriptions_ends_at_idx');
        });
    }

    public function down(): void
    {
        $subscriptionTable = (string) config('laravel-subscriptions.tables.subscriptions', 'subscriptions');

        Schema::table($subscriptionTable, function (Blueprint $table): void {
            $table->dropIndex('plan_subscriptions_subscriber_slug_idx');
            $table->dropIndex('plan_subscriptions_ends_at_idx');
        });

        DB::statement('DROP INDEX IF EXISTS subscription_audits_tenant_idempotency_unique');
        Schema::dropIfExists('subscription_audits');
        DB::statement('DROP INDEX IF EXISTS subscription_scheduled_changes_one_pending_per_tenant');
        Schema::dropIfExists('subscription_scheduled_changes');
    }
};
