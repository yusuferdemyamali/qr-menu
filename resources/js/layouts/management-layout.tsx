import { Link, useForm, usePage } from '@inertiajs/react';
import type { FormEventHandler, ReactNode } from 'react';

import { Button } from '@/components/ui/button';

type ManagementLayoutProps = {
    tenant: { name: string; slug: string };
    owner: { name: string; email: string };
    children: ReactNode;
};

export default function ManagementLayout({
    tenant,
    owner,
    children,
}: ManagementLayoutProps) {
    const { post, processing } = useForm({});
    const { url } = usePage();
    const isSettings = url.startsWith('/yonetim/isletme-ayarlari');
    const isMenu = url.startsWith('/yonetim/menu');
    const isAppearance = url.startsWith('/yonetim/gorunum');
    const isPages = url.startsWith('/yonetim/sayfalar');
    const isQr = url.startsWith('/yonetim/qr-kod');

    const logout: FormEventHandler = (event) => {
        event.preventDefault();
        post('/yonetim/cikis');
    };

    const navLinkClass = (active: boolean) =>
        `inline-flex min-h-[44px] items-center rounded-sm px-2 text-sm whitespace-nowrap underline-offset-4 hover:underline active:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none ${
            active ? 'font-medium text-foreground' : 'text-muted-foreground'
        }`;

    return (
        <div className="min-h-[100dvh] bg-background text-foreground">
            <header className="border-b border-border">
                <div className="mx-auto flex w-full max-w-3xl flex-wrap items-center justify-between gap-3 px-4 py-3">
                    <div className="min-w-0">
                        <p className="text-sm font-semibold tracking-tight break-words">
                            {tenant.name}
                        </p>
                        <p className="text-sm break-words text-muted-foreground">
                            {tenant.slug}
                        </p>
                    </div>
                    <div className="flex min-w-0 items-center gap-3">
                        <span className="hidden text-sm text-muted-foreground sm:inline">
                            {owner.email}
                        </span>
                        <form onSubmit={logout}>
                            <Button
                                type="submit"
                                variant="outline"
                                disabled={processing}
                            >
                                {processing ? 'Çıkış yapılıyor' : 'Çıkış yap'}
                            </Button>
                        </form>
                    </div>
                </div>
                <nav aria-label="Yönetim" className="border-t border-border">
                    <div className="mx-auto flex w-full max-w-3xl flex-wrap gap-1 px-4">
                        <Link
                            href="/yonetim"
                            aria-current={
                                isSettings ||
                                isMenu ||
                                isAppearance ||
                                isPages ||
                                isQr
                                    ? undefined
                                    : 'page'
                            }
                            className={navLinkClass(
                                !isSettings &&
                                    !isMenu &&
                                    !isAppearance &&
                                    !isPages &&
                                    !isQr,
                            )}
                        >
                            Genel Bakış
                        </Link>
                        <Link
                            href="/yonetim/menu"
                            aria-current={isMenu ? 'page' : undefined}
                            className={navLinkClass(isMenu)}
                        >
                            Menü Yönetimi
                        </Link>
                        <Link
                            href="/yonetim/sayfalar"
                            aria-current={isPages ? 'page' : undefined}
                            className={navLinkClass(isPages)}
                        >
                            Sayfalar
                        </Link>
                        <Link
                            href="/yonetim/gorunum"
                            aria-current={isAppearance ? 'page' : undefined}
                            className={navLinkClass(isAppearance)}
                        >
                            Görünüm
                        </Link>
                        <Link
                            href="/yonetim/qr-kod"
                            aria-current={isQr ? 'page' : undefined}
                            className={navLinkClass(isQr)}
                        >
                            QR Kod
                        </Link>
                        <Link
                            href="/yonetim/isletme-ayarlari"
                            aria-current={isSettings ? 'page' : undefined}
                            className={navLinkClass(isSettings)}
                        >
                            İşletme Ayarları
                        </Link>
                    </div>
                </nav>
            </header>
            <main className="mx-auto w-full max-w-3xl px-4 py-8 md:py-12">
                {children}
            </main>
        </div>
    );
}
