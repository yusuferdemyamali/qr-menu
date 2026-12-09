<?php

namespace App\Models;

use App\Modules\Auth\Notifications\TenantResetPasswordNotification;
use App\Modules\I18n\Locales;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $tenant_id
 * @property string $name
 * @property string $email
 * @property string $role
 * @property string|null $locale Interface locale (en|tr, nullable = unset).
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements CanResetPassword, MustVerifyEmail
{
    public const ROLE_TENANT_OWNER = 'tenant_owner';

    public const ROLE_PLATFORM_ADMIN = 'platform_admin';

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * tenant_id and role are intentionally NOT fillable: they are always
     * assigned server-side (registration, factories). Client input for
     * either field is never mass-assigned.
     */

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    protected static function booted(): void
    {
        // Normalize globally-unique email: lowercase + trim on every write.
        static::saving(function (User $user): void {
            $email = $user->getAttribute('email');

            if (is_string($email) && $email !== '') {
                $user->setAttribute('email', mb_strtolower(trim($email)));
            }
        });
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    /**
     * Route binding filtered by the current tenant.
     *
     * No global scope on purpose: root registration, the global unique
     * email rule and the native auth provider must keep working without
     * a tenant context.
     */
    public function resolveRouteBinding($value, $field = null): ?Model
    {
        if (! TenantContext::check()) {
            return parent::resolveRouteBinding($value, $field);
        }

        return $this
            ->where('tenant_id', TenantContext::id())
            ->where($field ?? $this->getRouteKeyName(), $value)
            ->first();
    }

    /**
     * Send the reset link synchronously (never queued) with a canonical
     * URL built from the USER's own tenant + trusted BASE_DOMAIN — never
     * from the incoming request host. The mail renders in the recipient's
     * own locale (users.locale, else the current request's host-only
     * locale cookie, else 'en') via the notification locale, so one
     * recipient's language can never leak into another's mail.
     */
    public function sendPasswordResetNotification($token): void
    {
        $locale = Locales::normalize($this->getAttribute('locale'))
            ?? Locales::fromCookie(request())
            ?? Locales::default();

        $this->notify((new TenantResetPasswordNotification($token))->locale($locale));
    }

    /**
     * Backup mail locale for any notification sent without an explicit
     * ->locale(): the user's own stored locale, else the default.
     */
    public function preferredLocale(): string
    {
        return Locales::normalize($this->getAttribute('locale')) ?? Locales::default();
    }
}
