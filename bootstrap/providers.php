<?php

use App\Providers\AppServiceProvider;

// Phase 01: no authentication routes are registered. The Fortify service
// provider, user model, auth actions and config are kept as reusable
// foundations and will be wired up by Phase 02 (Tenancy/Auth).

return [
    AppServiceProvider::class,
];
