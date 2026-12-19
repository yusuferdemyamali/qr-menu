<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Models\User;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password as PasswordBroker;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tenant password reset: {slug}.BASE_DOMAIN/yonetim/sifre-*.
 *
 * - The link is requested with {email} but answered with the SAME generic
 *   acknowledgement whether the address is known, foreign or unknown:
 *   no account enumeration.
 * - Credentials sent to the native broker always include the server-side
 *   tenant_id + role, so a token issued for tenant A can never reset a
 *   password on tenant B's host.
 * - On success the remember token is rotated and the user is NOT logged
 *   in automatically; they continue at the tenant login screen.
 */
class TenantPasswordResetController
{
    public function requestShow(Request $request): InertiaResponse
    {
        $tenant = TenantContext::require();

        return Inertia::render('auth/forgot-password', [
            'tenant' => [
                'name' => $tenant->name,
                'slug' => $tenant->slug,
            ],
            'status' => $request->session()->get('status'),
        ]);
    }

    public function requestStore(Request $request): Response
    {
        $tenant = TenantContext::require();

        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ], [
            'email.required' => __('validation.auth.email_required'),
            'email.email' => __('validation.auth.email_invalid'),
        ]);

        $email = mb_strtolower(trim($validated['email']));

        $user = User::query()
            ->where('email', $email)
            ->where('tenant_id', $tenant->getKey())
            ->where('role', User::ROLE_TENANT_OWNER)
            ->first();

        if ($user !== null) {
            PasswordBroker::sendResetLink([
                'email' => $email,
                'tenant_id' => $tenant->getKey(),
                'role' => User::ROLE_TENANT_OWNER,
            ]);
        }

        // Generic acknowledgement: never reveal whether the address exists.
        return back()->with(
            'status',
            __('passwords.sent')
        );
    }

    // NOTE: the {token} value is read from the route explicitly because the
    // {slug} domain placeholder occupies the first route parameter and
    // non-class controller arguments resolve positionally.
    public function resetShow(Request $request): InertiaResponse
    {
        $tenant = TenantContext::require();

        return Inertia::render('auth/reset-password', [
            'tenant' => [
                'name' => $tenant->name,
                'slug' => $tenant->slug,
            ],
            'email' => $request->query('email', ''),
            'token' => (string) $request->route('token'),
        ]);
    }

    public function resetStore(Request $request): Response
    {
        $tenant = TenantContext::require();

        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
        ], [
            'email.required' => __('validation.auth.email_required'),
            'email.email' => __('validation.auth.email_invalid'),
            'password.required' => __('validation.auth.password_required'),
            'password.confirmed' => __('validation.auth.password_confirmed'),
        ]);

        $status = PasswordBroker::reset(
            [
                'email' => mb_strtolower(trim($validated['email'])),
                'password' => $validated['password'],
                'password_confirmation' => $request->input('password_confirmation'),
                'token' => $validated['token'],
                'tenant_id' => $tenant->getKey(),
                'role' => User::ROLE_TENANT_OWNER,
            ],
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                $this->revokePersistedSessions($user);

                event(new PasswordReset($user));
            }
        );

        if ($status === PasswordBroker::PASSWORD_RESET) {
            return redirect()
                ->to('/yonetim/giris')
                ->with('status', __('passwords.reset'));
        }

        return back()->withErrors([
            'email' => __('passwords.token'),
        ])->withInput($request->only('email'));
    }

    /**
     * Drop every persisted session of the user after a password reset.
     *
     * AuthenticateSession revokes sessions whose stored password
     * fingerprint no longer matches, but a session created before the
     * fingerprint existed (an older deploy, or any unbound legacy row)
     * would otherwise be adopted by seeding the fingerprint from the NEW
     * password on its first management request. Deleting the rows closes
     * that gap for the production (database) session driver; remember-me
     * cookies already die with the rotated remember token.
     */
    private function revokePersistedSessions(User $user): void
    {
        if (config('session.driver') !== 'database') {
            return;
        }

        DB::connection(config('session.connection'))
            ->table((string) config('session.table', 'sessions'))
            ->where('user_id', $user->getKey())
            ->delete();
    }
}
