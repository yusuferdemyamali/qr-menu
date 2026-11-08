<?php

use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantFinder\HostTenantFinder;
use Illuminate\Broadcasting\BroadcastEvent;
use Illuminate\Mail\SendQueuedMailable;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Queue\CallQueuedClosure;
use Illuminate\Queue\CallQueuedHandler;
use Spatie\Multitenancy\Actions\ForgetCurrentTenantAction;
use Spatie\Multitenancy\Actions\MakeQueueTenantAwareAction;
use Spatie\Multitenancy\Actions\MakeTenantCurrentAction;
use Spatie\Multitenancy\Actions\MigrateTenantAction;
use Spatie\Multitenancy\Jobs\NotTenantAware;
use Spatie\Multitenancy\Jobs\TenantAware;

return [

    /*
    |--------------------------------------------------------------------------
    | Tenant Finder
    |--------------------------------------------------------------------------
    |
    | Resolves the tenant from the trusted request host against BASE_DOMAIN.
    | Never from query string, body or client-provided tenant_id.
    |
    */

    'tenant_finder' => HostTenantFinder::class,

    'tenant_artisan_search_fields' => [
        'id',
    ],

    /*
    |--------------------------------------------------------------------------
    | Switch Tenant Tasks
    |--------------------------------------------------------------------------
    |
    | Single-database shared-schema strategy: NO database switching, NO cache
    | prefixing tasks. Tenant isolation is enforced by server-side tenant
    | context (TenantContext + BelongsToTenant + policies), never by the
    | package alone. This list intentionally stays empty.
    |
    */

    'switch_tenant_tasks' => [],

    'tenant_model' => Tenant::class,

    /*
    |--------------------------------------------------------------------------
    | Queue Strategy (fail-safe defaults)
    |--------------------------------------------------------------------------
    |
    | No queue jobs are introduced in Phase 02. Tenant-aware queueing stays
    | OPT-IN: a job becomes tenant-aware only by explicitly implementing
    | the TenantAware contract. Automatic tenant stamping of every job is
    | disabled so a tenant context can never leak silently onto a job.
    | Password-reset notifications are sent synchronously (not queued).
    |
    */

    'queues_are_tenant_aware_by_default' => false,

    'tenant_database_connection_name' => null,

    'landlord_database_connection_name' => null,

    'current_tenant_context_key' => 'tenantId',

    'current_tenant_container_key' => 'currentTenant',

    'shared_routes_cache' => false,

    'actions' => [
        'make_tenant_current_action' => MakeTenantCurrentAction::class,
        'forget_current_tenant_action' => ForgetCurrentTenantAction::class,
        'make_queue_tenant_aware_action' => MakeQueueTenantAwareAction::class,
        'migrate_tenant' => MigrateTenantAction::class,
    ],

    'queueable_to_job' => [
        SendQueuedMailable::class => 'mailable',
        SendQueuedNotifications::class => 'notification',
        CallQueuedClosure::class => 'closure',
        // Laravel 13 renamed the queued-listener wrapper; the class name in
        // the upstream package config is stale, so the current one is used.
        CallQueuedHandler::class => 'class',
        BroadcastEvent::class => 'event',
    ],

    'tenant_aware_interface' => TenantAware::class,

    'not_tenant_aware_interface' => NotTenantAware::class,

];
