<?php

namespace App\Http\Middleware;

use App\Modules\I18n\Locales;
use App\Modules\I18n\TranslationScope;
use App\Modules\Subscriptions\Services\PlanCatalog;
use App\Modules\Subscriptions\Services\SubscriptionService;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            // i18n Phase 01: always shared. `translations` is scoped per
            // route (landing/auth/common + page-specific namespaces only),
            // never the whole dictionary.
            'locale' => app()->getLocale(),
            'availableLocales' => Locales::supported(),
            'translations' => fn () => TranslationScope::forRequest($request),
            'auth' => [
                'user' => fn () => $request->user(),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            // Lightweight global subscription identity (Faz 10.2): plan +
            // billing cycle + active flag only — NO usage counts here. Cheap
            // reads (latest main subscription + its plan row) and only on
            // tenant hosts; base-domain/admin requests share null.
            // Per-page quota slices (used/limit/remaining per resource) are
            // added by consumer lanes (menu/pages/themes/settings
            // controllers) to their own page props, never to this global.
            'subscription' => function (): ?array {
                $tenant = TenantContext::current();

                if ($tenant === null) {
                    return null;
                }

                $subscriptions = app(SubscriptionService::class);
                $subscription = $subscriptions->activeFor($tenant);

                if ($subscription === null) {
                    return null;
                }

                $slug = (string) $subscription->plan->slug;

                return [
                    'plan' => PlanCatalog::planKeyFor($slug)?->value,
                    'billingCycle' => PlanCatalog::cycleFor($slug)?->value,
                    'active' => true,
                ];
            },
        ];
    }
}
