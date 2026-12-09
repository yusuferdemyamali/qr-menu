import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/lib/i18n/use-translation';
import GuestLayout from '@/layouts/guest-layout';

type TenantSummary = {
    name: string;
    slug: string;
};

type ResetPasswordProps = {
    tenant: TenantSummary;
    email: string;
    token: string;
};

export default function ResetPassword({
    tenant,
    email,
    token,
}: ResetPasswordProps) {
    const { t } = useTranslation('auth');
    const { data, setData, post, processing, errors, reset } = useForm({
        email: email,
        token: token,
        password: '',
        password_confirmation: '',
    });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post('/yonetim/sifre-sifirla', {
            onFinish: () => reset('password', 'password_confirmation'),
        });
    };

    return (
        <GuestLayout
            title={t('reset_title', {
                defaultValue: 'Yeni şifre belirle',
            })}
            description={t('reset_description', {
                name: tenant.name,
                defaultValue: `${tenant.name} hesabınız için yeni şifrenizi yazın.`,
            })}
        >
            <Head
                title={t('reset_title', {
                    defaultValue: 'Yeni şifre belirle',
                })}
            />
            <form onSubmit={submit} className="flex flex-col gap-5" noValidate>
                <input type="hidden" name="token" value={data.token} readOnly />

                <div className="flex flex-col gap-2">
                    <Label htmlFor="email">
                        {t('email', { defaultValue: 'E-posta' })}
                    </Label>
                    <Input
                        id="email"
                        type="email"
                        autoComplete="email"
                        value={data.email}
                        onChange={(event) =>
                            setData('email', event.target.value)
                        }
                        aria-invalid={Boolean(errors.email)}
                        aria-describedby={
                            errors.email ? 'email-error' : undefined
                        }
                        required
                    />
                    <InputError message={errors.email} id="email-error" />
                </div>

                <div className="flex flex-col gap-2">
                    <Label htmlFor="password">
                        {t('new_password', {
                            defaultValue: 'Yeni şifre',
                        })}
                    </Label>
                    <PasswordInput
                        id="password"
                        autoComplete="new-password"
                        minLength={12}
                        value={data.password}
                        onChange={(event) =>
                            setData('password', event.target.value)
                        }
                        aria-invalid={Boolean(errors.password)}
                        aria-describedby={
                            errors.password ? 'password-error' : 'password-help'
                        }
                        required
                    />
                    <p id="password-help" className="mv-field-hint">
                        {t('password_min', {
                            defaultValue: 'En az 12 karakter.',
                        })}
                    </p>
                    <InputError message={errors.password} id="password-error" />
                </div>

                <div className="flex flex-col gap-2">
                    <Label htmlFor="password_confirmation">
                        {t('new_password_confirmation', {
                            defaultValue: 'Yeni şifre (tekrar)',
                        })}
                    </Label>
                    <PasswordInput
                        id="password_confirmation"
                        autoComplete="new-password"
                        minLength={12}
                        value={data.password_confirmation}
                        onChange={(event) =>
                            setData('password_confirmation', event.target.value)
                        }
                        aria-invalid={Boolean(errors.password_confirmation)}
                        aria-describedby={
                            errors.password_confirmation
                                ? 'password_confirmation-error'
                                : undefined
                        }
                        required
                    />
                    <InputError
                        message={errors.password_confirmation}
                        id="password_confirmation-error"
                    />
                </div>

                <Button type="submit" size="lg" disabled={processing}>
                    {processing
                        ? t('saving', { defaultValue: 'Kaydediliyor' })
                        : t('update_password', {
                              defaultValue: 'Şifreyi güncelle',
                          })}
                </Button>

                <p className="text-center text-sm text-muted-foreground">
                    <Link
                        href="/yonetim/giris"
                        className="text-foreground underline underline-offset-4"
                    >
                        {t('back_to_login', {
                            defaultValue: 'Girişe dön',
                        })}
                    </Link>
                </p>
            </form>
        </GuestLayout>
    );
}
