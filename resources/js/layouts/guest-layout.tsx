import { Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';

import FormErrorSummary from '@/components/form-error-summary';
import LanguageSwitcher from '@/components/language-switcher';
import { useTranslation } from '@/lib/i18n/use-translation';

type GuestLayoutProps = {
    title: string;
    description?: string;
    children: ReactNode;
};

export default function GuestLayout({
    title,
    description,
    children,
}: GuestLayoutProps) {
    const { t } = useTranslation('ui');
    const { t: tLanding } = useTranslation('landing');
    const pageErrors = usePage().props.errors as
        | Record<string, string>
        | undefined;
    const messages = Object.values(pageErrors ?? {});

    return (
        <div className="mv-app grid min-h-[100dvh] bg-background text-foreground lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]">
            <aside className="relative hidden overflow-hidden bg-brand-forest text-brand-ivory lg:flex lg:flex-col lg:justify-between lg:p-10">
                <div
                    aria-hidden="true"
                    className="pointer-events-none absolute -top-24 -right-24 size-72 rounded-full bg-brand-lime/15"
                />
                <div
                    aria-hidden="true"
                    className="pointer-events-none absolute -bottom-28 -left-20 size-80 rounded-full bg-brand-lime/10"
                />
                <Link
                    href="/"
                    aria-label={`menuvilla — ${t('guest.home', { defaultValue: 'Ana sayfa' })}`}
                    className="relative inline-flex w-fit items-center rounded-[12px] focus-visible:outline-brand-lime"
                >
                    <img
                        src="/logo/logo-wordmark-dark.svg"
                        alt="menuvilla"
                        width={168}
                        height={38}
                        className="h-9 w-auto"
                    />
                </Link>
                <div className="relative max-w-[420px]">
                    <p className="font-brand-display text-3xl leading-[1.15] font-extrabold tracking-tight text-balance">
                        {tLanding('hero_title', {
                            defaultValue: 'Menünüz değişsin. Deneyim değişsin.',
                        })}
                    </p>
                    <p className="mt-4 text-[15px] leading-relaxed text-brand-inverse-muted">
                        {tLanding('hero_subtitle', {
                            defaultValue:
                                'İşletmenize özel dijital menünüzü oluşturun, tarzınızı yansıtın ve misafirlerinize QR kodla sunun.',
                        })}
                    </p>
                    <ul className="mt-8 flex flex-col gap-3 text-sm text-brand-inverse-muted">
                        <li className="flex items-start gap-2.5">
                            <span
                                aria-hidden="true"
                                className="mt-1.5 size-2 shrink-0 rounded-full bg-brand-lime"
                            />
                            {tLanding('hero_bullet_stable', {
                                defaultValue:
                                    'Basılı kod aynı kalır, panelden güncellenir.',
                            })}
                        </li>
                        <li className="flex items-start gap-2.5">
                            <span
                                aria-hidden="true"
                                className="mt-1.5 size-2 shrink-0 rounded-full bg-brand-lime"
                            />
                            {tLanding('hero_bullet_themes', {
                                defaultValue:
                                    'On hazır tema, aynı menü içeriğiyle çalışır.',
                            })}
                        </li>
                        <li className="flex items-start gap-2.5">
                            <span
                                aria-hidden="true"
                                className="mt-1.5 size-2 shrink-0 rounded-full bg-brand-lime"
                            />
                            {tLanding('hero_bullet_instant', {
                                defaultValue:
                                    'Kayıt sonrası işletmeniz hemen yayına açılır.',
                            })}
                        </li>
                    </ul>
                </div>
                <p className="relative text-[13px] text-brand-inverse-muted">
                    {tLanding('hero_footer', {
                        defaultValue: 'Yeni nesil menü · menuvilla',
                    })}
                </p>
            </aside>

            <div className="flex min-h-[100dvh] flex-col">
                <header className="flex h-16 items-center justify-between px-4 sm:px-8">
                    <Link
                        href="/"
                        aria-label={`menuvilla — ${t('guest.home', { defaultValue: 'Ana sayfa' })}`}
                        className="inline-flex items-center rounded-[12px] lg:hidden"
                    >
                        <img
                            src="/logo/logo-wordmark.svg"
                            alt="menuvilla"
                            width={140}
                            height={32}
                            className="h-8 w-auto"
                        />
                    </Link>
                    <span className="hidden text-sm font-semibold tracking-tight lg:inline">
                        {t('guest.panel_title', { defaultValue: 'QR Menü' })}
                    </span>
                    <div className="flex items-center gap-3">
                        <LanguageSwitcher />
                        <Link
                            href="/"
                            className="inline-flex min-h-[44px] items-center text-sm font-medium text-muted-foreground underline-offset-4 hover:text-foreground hover:underline"
                        >
                            {t('guest.home', { defaultValue: 'Ana sayfa' })}
                        </Link>
                    </div>
                </header>
                <main className="mx-auto flex w-full max-w-[520px] flex-1 flex-col justify-center px-4 pt-4 pb-16 sm:px-8">
                    <p className="mv-eyebrow">
                        {t('guest.eyebrow', {
                            defaultValue: 'menuvilla · Yeni nesil menü',
                        })}
                    </p>
                    <h1 className="mt-2 font-brand-display text-[32px] leading-[1.15] font-extrabold tracking-tight text-balance sm:text-4xl">
                        {title}
                    </h1>
                    {description ? (
                        <p className="mt-2 max-w-[46ch] text-[15px] leading-relaxed text-muted-foreground">
                            {description}
                        </p>
                    ) : null}
                    <div className="mt-5">
                        <FormErrorSummary messages={messages} />
                    </div>
                    <div className="mt-5 rounded-[16px] border border-border bg-card p-5 shadow-[0_2px_8px_rgb(24_37_28/0.06)] sm:p-7">
                        {children}
                    </div>
                    <p className="mt-6 text-center text-[13px] leading-relaxed text-muted-foreground">
                        {t('guest.security_note', {
                            defaultValue:
                                'Kayıt ve giriş mevcut güvenlik kurallarıyla çalışır. Adresiniz kayıt sonrası değiştirilemez.',
                        })}
                    </p>
                </main>
            </div>
        </div>
    );
}
