import { Head, useForm } from '@inertiajs/react';
import type { FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { StatusNote } from '@/components/panel';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import GuestLayout from '@/layouts/guest-layout';

type AdminLoginProps = {
    status?: string | null;
};

export default function AdminLogin({ status }: AdminLoginProps) {
    const { data, setData, post, processing, errors, reset } = useForm({
        email: '',
        password: '',
    });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post('/admin/giris', {
            onFinish: () => reset('password'),
        });
    };

    return (
        <GuestLayout
            title="Platform girişi"
            description="İşletmeleri görüntülemek ve durumlarını yönetmek için platform hesabınızla giriş yapın."
        >
            <Head title="Platform girişi" />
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
                        disabled={processing}
                        required
                    />
                    <InputError message={errors.email} id="email-error" />
                </div>

                <div className="flex flex-col gap-2">
                    <Label htmlFor="password">Şifre</Label>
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
                        disabled={processing}
                        required
                    />
                    <InputError message={errors.password} id="password-error" />
                </div>

                <Button type="submit" size="lg" disabled={processing}>
                    {processing ? 'Giriş yapılıyor' : 'Giriş yap'}
                </Button>
            </form>
        </GuestLayout>
    );
}
