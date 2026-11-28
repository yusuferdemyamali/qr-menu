import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { StatusNote } from '@/components/panel';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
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
    const { data, setData, post, processing, errors } = useForm({
        email: '',
    });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post('/yonetim/sifremi-unuttum');
    };

    return (
        <GuestLayout
            title="Şifremi unuttum"
            description={`${tenant.name} hesabınız için sıfırlama bağlantısı alın.`}
        >
            <Head title="Şifremi unuttum" />
            {status ? <StatusNote>{status}</StatusNote> : null}
            <form
                onSubmit={submit}
                className="mt-5 flex flex-col gap-5"
                noValidate
            >
                <div className="flex flex-col gap-2">
                    <Label htmlFor="email">E-posta</Label>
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
                        ? 'Gönderiliyor'
                        : 'Sıfırlama bağlantısı gönder'}
                </Button>

                <p className="text-center text-sm text-muted-foreground">
                    <Link
                        href="/yonetim/giris"
                        className="text-foreground underline underline-offset-4"
                    >
                        Girişe dön
                    </Link>
                </p>
            </form>
        </GuestLayout>
    );
}
