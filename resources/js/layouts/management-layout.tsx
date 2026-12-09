import { Link, useForm, usePage } from '@inertiajs/react';
import {
    CreditCard,
    FileText,
    LayoutDashboard,
    Palette,
    QrCode,
    Settings,
    UtensilsCrossed,
} from 'lucide-react';
import type { FormEventHandler, ReactNode } from 'react';

import { Button } from '@/components/ui/button';
import { Sheet, SheetContent, SheetTrigger } from '@/components/ui/sheet';
import LanguageSwitcher from '@/components/language-switcher';
import { useTranslation } from '@/lib/i18n/use-translation';
import { cn } from '@/lib/utils';

type ManagementLayoutProps = {
    tenant: { name: string; slug: string };
    owner: { name: string; email: string };
    children: ReactNode;
};

const NAV = [
    {
        href: '/yonetim',
        key: 'overview',
        fallback: 'Genel Bakış',
        icon: LayoutDashboard,
        match: (url: string) => url === '/yonetim',
    },
    {
        href: '/yonetim/menu',
        key: 'menu',
        fallback: 'Menü Yönetimi',
        icon: UtensilsCrossed,
        match: (url: string) => url.startsWith('/yonetim/menu'),
    },
    {
        href: '/yonetim/sayfalar',
        key: 'pages',
        fallback: 'Sayfalar',
        icon: FileText,
        match: (url: string) => url.startsWith('/yonetim/sayfalar'),
    },
    {
        href: '/yonetim/gorunum',
        key: 'appearance',
        fallback: 'Görünüm',
        icon: Palette,
        match: (url: string) => url.startsWith('/yonetim/gorunum'),
    },
    {
        href: '/yonetim/qr-kod',
        key: 'qr',
        fallback: 'QR Kod',
        icon: QrCode,
        match: (url: string) => url.startsWith('/yonetim/qr-kod'),
    },
    {
        href: '/yonetim/abonelik',
        key: 'subscription',
        fallback: 'Abonelik ve Paket',
        icon: CreditCard,
        match: (url: string) => url.startsWith('/yonetim/abonelik'),
    },
    {
        href: '/yonetim/isletme-ayarlari',
        key: 'settings',
        fallback: 'İşletme Ayarları',
        icon: Settings,
        match: (url: string) => url.startsWith('/yonetim/isletme-ayarlari'),
    },
] as const;

function Brand() {
    const { t } = useTranslation('ui');
    return (
        <span className="flex min-w-0 items-center gap-2.5">
            <img
                src="/logo/logo-wordmark-dark.svg"
                alt="menuvilla"
                width={148}
                height={34}
                className="h-8 w-auto shrink-0"
            />
            <span className="min-w-0 leading-tight">
                <span className="block truncate text-xs text-brand-inverse-muted">
                    {t('nav.brand_tagline', {
                        defaultValue: 'Yeni nesil menü',
                    })}
                </span>
            </span>
        </span>
    );
}

function NavLinks({
    url,
    onNavigate,
}: {
    url: string;
    onNavigate?: () => void;
}) {
    const { t } = useTranslation('ui');
    return (
        <nav
            aria-label={t('nav.menu_label', { defaultValue: 'Yönetim' })}
            className="flex flex-col gap-1"
        >
            {NAV.map((item) => {
                const active = item.match(url);
                const Icon = item.icon;
                return (
                    <Link
                        key={item.href}
                        href={item.href}
                        aria-current={active ? 'page' : undefined}
                        onClick={onNavigate}
                        className={cn(
                            'group flex min-h-[44px] items-center gap-3 rounded-[12px] px-3 text-sm font-medium transition-colors duration-150',
                            active
                                ? 'bg-brand-lime text-brand-forest shadow-[0_2px_8px_rgb(24_37_28/0.2)]'
                                : 'text-brand-inverse-muted hover:bg-sidebar-accent hover:text-sidebar-foreground',
                        )}
                    >
                        <Icon
                            className="size-[18px] shrink-0"
                            strokeWidth={2}
                            aria-hidden="true"
                        />
                        {t(`nav.${item.key}`, {
                            defaultValue: item.fallback,
                        })}
                    </Link>
                );
            })}
        </nav>
    );
}

export default function ManagementLayout({
    tenant,
    owner,
    children,
}: ManagementLayoutProps) {
    const { t } = useTranslation('ui');
    const { post, processing } = useForm({});
    const { url } = usePage();

    const logout: FormEventHandler = (event) => {
        event.preventDefault();
        post('/yonetim/cikis');
    };

    return (
        <div className="mv-app min-h-[100dvh] bg-background text-foreground lg:grid lg:grid-cols-[280px_minmax(0,1fr)]">
            <aside className="sticky top-0 hidden h-[100dvh] flex-col bg-sidebar text-sidebar-foreground lg:flex">
                <div className="flex h-[72px] items-center border-b border-sidebar-border px-5">
                    <Brand />
                </div>
                <div className="flex-1 overflow-y-auto px-3 py-4">
                    <NavLinks url={url} />
                </div>
                <div className="border-t border-sidebar-border p-4">
                    <p className="truncate text-sm font-semibold text-sidebar-foreground">
                        {tenant.name}
                    </p>
                    <p className="mt-0.5 truncate text-xs text-brand-inverse-muted tabular-nums">
                        {tenant.slug}
                    </p>
                    <a
                        href="/"
                        className="mt-3 inline-flex min-h-[40px] items-center gap-1.5 text-sm font-medium text-brand-lime underline-offset-4 hover:underline"
                    >
                        {t('view_published_menu', {
                            defaultValue: 'Yayınlanan menüyü gör',
                        })}
                        <span aria-hidden="true">↗</span>
                    </a>
                </div>
            </aside>

            <div className="flex min-h-[100dvh] min-w-0 flex-col">
                <header className="sticky top-0 z-30 border-b border-border bg-background/95 backdrop-blur">
                    <div className="mx-auto flex h-[64px] w-full max-w-6xl items-center gap-3 px-4 sm:px-6">
                        <Sheet>
                            <SheetTrigger asChild>
                                <Button
                                    variant="outline"
                                    size="icon"
                                    className="lg:hidden"
                                    aria-label={t('nav.open_menu', {
                                        defaultValue: 'Yönetim menüsünü aç',
                                    })}
                                >
                                    <svg
                                        viewBox="0 0 20 20"
                                        className="size-5"
                                        fill="none"
                                        stroke="currentColor"
                                        strokeWidth={2}
                                        strokeLinecap="round"
                                        aria-hidden="true"
                                    >
                                        <path d="M3 5h14M3 10h14M3 15h14" />
                                    </svg>
                                </Button>
                            </SheetTrigger>
                            <SheetContent
                                side="left"
                                className="w-[300px] border-sidebar-border bg-sidebar p-0 text-sidebar-foreground"
                            >
                                <div className="flex h-[64px] items-center border-b border-sidebar-border px-5">
                                    <Brand />
                                </div>
                                <div className="p-3">
                                    <NavLinks url={url} />
                                </div>
                            </SheetContent>
                        </Sheet>
                        <div className="min-w-0 flex-1 lg:hidden">
                            <img
                                src="/logo/logo-wordmark.svg"
                                alt="menuvilla"
                                width={120}
                                height={28}
                                className="h-7 w-auto"
                            />
                        </div>
                        <div className="hidden min-w-0 flex-1 lg:block">
                            <p className="truncate text-sm text-muted-foreground">
                                <span className="font-semibold text-foreground">
                                    {tenant.name}
                                </span>
                                <span aria-hidden="true"> · </span>
                                <span className="tabular-nums">
                                    {tenant.slug}
                                </span>
                            </p>
                        </div>
                        <span className="hidden max-w-[220px] truncate text-sm text-muted-foreground md:inline">
                            {owner.email}
                        </span>
                        <LanguageSwitcher className="hidden sm:inline-flex" />
                        <form onSubmit={logout}>
                            <Button
                                type="submit"
                                variant="outline"
                                disabled={processing}
                                className="min-h-[40px]"
                            >
                                {processing
                                    ? t('logging_out', {
                                          defaultValue: 'Çıkış yapılıyor',
                                      })
                                    : t('logout', {
                                          defaultValue: 'Çıkış yap',
                                      })}
                            </Button>
                        </form>
                    </div>
                </header>
                <main className="mx-auto w-full max-w-6xl flex-1 px-4 py-8 sm:px-6 md:py-10">
                    {children}
                </main>
                <footer className="border-t border-border">
                    <div className="mx-auto flex w-full max-w-6xl flex-wrap items-center justify-between gap-2 px-4 py-4 text-[13px] text-muted-foreground sm:px-6">
                        <span>
                            <span className="font-brand-display font-bold text-foreground">
                                menuvilla
                            </span>{' '}
                            ·{' '}
                            {t('nav.brand_tagline', {
                                defaultValue: 'Yeni nesil menü',
                            })}
                        </span>
                        <a
                            href="/"
                            className="underline-offset-4 hover:underline"
                        >
                            {t('view_published_menu', {
                                defaultValue: 'Yayınlanan menüyü gör',
                            })}{' '}
                            ↗
                        </a>
                    </div>
                </footer>
            </div>
        </div>
    );
}
