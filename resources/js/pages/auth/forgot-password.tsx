import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { StatusNote } from '@/components/panel';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/lib/i18n/use-translation';
import GuestLayout from '@/layouts/guest-layout';

type TenantSummary = {
    name: string;
    slug: string;
};

type ForgotPasswordProps = {
    tenant: TenantSummary;
    status?: string;
};

export default function ForgotPassword({
    tenant,
    status,
}: ForgotPasswordProps) {
    const { t } = useTranslation('auth');
    const { data, setData, post, processing, errors } = useForm({
        email: '',
    });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post('/yonetim/sifremi-unuttum');
    };

    return (
        <GuestLayout
            title={t('forgot_title', { defaultValue: 'Şifremi unuttum' })}
            description={t('forgot_description', {
                name: tenant.name,
                defaultValue: `${tenant.name} hesabınız için sıfırlama bağlantısı alın.`,
            })}
        >
            <Head
                title={t('forgot_title', { defaultValue: 'Şifremi unuttum' })}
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

                <Button
                    type="submit"
                    size="lg"
                    disabled={processing}
                    className="w-full"
                >
                    {processing
                        ? t('sending', { defaultValue: 'Gönderiliyor' })
                        : t('send_reset_link', {
                              defaultValue: 'Sıfırlama bağlantısı gönder',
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
