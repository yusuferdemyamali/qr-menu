import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { StatusNote } from '@/components/panel';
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

type LoginProps = {
    tenant: TenantSummary;
    status?: string;
};

export default function Login({ tenant, status }: LoginProps) {
    const { t } = useTranslation('auth');
    const { data, setData, post, processing, errors, reset } = useForm({
        email: '',
        password: '',
    });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post('/yonetim/giris', {
            onFinish: () => reset('password'),
        });
    };

    return (
        <GuestLayout
            title={t('login_title', {
                name: tenant.name,
                defaultValue: `${tenant.name} girişi`,
            })}
            description={t('login_description', {
                defaultValue: 'Yönetim panelinize bu adresten giriş yapın.',
            })}
        >
            <Head
                title={t('login_title', {
                    name: tenant.name,
                    defaultValue: `${tenant.name} girişi`,
                })}
            />
            {status ? <StatusNote>{status}</StatusNote> : null}
            <form
                onSubmit={submit}
                className="mt-5 flex flex-col gap-5"
                noValidate
            >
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
                    <div className="flex items-center justify-between">
                        <Label htmlFor="password">
                            {t('password', { defaultValue: 'Şifre' })}
                        </Label>
                        <Link
                            href="/yonetim/sifremi-unuttum"
                            className="text-sm text-muted-foreground underline underline-offset-4 hover:text-foreground"
                        >
                            {t('forgot_password', {
                                defaultValue: 'Şifremi unuttum',
                            })}
                        </Link>
                    </div>
                    <PasswordInput
                        id="password"
                        autoComplete="current-password"
                        value={data.password}
                        onChange={(event) =>
                            setData('password', event.target.value)
                        }
                        aria-invalid={Boolean(errors.password)}
                        aria-describedby={
                            errors.password ? 'password-error' : undefined
                        }
                        required
                    />
                    <InputError message={errors.password} id="password-error" />
                </div>

                <Button type="submit" size="lg" disabled={processing}>
                    {processing
                        ? t('logging_in', {
                              defaultValue: 'Giriş yapılıyor',
                          })
                        : t('login', { defaultValue: 'Giriş yap' })}
                </Button>
            </form>
        </GuestLayout>
    );
}
