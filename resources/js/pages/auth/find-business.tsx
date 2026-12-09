import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/lib/i18n/use-translation';
import GuestLayout from '@/layouts/guest-layout';

type FindBusinessProps = {
    baseDomain: string;
};

export default function FindBusiness({ baseDomain }: FindBusinessProps) {
    const { t } = useTranslation('auth');
    const { data, setData, post, processing, errors, transform } = useForm({
        slug: '',
    });

    transform((form) => ({
        ...form,
        slug: form.slug.trim().toLowerCase(),
    }));

    const preview = data.slug.trim().toLowerCase();
    const slugPreview =
        preview === ''
            ? t('slug_placeholder', { defaultValue: 'adresiniz' })
            : preview;

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post('/giris');
    };

    return (
        <GuestLayout
            title={t('find_title', { defaultValue: 'İşletmeni bul' })}
            description={t('find_description', {
                defaultValue:
                    'Adresinizi yazın, sizi giriş ekranınıza yönlendirelim.',
            })}
        >
            <Head title={t('find_title', { defaultValue: 'İşletmeni bul' })} />
            <form onSubmit={submit} className="flex flex-col gap-5" noValidate>
                <div className="flex min-w-0 flex-col gap-2">
                    <Label htmlFor="slug">
                        {t('your_address', {
                            defaultValue: 'İnternet adresiniz',
                        })}
                    </Label>
                    <Input
                        id="slug"
                        type="text"
                        inputMode="url"
                        autoCapitalize="none"
                        autoCorrect="off"
                        spellCheck={false}
                        value={data.slug}
                        onChange={(event) =>
                            setData('slug', event.target.value)
                        }
                        aria-invalid={Boolean(errors.slug)}
                        aria-describedby={
                            errors.slug ? 'slug-error' : 'slug-help'
                        }
                        required
                    />
                    <p id="slug-help" className="mv-field-hint">
                        {t('slug_help_short', {
                            defaultValue: 'Nokta öncesi bölüm yeterli:',
                        })}{' '}
                        <span className="font-medium break-words text-foreground">
                            {slugPreview}.{baseDomain}
                        </span>
                    </p>
                    <InputError message={errors.slug} id="slug-error" />
                </div>

                <Button type="submit" size="lg" disabled={processing}>
                    {processing
                        ? t('redirecting', {
                              defaultValue: 'Yönlendiriliyor',
                          })
                        : t('continue_to_login', {
                              defaultValue: 'Girişe devam et',
                          })}
                </Button>

                <p className="text-center text-sm text-muted-foreground">
                    {t('no_account_yet', {
                        defaultValue: 'Henüz kaydınız yok mu?',
                    })}{' '}
                    <Link
                        href="/kayit"
                        className="text-foreground underline underline-offset-4"
                    >
                        {t('create_business', {
                            defaultValue: 'İşletme oluşturun',
                        })}
                    </Link>
                </p>
            </form>
        </GuestLayout>
    );
}
