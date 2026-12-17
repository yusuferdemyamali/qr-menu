<?php

namespace App\Listeners;

use App\Modules\Tenancy\TenantContext;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Minimal security-event trail on the dedicated `security` channel
 * (WS-E / REL-001). Central listener: no controller call-sites, so this
 * lane never collides with WS-D auth work.
 *
 * HARD RULE: never log credentials. `Failed::$credentials` contains the
 * submitted email and plaintext password — it is deliberately never read
 * here. Events carry user/tenant ids, guard name and request id only.
 */
class LogSecurityEvents
{
    public function handleLogin(Login $event): void
    {
        $this->log('auth.login', $event->user, $event->guard);
    }

    public function handleFailed(Failed $event): void
    {
        // $event->credentials may contain the plaintext password: do not log it.
        $this->log('auth.failed', $event->user, $event->guard);
    }

    public function handleLogout(Logout $event): void
    {
        $this->log('auth.logout', $event->user, $event->guard);
    }

    public function handlePasswordReset(PasswordReset $event): void
    {
        $this->log('auth.password_reset', $event->user, null);
    }

    public function handleLockout(Lockout $event): void
    {
        $this->log('auth.lockout', null, null);
    }

    private function log(string $message, ?Authenticatable $user, ?string $guard): void
    {
        /** @var Request|null $request */
        $request = request();

        Log::channel('security')->info($message, [
            'user_id' => $user?->getKey(),
            'tenant_id' => TenantContext::id(),
            'guard' => $guard,
            'ip' => $request?->ip(),
            'request_id' => $request?->attributes->get('request_id'),
        ]);
    }
}
