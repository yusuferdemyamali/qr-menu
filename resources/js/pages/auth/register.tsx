import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEventHandler } from 'react';
import { useMemo } from 'react';

import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/lib/i18n/use-translation';
import GuestLayout from '@/layouts/guest-layout';

type RegisterProps = {
    baseDomain: string;
};

type PreselectedPlan = {
    packageKey: 'standard' | 'plus' | 'premium';
    cycle: 'monthly' | 'yearly';
};

const PACKAGE_TR: Record<PreselectedPlan['packageKey'], string> = {
    standard: 'package_standard',
    plus: 'package_plus',
    premium: 'package_premium',
};

function parsePreselectedPlan(): PreselectedPlan | null {
    if (typeof window === 'undefined') {
        return null;
    }
    const params = new URLSearchParams(window.location.search);
    const rawPlan = (params.get('plan') ?? '').trim().toLowerCase();
    const rawCycle = (params.get('cycle') ?? '').trim().toLowerCase();

    let packageKey: PreselectedPlan['packageKey'] | null = null;
    let cycle: PreselectedPlan['cycle'] | null = null;

    const matchPackage = (
        value: string,
    ): PreselectedPlan['packageKey'] | null => {
        if (value === 'standard' || value === 'standart') return 'standard';
        if (value === 'plus') return 'plus';
        if (value === 'premium') return 'premium';
        return null;
    };

    // Tam slug (standard-monthly, plus-yearly…) ya da yalın paket anahtarı.
    if (rawPlan !== '') {
        const parts = rawPlan.split('-');
        const maybePackage = matchPackage(parts[0] ?? '');
        if (maybePackage !== null) {
            packageKey = maybePackage;
            const tail = parts.slice(1).join('-');
            if (tail === 'monthly' || tail === 'aylik') cycle = 'monthly';
            if (tail === 'yearly' || tail === 'yillik' || tail === 'yıllık')
                cycle = 'yearly';
        }
    }
    if (rawCycle === 'monthly' || rawCycle === 'aylik') cycle = 'monthly';
    if (rawCycle === 'yearly' || rawCycle === 'yillik' || rawCycle === 'yıllık')
        cycle = 'yearly';

    if (packageKey === null) {
        return null;
    }
    return { packageKey, cycle: cycle ?? 'yearly' };
}

export default function Register({ baseDomain }: RegisterProps) {
    const { t } = useTranslation('auth');
    const { t: tSub } = useTranslation('subscription');
    const { data, setData, post, processing, errors, reset, transform } =
        useForm({
            business_name: '',
            slug: '',
            name: '',
            email: '',
            password: '',
            password_confirmation: '',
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

    const preselected = useMemo(() => parsePreselectedPlan(), []);

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post('/kayit', {
            onFinish: () => reset('password', 'password_confirmation'),
        });
    };

    return (
        <GuestLayout
            title={t('register_title', {
                defaultValue: 'İşletme oluştur',
            })}
            description={t('register_description', {
                defaultValue:
                    'İşletme adresinizi seçin, sahip hesabınızı oluşturun.',
            })}
        >
            <Head
                title={t('register_title', {
                    defaultValue: 'İşletme oluştur',
                })}
            />
            {preselected ? (
                <p
                    role="status"
                    className="rounded-[12px] border border-border bg-muted px-3.5 py-3 text-sm leading-relaxed text-foreground"
                >
                    <span className="font-semibold">
                        {t('preselected_plan', {
                            package: tSub(PACKAGE_TR[preselected.packageKey], {
                                defaultValue:
                                    preselected.packageKey === 'standard'
                                        ? 'Standart'
                                        : preselected.packageKey === 'plus'
                                          ? 'Plus'
                                          : 'Premium',
                            }),
                            cycle:
                                preselected.cycle === 'monthly'
                                    ? tSub('monthly', {
                                          defaultValue: 'Aylık',
                                      })
                                    : tSub('yearly', {
                                          defaultValue: 'Yıllık',
                                      }),
                            defaultValue: `Seçtiğiniz paket: ${preselected.packageKey} (${preselected.cycle})`,
                        })}
                    </span>{' '}
                    {t('preselected_note', {
                        defaultValue:
                            '— kayıt ücretsizdir ve hemen tamamlanır. Paket seçimi kayıttan sonra panelde yapılır; bu sayfada ödeme alınmaz ve paket etkinleştirilmez.',
                    })}
                </p>
            ) : null}
            <form onSubmit={submit} className="flex flex-col gap-5" noValidate>
                <div className="flex flex-col gap-2">
                    <Label htmlFor="business_name">
                        {t('business_name', {
                            defaultValue: 'İşletme adı',
                        })}
                    </Label>
                    <Input
                        id="business_name"
                        type="text"
                        autoComplete="organization"
                        value={data.business_name}
                        onChange={(event) =>
                            setData('business_name', event.target.value)
                        }
                        aria-invalid={Boolean(errors.business_name)}
                        aria-describedby={
                            errors.business_name
                                ? 'business_name-error'
                                : 'business_name-help'
                        }
                        required
                    />
                    <p id="business_name-help" className="mv-field-hint">
                        {t('business_name_help', {
                            defaultValue: 'Menüde görünecek ad.',
                        })}
                    </p>
                    <InputError
                        message={errors.business_name}
                        id="business_name-error"
                    />
                </div>

                <div className="flex min-w-0 flex-col gap-2">
                    <Label htmlFor="slug">
                        {t('slug', { defaultValue: 'İnternet adresi' })}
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
                        {t('slug_help', {
                            defaultValue:
                                '3 ile 40 karakter, küçük harf, rakam ve tire. Başta ve sonda tire olmaz. Bu adres sonradan değiştirilemez. Son hali:',
                        })}{' '}
                        <span className="font-medium break-words text-foreground">
                            {slugPreview}.{baseDomain}
                        </span>
                    </p>
                    <InputError message={errors.slug} id="slug-error" />
                </div>

                <div className="flex flex-col gap-2">
                    <Label htmlFor="name">
                        {t('name', { defaultValue: 'Adınız' })}
                    </Label>
                    <Input
                        id="name"
                        type="text"
                        autoComplete="name"
                        value={data.name}
                        onChange={(event) =>
                            setData('name', event.target.value)
                        }
                        aria-invalid={Boolean(errors.name)}
                        aria-describedby={
                            errors.name ? 'name-error' : 'name-help'
                        }
                        required
                    />
                    <p id="name-help" className="mv-field-hint">
                        {t('name_help', {
                            defaultValue:
                                'İşletme sahibi olarak kaydolursunuz.',
                        })}
                    </p>
                    <InputError message={errors.name} id="name-error" />
                </div>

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
                        {t('password', { defaultValue: 'Şifre' })}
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
                        {t('password_confirmation', {
                            defaultValue: 'Şifre (tekrar)',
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
                        ? t('creating', { defaultValue: 'Oluşturuluyor' })
                        : t('create_business', {
                              defaultValue: 'İşletme oluştur',
                          })}
                </Button>

                <p className="mv-field-hint text-center">
                    {t('know_address', {
                        defaultValue: 'Adresinizi biliyor musunuz?',
                    })}{' '}
                    <Link
                        href="/giris"
                        className="text-foreground underline underline-offset-4"
                    >
                        {t('go_to_login', {
                            defaultValue: 'Girişe gidin',
                        })}
                    </Link>
                </p>
            </form>
        </GuestLayout>
    );
}
