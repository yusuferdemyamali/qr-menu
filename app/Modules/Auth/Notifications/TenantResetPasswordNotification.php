<?php

namespace App\Modules\Auth\Notifications;

use App\Models\User;
use App\Modules\Tenancy\TenantUrl;
use Illuminate\Auth\Notifications\ResetPassword as BaseResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Tenant-aware reset notification.
 *
 * The link always targets the USER's own tenant host derived from the
 * trusted BASE_DOMAIN config ({slug}.BASE_DOMAIN), never the host the
 * reset was requested from. Sent synchronously (not queued).
 */
class TenantResetPasswordNotification extends BaseResetPassword
{
    public function toMail($notifiable): MailMessage
    {
        $tenant = $notifiable instanceof User ? $notifiable->tenant : null;

        $email = $notifiable instanceof User
            ? $notifiable->getEmailForPasswordReset()
            : '';

        $url = $tenant !== null
            ? TenantUrl::to($tenant, '/yonetim/sifre-sifirla/'.$this->token.'?email='.urlencode($email))
            : TenantUrl::root('/yonetim/sifre-sifirla/'.$this->token.'?email='.urlencode($email));

        return (new MailMessage)
            ->subject(__('passwords.reset_subject'))
            ->line(__('passwords.reset_intro'))
            ->action(__('passwords.reset_action'), $url)
            ->line(__('passwords.reset_expiry'))
            ->line(__('passwords.reset_no_action'));
    }
}
